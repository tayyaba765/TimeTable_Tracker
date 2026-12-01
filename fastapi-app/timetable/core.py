"""
Core scheduling model shared by all algorithms.

Every (class, subject, teacher, periods) allocation is expanded into LESSONS
(length 1, or length 2 for double-period labs).  A lesson is placed at a start slot
slot = day * P + period.  Occupancy is tracked with Python-int BITMASKS so that the set of
feasible start slots for a lesson is computed with a handful of AND/OR operations.

HARD constraints (never violated in a returned timetable):
  H1 a class has at most one lesson per slot
  H2 a teacher teaches at most one class per slot              (zero clashes)
  H3 a lab room hosts at most one class per slot
  H4 teacher daily maximum (max_periods_per_day)
  H5 a teacher meets the same class at most `max_teacher_class_per_day` (default 2) periods a day
  H6 a subject appears at most `max_per_day` sessions a day in a class (spreads subjects over the week)
  H7 double periods are consecutive and do not cross the break
  H8 every class receives exactly its weekly quota for every subject

SOFT constraints (minimised):
  S1 morning-priority subjects (Maths, English, Science, Quran) before the break
  S2 no idle "holes" in a class day (free periods go to the end of the day)
  S3 few idle gaps in a teacher's day
  S4 a teacher's periods spread evenly across the week
"""
import random
import time
from collections import defaultdict
from typing import Dict, List, Optional, Set, Tuple

W_MORNING = 2.0
W_CLASS_HOLE = 4.0
W_TEACHER_GAP = 1.0
W_BALANCE = 1.0
W_UNPLACED = 1000.0


def popcount(x: int) -> int:
    return bin(x).count("1")


def iter_bits(x: int):
    while x:
        low = x & -x
        yield low.bit_length() - 1
        x ^= low


class Lesson(object):
    __slots__ = ("idx", "c", "s", "t", "r", "length", "morning",
                 "class_id", "subject_id", "teacher_id")


class Problem(object):
    def __init__(self, payload: dict, allocations: List[dict]):
        self.D = int(payload.get("days", 6))
        self.P = int(payload.get("periods", 8))
        self.NS = self.D * self.P
        self.break_after = int(payload.get("break_after") or 0)
        self.morning_cut = self.break_after if self.break_after else self.P // 2
        self.max_tc = int(payload.get("max_teacher_class_per_day", 2))

        self.classes = payload["classes"]
        self.subjects = payload["subjects"]
        self.teachers = payload["teachers"]
        self.c_index = {c["id"]: i for i, c in enumerate(self.classes)}
        self.s_index = {s["id"]: i for i, s in enumerate(self.subjects)}
        self.t_index = {t["id"]: i for i, t in enumerate(self.teachers)}
        rooms = sorted({s["room"] for s in self.subjects if s.get("room")})
        self.r_index = {r: i for i, r in enumerate(rooms)}
        self.rooms = rooms

        self.t_max_day = [int(t.get("max_periods_per_day", 6)) for t in self.teachers]
        self.s_max_day = [int(s.get("max_per_day", 1) or 1) for s in self.subjects]

        self.full = (1 << self.NS) - 1
        self.day_mask = [((1 << self.P) - 1) << (d * self.P) for d in range(self.D)]
        self.morning_mask = 0
        for d in range(self.D):
            for p in range(self.morning_cut):
                self.morning_mask |= 1 << (d * self.P + p)
        v2 = 0
        for d in range(self.D):
            for p in range(self.P - 1):
                if self.break_after and p == self.break_after - 1:
                    continue
                v2 |= 1 << (d * self.P + p)
        self.valid_start = {1: self.full, 2: v2}

        self.lessons: List[Lesson] = []
        self.allocations = allocations
        for a in allocations:
            if a["school_class_id"] not in self.c_index or a["subject_id"] not in self.s_index \
                    or a["teacher_id"] not in self.t_index:
                continue
            s = self.subjects[self.s_index[a["subject_id"]]]
            periods = int(a["periods"])
            units = []
            if s.get("double_period"):
                units += [2] * (periods // 2)
                if periods % 2:
                    units.append(1)
            else:
                units += [1] * periods
            for length in units:
                L = Lesson()
                L.idx = len(self.lessons)
                L.c = self.c_index[a["school_class_id"]]
                L.s = self.s_index[a["subject_id"]]
                L.t = self.t_index[a["teacher_id"]]
                L.r = self.r_index[s["room"]] if s.get("room") else -1
                L.length = length
                L.morning = bool(s.get("is_morning_priority"))
                L.class_id, L.subject_id, L.teacher_id = a["school_class_id"], a["subject_id"], a["teacher_id"]
                self.lessons.append(L)

        self.by_class = defaultdict(list)
        self.by_teacher = defaultdict(list)
        self.by_room = defaultdict(list)
        t_total = defaultdict(int)
        c_total = defaultdict(int)
        for L in self.lessons:
            self.by_class[L.c].append(L.idx)
            self.by_teacher[L.t].append(L.idx)
            if L.r >= 0:
                self.by_room[L.r].append(L.idx)
            t_total[L.t] += L.length
            c_total[L.c] += L.length
        self.t_total = t_total
        self.c_total = c_total
        self.t_avg = [t_total[t] / float(self.D) for t in range(len(self.teachers))]

        # static difficulty used by constructive heuristics
        self.difficulty = []
        for L in self.lessons:
            self.difficulty.append(
                L.length * 100 + (50 if L.r >= 0 else 0) + t_total[L.t] + c_total[L.c] * 0.5
                + (10 if L.morning else 0))


class State(object):
    """Mutable timetable.  pos[l] = start slot or -1."""

    def __init__(self, prob: Problem):
        self.prob = prob
        C, T, R, NS, D = len(prob.classes), len(prob.teachers), len(prob.rooms), prob.NS, prob.D
        self.class_occ = [0] * C
        self.teacher_occ = [0] * T
        self.room_occ = [0] * R
        self.class_slot = [[-1] * NS for _ in range(C)]
        self.teacher_slot = [[-1] * NS for _ in range(T)]
        self.room_slot = [[-1] * NS for _ in range(R)]
        self.t_day = [[0] * D for _ in range(T)]
        self.tc_day: Dict[Tuple[int, int], List[int]] = {}
        self.cs_day: Dict[Tuple[int, int], List[int]] = {}
        for L in prob.lessons:
            self.tc_day.setdefault((L.t, L.c), [0] * D)
            self.cs_day.setdefault((L.c, L.s), [0] * D)
        self.pos = [-1] * len(prob.lessons)

    # ---------------------------------------------------------------- basics
    def feasible_mask(self, l: int) -> int:
        p = self.prob
        L = p.lessons[l]
        busy = self.class_occ[L.c] | self.teacher_occ[L.t]
        if L.r >= 0:
            busy |= self.room_occ[L.r]
        free = ~busy & p.full
        if L.length == 2:
            free = free & (free >> 1) & p.valid_start[2]
        td = self.t_day[L.t]
        tcd = self.tc_day[(L.t, L.c)]
        csd = self.cs_day[(L.c, L.s)]
        tmax = p.t_max_day[L.t]
        smax = p.s_max_day[L.s]
        dm = 0
        for d in range(p.D):
            if td[d] + L.length <= tmax and tcd[d] + L.length <= p.max_tc and csd[d] < smax:
                dm |= p.day_mask[d]
        return free & dm

    def place(self, l: int, start: int):
        p = self.prob
        L = p.lessons[l]
        d = start // p.P
        for k in range(L.length):
            sl = start + k
            bit = 1 << sl
            self.class_occ[L.c] |= bit
            self.teacher_occ[L.t] |= bit
            self.class_slot[L.c][sl] = l
            self.teacher_slot[L.t][sl] = l
            if L.r >= 0:
                self.room_occ[L.r] |= bit
                self.room_slot[L.r][sl] = l
        self.t_day[L.t][d] += L.length
        self.tc_day[(L.t, L.c)][d] += L.length
        self.cs_day[(L.c, L.s)][d] += 1
        self.pos[l] = start

    def remove(self, l: int) -> int:
        p = self.prob
        L = p.lessons[l]
        start = self.pos[l]
        if start < 0:
            return -1
        d = start // p.P
        for k in range(L.length):
            sl = start + k
            bit = ~(1 << sl)
            self.class_occ[L.c] &= bit
            self.teacher_occ[L.t] &= bit
            self.class_slot[L.c][sl] = -1
            self.teacher_slot[L.t][sl] = -1
            if L.r >= 0:
                self.room_occ[L.r] &= bit
                self.room_slot[L.r][sl] = -1
        self.t_day[L.t][d] -= L.length
        self.tc_day[(L.t, L.c)][d] -= L.length
        self.cs_day[(L.c, L.s)][d] -= 1
        self.pos[l] = -1
        return start

    def snapshot(self) -> List[int]:
        return list(self.pos)

    @staticmethod
    def from_positions(prob: Problem, pos: List[int]) -> "State":
        st = State(prob)
        for l, s in enumerate(pos):
            if s >= 0:
                st.place(l, s)
        return st

    def unplaced(self) -> List[int]:
        return [l for l, s in enumerate(self.pos) if s < 0]

    # ---------------------------------------------------------------- costs
    def lesson_cost(self, l: int, start: int) -> float:
        L = self.prob.lessons[l]
        if L.morning and (start % self.prob.P) + L.length > self.prob.morning_cut:
            return W_MORNING * L.length
        return 0.0

    def teacher_day_cost(self, t: int, d: int) -> float:
        p = self.prob
        bits = (self.teacher_occ[t] >> (d * p.P)) & ((1 << p.P) - 1)
        cost = 0.0
        if bits:
            first = (bits & -bits).bit_length() - 1
            last = bits.bit_length() - 1
            cost += W_TEACHER_GAP * ((last - first + 1) - popcount(bits))
        diff = self.t_day[t][d] - p.t_avg[t]
        return cost + W_BALANCE * diff * diff

    def class_day_cost(self, c: int, d: int) -> float:
        p = self.prob
        bits = (self.class_occ[c] >> (d * p.P)) & ((1 << p.P) - 1)
        if not bits:
            return 0.0
        return W_CLASS_HOLE * (bits.bit_length() - popcount(bits))

    def local_cost(self, lessons, tdays, cdays) -> float:
        total = 0.0
        for l in lessons:
            if self.pos[l] >= 0:
                total += self.lesson_cost(l, self.pos[l])
            else:
                total += W_UNPLACED
        for (t, d) in tdays:
            total += self.teacher_day_cost(t, d)
        for (c, d) in cdays:
            total += self.class_day_cost(c, d)
        return total

    def breakdown(self) -> dict:
        p = self.prob
        morning = sum(1 for l, s in enumerate(self.pos) if s >= 0 and self.lesson_cost(l, s) > 0)
        holes = 0
        for c in range(len(p.classes)):
            for d in range(p.D):
                bits = (self.class_occ[c] >> (d * p.P)) & ((1 << p.P) - 1)
                if bits:
                    holes += bits.bit_length() - popcount(bits)
        gaps = 0
        balance = 0.0
        for t in range(len(p.teachers)):
            for d in range(p.D):
                bits = (self.teacher_occ[t] >> (d * p.P)) & ((1 << p.P) - 1)
                if bits:
                    first = (bits & -bits).bit_length() - 1
                    gaps += (bits.bit_length() - first) - popcount(bits)
                diff = self.t_day[t][d] - p.t_avg[t]
                balance += diff * diff
        unplaced = sum(1 for s in self.pos if s < 0)
        return {"morning_misses": morning, "class_holes": holes, "teacher_gaps": gaps,
                "teacher_imbalance": round(balance, 2), "unplaced_lessons": unplaced}

    def total_cost(self) -> float:
        p = self.prob
        total = 0.0
        for l, s in enumerate(self.pos):
            total += self.lesson_cost(l, s) if s >= 0 else W_UNPLACED
        for t in range(len(p.teachers)):
            for d in range(p.D):
                total += self.teacher_day_cost(t, d)
        for c in range(len(p.classes)):
            for d in range(p.D):
                total += self.class_day_cost(c, d)
        return total

    def affected_keys(self, ls, extra_starts=()):
        """teacher-days / class-days touched by lessons ls at current pos plus extra (lesson,start)."""
        P = self.prob.P
        td, cd = set(), set()
        for l in ls:
            L = self.prob.lessons[l]
            if self.pos[l] >= 0:
                d = self.pos[l] // P
                td.add((L.t, d))
                cd.add((L.c, d))
        for l, s in extra_starts:
            L = self.prob.lessons[l]
            td.add((L.t, s // P))
            cd.add((L.c, s // P))
        return td, cd

    # ---------------------------------------------------------------- heuristics
    def quick_score(self, l: int, start: int) -> float:
        """cheap slot desirability (lower = better) used by greedy decoders."""
        p = self.prob
        L = p.lessons[l]
        d, per = divmod(start, p.P)
        score = self.lesson_cost(l, start) + 0.35 * per + 0.8 * self.t_day[L.t][d]
        return score

    def best_start_exact(self, l: int, mask: int, rng: random.Random, noise: float = 0.3) -> int:
        """evaluate every feasible start with the true incremental cost (place / remove)."""
        L = self.prob.lessons[l]
        P = self.prob.P
        best, best_v = -1, None
        for s in iter_bits(mask):
            d = s // P
            keys_t = [(L.t, d)]
            keys_c = [(L.c, d)]
            before = sum(self.teacher_day_cost(t, dd) for t, dd in keys_t) + \
                sum(self.class_day_cost(c, dd) for c, dd in keys_c)
            self.place(l, s)
            after = sum(self.teacher_day_cost(t, dd) for t, dd in keys_t) + \
                sum(self.class_day_cost(c, dd) for c, dd in keys_c) + self.lesson_cost(l, s)
            self.remove(l)
            v = after - before + 0.05 * (s % P) + rng.random() * noise
            if best_v is None or v < best_v:
                best, best_v = s, v
        return best


# ============================================================================ repair
def conflicts_for(st: State, l: int, start: int) -> Optional[Set[int]]:
    """lessons that must be ejected so lesson l fits at start (None = structurally impossible)."""
    p = st.prob
    L = p.lessons[l]
    if not (p.valid_start[L.length] >> start) & 1:
        return None
    out = set()
    for k in range(L.length):
        sl = start + k
        o = st.class_slot[L.c][sl]
        if o >= 0:
            out.add(o)
        o = st.teacher_slot[L.t][sl]
        if o >= 0:
            out.add(o)
        if L.r >= 0:
            o = st.room_slot[L.r][sl]
            if o >= 0:
                out.add(o)
    d = start // p.P
    lo, hi = d * p.P, (d + 1) * p.P

    def day_lessons(pred):
        seen = []
        for sl in range(lo, hi):
            o = st.teacher_slot[L.t][sl]
            if o >= 0 and o not in out and o not in seen and pred(p.lessons[o]):
                seen.append(o)
        return seen

    def eject_until(current, limit, need, pred, weight):
        cand = day_lessons(pred)
        while current + need > limit and cand:
            o = cand.pop()
            out.add(o)
            current -= weight(p.lessons[o])
        return current + need <= limit

    # H4 teacher daily max
    cur = st.t_day[L.t][d] - sum(p.lessons[o].length for o in out
                                if p.lessons[o].t == L.t and st.pos[o] // p.P == d)
    if not eject_until(cur, p.t_max_day[L.t], L.length, lambda x: True, lambda x: x.length):
        return None
    # H5 teacher-class per day
    cur = st.tc_day[(L.t, L.c)][d] - sum(p.lessons[o].length for o in out
                                        if p.lessons[o].t == L.t and p.lessons[o].c == L.c
                                        and st.pos[o] // p.P == d)
    if not eject_until(cur, p.max_tc, L.length, lambda x: x.c == L.c, lambda x: x.length):
        return None
    # H6 subject per day in class (the same subject may be taught by another teacher -> scan class)
    cur = st.cs_day[(L.c, L.s)][d] - sum(1 for o in out if p.lessons[o].c == L.c and p.lessons[o].s == L.s
                                        and st.pos[o] // p.P == d)
    if cur + 1 > p.s_max_day[L.s]:
        for sl in range(lo, hi):
            o = st.class_slot[L.c][sl]
            if o >= 0 and o not in out and p.lessons[o].s == L.s:
                out.add(o)
                cur -= 1
                if cur + 1 <= p.s_max_day[L.s]:
                    break
        if cur + 1 > p.s_max_day[L.s]:
            return None
    out.discard(l)
    return out


def repair(st: State, rng: random.Random, deadline: float, max_iters: int = 20000) -> int:
    """Iterative ejection repair (min-conflicts with a tabu list) for unplaced lessons."""
    queue = st.unplaced()
    tabu: Dict[Tuple[int, int], int] = {}
    it = 0
    while queue and it < max_iters and time.time() < deadline:
        it += 1
        l = queue.pop(rng.randrange(len(queue)))
        mask = st.feasible_mask(l)
        if mask:
            st.place(l, st.best_start_exact(l, mask, rng))
            continue
        L = st.prob.lessons[l]
        best, best_conf, best_v = -1, None, None
        for s in iter_bits(st.prob.valid_start[L.length]):
            if tabu.get((l, s), 0) > it:
                continue
            conf = conflicts_for(st, l, s)
            if conf is None:
                continue
            v = sum(1.0 + st.prob.lessons[o].length for o in conf) + rng.random()
            if best_v is None or v < best_v:
                best, best_conf, best_v = s, conf, v
        if best < 0:
            queue.append(l)
            continue
        for o in best_conf:
            old = st.remove(o)
            tabu[(o, old)] = it + 8 + rng.randrange(8)
            queue.append(o)
        if (st.feasible_mask(l) >> best) & 1:
            st.place(l, best)
        else:  # should not happen; keep it in the queue
            queue.append(l)
    return len(st.unplaced())


def construct(st: State, rng: random.Random, noise: float = 0.15, exact: bool = True,
              order: Optional[List[int]] = None) -> List[int]:
    """Greedy constructor: most difficult lessons first, best slot by incremental cost."""
    prob = st.prob
    if order is None:
        order = sorted(range(len(prob.lessons)),
                       key=lambda l: -(prob.difficulty[l] * (1.0 + rng.uniform(-noise, noise))))
    failed = []
    for l in order:
        mask = st.feasible_mask(l)
        if not mask:
            failed.append(l)
            continue
        if exact:
            st.place(l, st.best_start_exact(l, mask, rng, noise=0.2))
        else:
            best, bv = -1, None
            for s in iter_bits(mask):
                v = st.quick_score(l, s)
                if bv is None or v < bv:
                    best, bv = s, v
            st.place(l, best)
    return failed


# ============================================================================ moves (keep feasibility)
def try_move(st: State, l: int, new_start: int) -> Optional[float]:
    """move lesson l to new_start; returns delta cost or None (state unchanged) if infeasible."""
    old = st.pos[l]
    if old == new_start or old < 0:
        return None
    td, cd = st.affected_keys([l], [(l, new_start)])
    before = st.local_cost([l], td, cd)
    st.remove(l)
    if not (st.feasible_mask(l) >> new_start) & 1:
        st.place(l, old)
        return None
    st.place(l, new_start)
    return st.local_cost([l], td, cd) - before


def try_swap(st: State, a: int, b: int) -> Optional[float]:
    """swap two lessons of the same class & length."""
    sa, sb = st.pos[a], st.pos[b]
    if sa < 0 or sb < 0 or a == b:
        return None
    td, cd = st.affected_keys([a, b], [(a, sb), (b, sa)])
    before = st.local_cost([a, b], td, cd)
    st.remove(a)
    st.remove(b)
    if (st.feasible_mask(a) >> sb) & 1:
        st.place(a, sb)
        if (st.feasible_mask(b) >> sa) & 1:
            st.place(b, sa)
            return st.local_cost([a, b], td, cd) - before
        st.remove(a)
    st.place(a, sa)
    st.place(b, sb)
    return None


def random_neighbour(st: State, rng: random.Random):
    """returns (kind, args, delta) after applying a random feasible move, or None."""
    prob = st.prob
    for _ in range(20):
        l = rng.randrange(len(prob.lessons))
        if st.pos[l] < 0:
            continue
        L = prob.lessons[l]
        if rng.random() < 0.5:
            # move into a free slot of the same class
            free = ~st.class_occ[L.c] & prob.full
            if L.length == 2:
                free = free & (free >> 1) & prob.valid_start[2]
            cands = list(iter_bits(free))
            if not cands:
                continue
            s = rng.choice(cands)
            old = st.pos[l]
            delta = try_move(st, l, s)
            if delta is not None:
                return ("move", (l, old, s), delta)
        else:
            mates = [o for o in prob.by_class[L.c] if o != l and st.pos[o] >= 0
                     and prob.lessons[o].length == L.length]
            if not mates:
                continue
            o = rng.choice(mates)
            delta = try_swap(st, l, o)
            if delta is not None:
                return ("swap", (l, o), delta)
    return None


def undo(st: State, move):
    kind, args, _ = move
    if kind == "move":
        l, old, new = args
        st.remove(l)
        st.place(l, old)
    else:
        a, b = args
        sa, sb = st.pos[a], st.pos[b]
        st.remove(a)
        st.remove(b)
        st.place(a, sb)
        st.place(b, sa)


# ============================================================================ output / validation
def to_entries(st: State) -> List[dict]:
    out = []
    P = st.prob.P
    for l, s in enumerate(st.pos):
        if s < 0:
            continue
        L = st.prob.lessons[l]
        for k in range(L.length):
            d, per = divmod(s + k, P)
            out.append({"school_class_id": L.class_id, "subject_id": L.subject_id,
                        "teacher_id": L.teacher_id, "day": d, "period": per,
                        "is_double": L.length == 2})
    out.sort(key=lambda e: (e["school_class_id"], e["day"], e["period"]))
    return out


def validate_entries(payload: dict, allocations: List[dict], entries: List[dict]) -> List[str]:
    """Independent from-scratch checker of all hard constraints (does not trust the solver state)."""
    days, periods = int(payload.get("days", 6)), int(payload.get("periods", 8))
    max_tc = int(payload.get("max_teacher_class_per_day", 2))
    subj = {s["id"]: s for s in payload["subjects"]}
    teach = {t["id"]: t for t in payload["teachers"]}
    errors = []
    cls_slot, t_slot, room_slot = {}, {}, {}
    t_day, tc_day = defaultdict(int), defaultdict(int)
    cs_day_slots = defaultdict(list)
    got = defaultdict(int)
    for e in entries:
        c, s, t, d, p = e["school_class_id"], e["subject_id"], e["teacher_id"], e["day"], e["period"]
        if not (0 <= d < days and 0 <= p < periods):
            errors.append("slot out of range %r" % e)
        if (c, d, p) in cls_slot:
            errors.append("class %s double-booked day %d period %d" % (c, d, p))
        cls_slot[(c, d, p)] = e
        if (t, d, p) in t_slot:
            errors.append("teacher %s clash day %d period %d" % (t, d, p))
        t_slot[(t, d, p)] = e
        room = subj[s].get("room")
        if room:
            if (room, d, p) in room_slot:
                errors.append("room %s clash day %d period %d" % (room, d, p))
            room_slot[(room, d, p)] = e
        t_day[(t, d)] += 1
        tc_day[(t, c, d)] += 1
        cs_day_slots[(c, s, d)].append(p)
        got[(c, s, t)] += 1
    for (t, d), n in t_day.items():
        if n > int(teach[t].get("max_periods_per_day", 6)):
            errors.append("teacher %s has %d periods on day %d" % (t, n, d))
    for (t, c, d), n in tc_day.items():
        if n > max_tc:
            errors.append("teacher %s meets class %s %d times on day %d" % (t, c, n, d))
    for (c, s, d), ps in cs_day_slots.items():
        ps.sort()
        sessions = 0
        i = 0
        while i < len(ps):
            if subj[s].get("double_period") and i + 1 < len(ps) and ps[i + 1] == ps[i] + 1:
                i += 2
            else:
                i += 1
            sessions += 1
        if sessions > int(subj[s].get("max_per_day", 1) or 1):
            errors.append("subject %s appears %d times in class %s on day %d" % (s, sessions, c, d))
    need = defaultdict(int)
    for a in allocations:
        need[(a["school_class_id"], a["subject_id"], a["teacher_id"])] += int(a["periods"])
    for k, v in need.items():
        if got[k] != v:
            errors.append("class %s subject %s teacher %s: %d of %d periods scheduled" % (k[0], k[1], k[2], got[k], v))
    return errors
