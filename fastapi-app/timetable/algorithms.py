"""
Five interchangeable timetable makers.  Each returns a State with every hard constraint satisfied
(lessons that truly cannot be placed are reported as `unplaced`).

  greedy        Randomised most-constrained-first greedy + ejection repair, best of N restarts
  backtracking  CSP backtracking: MRV variable ordering + forward checking (bitmask domains)
  annealing     Simulated annealing over feasible move/swap neighbourhood
  tabu          Tabu search with sampled neighbourhood and aspiration criterion
  genetic       Genetic algorithm over lesson-priority permutations (OX crossover) + repair
"""
import math
import random
import time
from typing import Callable, Dict, List, Tuple

from .core import (Problem, State, construct, iter_bits, popcount, random_neighbour, repair,
                   try_move, try_swap, undo)

ALGORITHMS: Dict[str, dict] = {
    "greedy": {"label": "Greedy + Repair",
               "description": "Places the hardest lessons first (labs, busy teachers) into the cheapest slot, "
                              "then fixes leftovers with min-conflict ejection. Fast, good baseline."},
    "backtracking": {"label": "CSP Backtracking (MRV)",
                     "description": "Classic constraint satisfaction: always schedules the lesson with the fewest "
                                    "legal slots next, forward-checks, and backtracks on dead ends."},
    "annealing": {"label": "Simulated Annealing",
                  "description": "Starts from greedy and keeps moving/swapping periods, sometimes accepting worse "
                                 "moves early (high temperature) to escape local minima."},
    "tabu": {"label": "Tabu Search",
             "description": "Evaluates a batch of moves each step, takes the best one that is not on the tabu "
                            "list (recently undone), so it never cycles."},
    "genetic": {"label": "Genetic Algorithm",
                "description": "Evolves a population of lesson orderings with crossover + mutation; each ordering "
                               "is decoded into a timetable and the fittest survives."},
}


def _deadline(limit: float) -> float:
    return time.time() + limit


# ---------------------------------------------------------------------------- 1. greedy
def run_greedy(prob: Problem, rng: random.Random, time_limit: float) -> Tuple[State, dict]:
    end = _deadline(time_limit * 0.6)
    best, best_cost, restarts = None, None, 0
    while restarts < 6 and (restarts == 0 or time.time() < end):
        restarts += 1
        st = State(prob)
        construct(st, rng, noise=0.25 if restarts > 1 else 0.0)
        repair(st, rng, time.time() + max(0.5, time_limit * 0.3))
        cost = st.total_cost()
        if best_cost is None or cost < best_cost:
            best, best_cost = st, cost
    return best, {"restarts": restarts}


# ---------------------------------------------------------------------------- 2. backtracking
def run_backtracking(prob: Problem, rng: random.Random, time_limit: float) -> Tuple[State, dict]:
    end = _deadline(time_limit * 0.7)
    st = State(prob)
    n = len(prob.lessons)
    unplaced = set(range(n))
    dom = [0] * n
    dirty = set(range(n))
    tie = [rng.random() for _ in range(n)]
    stack: List[list] = []          # frames: [lesson, candidates, index]
    nodes = backtracks = 0
    max_backtracks = 4000
    max_values = 4                  # branch factor cap per variable

    def mark(l):
        L = prob.lessons[l]
        dirty.update(prob.by_class[L.c])
        dirty.update(prob.by_teacher[L.t])
        if L.r >= 0:
            dirty.update(prob.by_room[L.r])

    def refresh():
        for x in dirty:
            if x in unplaced:
                dom[x] = popcount(st.feasible_mask(x))
        dirty.clear()

    def ordered_values(l):
        mask = st.feasible_mask(l)
        vals = sorted(iter_bits(mask), key=lambda s: st.quick_score(l, s) + rng.random() * 0.2)
        return vals[:max_values]

    def assign(frame):
        l, vals, i = frame
        st.place(l, vals[i])
        unplaced.discard(l)
        mark(l)

    gave_up = False
    while unplaced:
        if time.time() > end or backtracks > max_backtracks:
            gave_up = True
            break
        refresh()
        l = min(unplaced, key=lambda x: (dom[x], -prob.lessons[x].length, -prob.difficulty[x], tie[x]))
        if dom[l] > 0:
            nodes += 1
            frame = [l, ordered_values(l), 0]
            stack.append(frame)
            assign(frame)
            continue
        # dead end (some lesson has an empty domain) -> chronological backtrack
        backtracks += 1
        while stack:
            frame = stack[-1]
            st.remove(frame[0])
            unplaced.add(frame[0])
            mark(frame[0])
            frame[2] += 1
            if frame[2] < len(frame[1]) and (st.feasible_mask(frame[0]) >> frame[1][frame[2]]) & 1:
                assign(frame)
                break
            stack.pop()
        if not stack:
            gave_up = True
            break
    fallback = len(st.unplaced())
    if fallback:
        repair(st, rng, time.time() + max(1.0, time_limit * 0.3))
    return st, {"nodes": nodes, "backtracks": backtracks, "fallback_repair_lessons": fallback,
                "search_exhausted": gave_up}


# ---------------------------------------------------------------------------- 3. simulated annealing
def run_annealing(prob: Problem, rng: random.Random, time_limit: float) -> Tuple[State, dict]:
    start = time.time()
    st = State(prob)
    construct(st, rng, noise=0.1)
    repair(st, rng, start + time_limit * 0.3)
    end = start + time_limit
    cur = st.total_cost()
    best_cost, best_pos = cur, st.snapshot()
    T0, Tmin = 3.0, 0.02
    iters = accepted = 0
    while True:
        now = time.time()
        if now >= end:
            break
        frac = (now - start) / time_limit
        T = T0 * (Tmin / T0) ** frac                     # geometric cooling over wall-clock time
        if iters % 500 == 0 and st.unplaced():
            repair(st, rng, now + 0.2, max_iters=200)
            cur = st.total_cost()
        mv = random_neighbour(st, rng)
        iters += 1
        if mv is None:
            continue
        delta = mv[2]
        if delta <= 0 or rng.random() < math.exp(-delta / T):
            cur += delta
            accepted += 1
            if cur < best_cost - 1e-9:
                best_cost, best_pos = cur, st.snapshot()
        else:
            undo(st, mv)
    best = State.from_positions(prob, best_pos)
    return best, {"iterations": iters, "accepted": accepted}


# ---------------------------------------------------------------------------- 4. tabu search
def run_tabu(prob: Problem, rng: random.Random, time_limit: float) -> Tuple[State, dict]:
    start = time.time()
    st = State(prob)
    construct(st, rng, noise=0.1)
    repair(st, rng, start + time_limit * 0.3)
    end = start + time_limit
    cur = st.total_cost()
    best_cost, best_pos = cur, st.snapshot()
    tabu: Dict[Tuple[int, int], int] = {}
    it = 0
    sample = 25
    while time.time() < end:
        it += 1
        if it % 200 == 0 and st.unplaced():
            repair(st, rng, time.time() + 0.2, max_iters=200)
            cur = st.total_cost()
        candidates = []
        for _ in range(sample):
            mv = random_neighbour(st, rng)
            if mv is None:
                continue
            undo(st, mv)
            candidates.append(mv)
        chosen = None
        for mv in sorted(candidates, key=lambda m: m[2]):
            kind, args, delta = mv
            l, target = (args[0], args[2]) if kind == "move" else (args[0], st.pos[args[1]])
            is_tabu = tabu.get((l, target), 0) > it
            if not is_tabu or cur + delta < best_cost - 1e-9:      # aspiration
                chosen = mv
                break
        if chosen is None:
            continue
        kind, args, _ = chosen
        if kind == "move":
            l, old, new = args
            delta = try_move(st, l, new)
            if delta is None:
                continue
            tabu[(l, old)] = it + 10 + rng.randrange(10)
        else:
            a, b = args
            sa, sb = st.pos[a], st.pos[b]
            delta = try_swap(st, a, b)
            if delta is None:
                continue
            tabu[(a, sa)] = it + 10 + rng.randrange(10)
            tabu[(b, sb)] = it + 10 + rng.randrange(10)
        cur += delta
        if cur < best_cost - 1e-9:
            best_cost, best_pos = cur, st.snapshot()
    return State.from_positions(prob, best_pos), {"iterations": it}


# ---------------------------------------------------------------------------- 5. genetic algorithm
def run_genetic(prob: Problem, rng: random.Random, time_limit: float) -> Tuple[State, dict]:
    start = time.time()
    evolve_end = start + time_limit * 0.65
    n = len(prob.lessons)
    base = sorted(range(n), key=lambda l: -prob.difficulty[l])

    def decode(order):
        st = State(prob)
        failed = construct(st, rng, exact=False, order=order)
        return st, len(failed) * 1000.0 + st.total_cost()

    def perturb(order, k):
        o = list(order)
        for _ in range(k):
            i = rng.randrange(n)
            j = min(n - 1, max(0, i + rng.randint(-40, 40)))
            o[i], o[j] = o[j], o[i]
        return o

    def ox(p1, p2):
        a, b = sorted(rng.sample(range(n), 2))
        child = [None] * n
        child[a:b] = p1[a:b]
        used = set(p1[a:b])
        fill = [g for g in p2 if g not in used]
        k = 0
        for i in range(n):
            if child[i] is None:
                child[i] = fill[k]
                k += 1
        return child

    pop_size = 14
    population = [base] + [perturb(base, n // 4) for _ in range(pop_size - 1)]
    scored = [(decode(o)[1], o) for o in population]
    generations = 0
    while time.time() < evolve_end:
        generations += 1
        scored.sort(key=lambda x: x[0])
        nxt = scored[:2]                                   # elitism
        while len(nxt) < pop_size and time.time() < evolve_end:
            p1 = min(rng.sample(scored, 3), key=lambda x: x[0])[1]      # tournament selection
            p2 = min(rng.sample(scored, 3), key=lambda x: x[0])[1]
            child = ox(p1, p2) if rng.random() < 0.85 else list(p1)
            if rng.random() < 0.6:
                child = perturb(child, 1 + n // 60)
            nxt.append((decode(child)[1], child))
        scored = nxt
    scored.sort(key=lambda x: x[0])
    best_order = scored[0][1]
    st, fitness = decode(best_order)
    repair(st, rng, time.time() + max(0.5, time_limit * 0.15))
    # short hill-climb polish of the champion
    polish_end = start + time_limit
    cur = st.total_cost()
    while time.time() < polish_end:
        mv = random_neighbour(st, rng)
        if mv is None:
            continue
        if mv[2] <= 0:
            cur += mv[2]
        else:
            undo(st, mv)
    return st, {"generations": generations, "population": pop_size, "best_fitness": round(fitness, 2)}


RUNNERS: Dict[str, Callable] = {
    "greedy": run_greedy,
    "backtracking": run_backtracking,
    "annealing": run_annealing,
    "tabu": run_tabu,
    "genetic": run_genetic,
}
