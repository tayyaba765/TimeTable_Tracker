"""
Step 1 of the pipeline: AUTO-ASSIGNMENT  (Teacher -> Subject pairs  ==>  Teacher -> Class+Subject allocations)

Input : classes (with grade), subjects (quota, grade range, qualified teacher_ids), teachers (caps),
        optional fixed allocations (locked overrides / kept from Excel).
Output: one or more allocations per (class, subject) whose periods add up to the subject quota.

Algorithm
  1. Build the demand list: every (class, subject) that the class's grade needs, minus fixed periods.
  2. Greedy, most-constrained-first: demands whose subject has the fewest qualified teachers go first.
     The chosen teacher minimises   load_after/cap  -  continuity bonus
     (continuity = already teaches this class / the sibling section / an adjacent grade).
  3. "Division": if no single teacher has room for the whole quota, the periods are split
     between several teachers (double-period subjects split in pairs).
  4. Local search rebalancing: move allocations from heavily loaded to lightly loaded qualified
     teachers while it lowers  sum(load^2) + continuity penalty  -> evens out the 32 teachers.
"""
from collections import defaultdict
from typing import Dict, List, Tuple


def _subject_applies(subject: dict, grade: int) -> bool:
    lo = subject.get("grade_from") or 1
    hi = subject.get("grade_to") or 99
    return lo <= grade <= hi


def auto_assign(payload: dict) -> dict:
    days = int(payload.get("days", 6))
    max_tc_day = int(payload.get("max_teacher_class_per_day", 2))
    allow_split = bool(payload.get("allow_split", True))
    classes = payload["classes"]
    subjects = payload["subjects"]
    teachers = {t["id"]: t for t in payload["teachers"]}
    subj_by_id = {s["id"]: s for s in subjects}
    class_by_id = {c["id"]: c for c in classes}

    # a teacher can never meet one class more than max_tc_day periods a day
    tc_cap = days * max_tc_day

    load = defaultdict(int)            # teacher -> weekly periods
    tc_load = defaultdict(int)         # (teacher, class) -> weekly periods
    allocs = []                        # dicts: class, subject, teacher, periods, locked/fixed
    warnings = []

    def cap(t_id):
        return int(teachers[t_id].get("max_periods_per_week", 30))

    def add_alloc(c_id, s_id, t_id, periods, fixed):
        allocs.append({"school_class_id": c_id, "subject_id": s_id, "teacher_id": t_id,
                       "periods": periods, "fixed": fixed})
        load[t_id] += periods
        tc_load[(t_id, c_id)] += periods

    # --- fixed allocations first (locked overrides) -------------------------------
    fixed_periods = defaultdict(int)
    for a in payload.get("allocations") or []:
        if a["teacher_id"] not in teachers or a["subject_id"] not in subj_by_id or a["school_class_id"] not in class_by_id:
            continue
        add_alloc(a["school_class_id"], a["subject_id"], a["teacher_id"], int(a["periods"]), True)
        fixed_periods[(a["school_class_id"], a["subject_id"])] += int(a["periods"])

    # --- demand list -------------------------------------------------------------
    demands = []
    for c in classes:
        for s in subjects:
            if not _subject_applies(s, int(c.get("grade", 0))):
                continue
            need = int(s["periods_per_week"]) - fixed_periods[(c["id"], s["id"])]
            if need > 0:
                demands.append((c, s, need))

    total_need = defaultdict(int)
    for c, s, need in demands:
        total_need[s["id"]] += need

    # most constrained first: few qualified teachers, high pressure, big quota
    def scarcity(item):
        c, s, need = item
        q = [t for t in s.get("teacher_ids", []) if t in teachers]
        pool = sum(cap(t) for t in q) or 1
        return (len(q), -total_need[s["id"]] / pool, -need, c.get("grade", 0), c["id"])

    demands.sort(key=scarcity)

    def continuity(t_id, c):
        bonus = 0.0
        if tc_load[(t_id, c["id"])] > 0:
            bonus += 0.35                                   # same section (e.g. English + Grammar)
        g = int(c.get("grade", 0))
        for other in classes:
            if other["id"] == c["id"] or tc_load[(t_id, other["id"])] == 0:
                continue
            og = int(other.get("grade", 0))
            if og == g:
                bonus += 0.15                               # sibling section of the same grade
            elif abs(og - g) == 1:
                bonus += 0.05
        return min(bonus, 0.6)

    for c, s, need in demands:
        qualified = [t for t in s.get("teacher_ids", []) if t in teachers]
        if not qualified:
            warnings.append("No teacher can teach %s (needed by %s)." % (s["name"], c["name"]))
            continue
        step = 2 if s.get("double_period") else 1
        remaining = need
        while remaining > 0:
            best, best_score, best_take = None, None, 0
            for t_id in qualified:
                room = min(cap(t_id) - load[t_id], tc_cap - tc_load[(t_id, c["id"])])
                take = remaining if room >= remaining else (room - room % step if allow_split else 0)
                if take <= 0:
                    continue
                full = 1.0 if take == remaining else 0.0
                score = (load[t_id] + take) / float(cap(t_id)) - continuity(t_id, c) - 0.5 * full
                if best_score is None or score < best_score:
                    best, best_score, best_take = t_id, score, take
            if best is None:
                warnings.append("Not enough teacher capacity for %s in %s: %d period(s) unassigned."
                                % (s["name"], c["name"], remaining))
                break
            add_alloc(c["id"], s["id"], best, best_take, False)
            remaining -= best_take

    # --- local search rebalancing ------------------------------------------------
    def pair_penalty(t_id, c_id, delta):
        """continuity cost: +1 for every distinct (teacher, class) pair that exists."""
        before = 1 if tc_load[(t_id, c_id)] > 0 else 0
        after = 1 if tc_load[(t_id, c_id)] + delta > 0 else 0
        return after - before

    W_PAIR = 14.0
    improved, rounds = True, 0
    while improved and rounds < 60:
        improved, rounds = False, rounds + 1
        order = sorted(range(len(allocs)), key=lambda i: -load[allocs[i]["teacher_id"]])
        for i in order:
            a = allocs[i]
            if a["fixed"]:
                continue
            src, c_id, p = a["teacher_id"], a["school_class_id"], a["periods"]
            s = subj_by_id[a["subject_id"]]
            best_t, best_gain = None, 1e-9
            for dst in s.get("teacher_ids", []):
                if dst == src or dst not in teachers:
                    continue
                if load[dst] + p > cap(dst) or tc_load[(dst, c_id)] + p > tc_cap:
                    continue
                # change in sum(load^2)
                d_sq = ((load[src] - p) ** 2 + (load[dst] + p) ** 2) - (load[src] ** 2 + load[dst] ** 2)
                d_pair = pair_penalty(src, c_id, -p) + pair_penalty(dst, c_id, p)
                gain = -(d_sq + W_PAIR * d_pair)
                if gain > best_gain:
                    best_t, best_gain = dst, gain
            if best_t is not None:
                load[src] -= p
                tc_load[(src, c_id)] -= p
                load[best_t] += p
                tc_load[(best_t, c_id)] += p
                a["teacher_id"] = best_t
                improved = True

    # merge allocations that ended up with the same (class, subject, teacher)
    merged: Dict[Tuple[int, int, int, bool], int] = defaultdict(int)
    for a in allocs:
        merged[(a["school_class_id"], a["subject_id"], a["teacher_id"], a["fixed"])] += a["periods"]
    split_keys = defaultdict(int)
    for (c_id, s_id, t_id, fx) in merged:
        split_keys[(c_id, s_id)] += 1
    result: List[dict] = []
    for (c_id, s_id, t_id, fx), p in sorted(merged.items()):
        result.append({"school_class_id": c_id, "subject_id": s_id, "teacher_id": t_id,
                       "periods": p, "fixed": fx, "is_split": split_keys[(c_id, s_id)] > 1})

    loads = []
    for t_id, t in teachers.items():
        loads.append({"teacher_id": t_id, "name": t.get("name"), "periods": load[t_id],
                      "max_periods_per_week": cap(t_id),
                      "classes": len({c for (tt, c), v in tc_load.items() if tt == t_id and v > 0})})
    vals = [l["periods"] for l in loads] or [0]
    mean = sum(vals) / float(len(vals))
    std = (sum((v - mean) ** 2 for v in vals) / float(len(vals))) ** 0.5
    return {
        "allocations": result,
        "teacher_loads": sorted(loads, key=lambda x: -x["periods"]),
        "warnings": warnings,
        "stats": {"mean_load": round(mean, 2), "std_load": round(std, 2),
                  "min_load": min(vals), "max_load": max(vals), "rebalance_rounds": rounds},
    }
