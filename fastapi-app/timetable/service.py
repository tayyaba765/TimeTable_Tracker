"""Pipeline orchestration: pre-flight -> auto-assign -> run N algorithms -> validate -> rank."""
import random
import time
from collections import defaultdict
from concurrent.futures import ProcessPoolExecutor
from typing import List

from .algorithms import ALGORITHMS, RUNNERS
from .assigner import auto_assign
from .core import Problem, to_entries, validate_entries


def preflight(payload: dict, allocations: List[dict] = None) -> dict:
    """Human readable capacity checks that explain infeasibility before any solver runs."""
    days, periods = int(payload.get("days", 6)), int(payload.get("periods", 8))
    errors, warnings = [], []
    teachers = {t["id"]: t for t in payload["teachers"]}
    n_slots = days * periods
    for c in payload["classes"]:
        need = 0
        for s in payload["subjects"]:
            if (s.get("grade_from") or 1) <= int(c.get("grade", 0)) <= (s.get("grade_to") or 99):
                need += int(s["periods_per_week"])
        if need > n_slots:
            errors.append("%s needs %d periods/week but a %d-day x %d-period week has only %d slots."
                          % (c["name"], need, days, periods, n_slots))
    for s in payload["subjects"]:
        q = [t for t in s.get("teacher_ids", []) if t in teachers]
        n_cls = sum(1 for c in payload["classes"]
                    if (s.get("grade_from") or 1) <= int(c.get("grade", 0)) <= (s.get("grade_to") or 99))
        demand = n_cls * int(s["periods_per_week"])
        if demand and not q:
            errors.append("%s has no qualified teacher (needed %d periods/week)." % (s["name"], demand))
            continue
        cap = sum(int(teachers[t].get("max_periods_per_week", 30)) for t in q)
        if demand > cap:
            errors.append("%s requires %d periods/week across %d classes, but its %d teacher(s) can give at most %d."
                          % (s["name"], demand, n_cls, len(q), cap))
        if int(s["periods_per_week"]) > days * int(s.get("max_per_day", 1) or 1) * (2 if s.get("double_period") else 1):
            errors.append("%s: %d periods/week cannot fit with max %s per day over %d days."
                          % (s["name"], s["periods_per_week"], s.get("max_per_day", 1), days))
    total_demand = sum(int(s["periods_per_week"]) for c in payload["classes"] for s in payload["subjects"]
                       if (s.get("grade_from") or 1) <= int(c.get("grade", 0)) <= (s.get("grade_to") or 99))
    total_cap = sum(int(t.get("max_periods_per_week", 30)) for t in payload["teachers"])
    if total_demand > total_cap:
        errors.append("School needs %d teaching periods/week but all teachers together allow %d."
                      % (total_demand, total_cap))
    if allocations:
        per_t = defaultdict(int)
        for a in allocations:
            per_t[a["teacher_id"]] += int(a["periods"])
        for t_id, p in per_t.items():
            t = teachers.get(t_id)
            if t and p > int(t.get("max_periods_per_week", 30)):
                warnings.append("%s is allocated %d periods (> weekly max %s)." % (t["name"], p, t["max_periods_per_week"]))
            if t and p > days * int(t.get("max_periods_per_day", 6)):
                errors.append("%s is allocated %d periods but can only teach %d in %d days."
                              % (t["name"], p, days * int(t["max_periods_per_day"]), days))
    return {"ok": not errors, "errors": errors, "warnings": warnings,
            "total_demand": total_demand, "total_capacity": total_cap}


def _run_one(payload: dict, allocations: List[dict], name: str, seed: int, time_limit: float) -> dict:
    prob = Problem(payload, allocations)
    rng = random.Random(seed)
    t0 = time.time()
    st, stats = RUNNERS[name](prob, rng, time_limit)
    runtime = time.time() - t0
    entries = to_entries(st)
    violations = validate_entries(payload, allocations, entries)
    bd = st.breakdown()
    hard = [v for v in violations if "periods scheduled" not in v]
    return {
        "algorithm": name,
        "label": ALGORITHMS[name]["label"],
        "description": ALGORITHMS[name]["description"],
        "status": "complete" if not violations else ("partial" if not hard else "invalid"),
        "score": round(st.total_cost() - bd["unplaced_lessons"] * 1000.0, 2),
        "metrics": dict(bd, runtime_sec=round(runtime, 2), lessons=len(prob.lessons), **stats),
        "violations": violations[:50],
        "entries": entries,
    }


def generate(payload: dict) -> dict:
    allocations = payload.get("allocations") or []
    assignment = None
    if not allocations or payload.get("auto_assign"):
        assignment = auto_assign(payload)
        allocations = assignment["allocations"]
    pf = preflight(payload, allocations)
    if not pf["ok"] and not payload.get("force"):
        return {"ok": False, "preflight": pf, "assignment": assignment, "schedules": []}

    names = [a for a in (payload.get("algorithms") or list(RUNNERS)) if a in RUNNERS]
    time_limit = max(1.0, min(60.0, float(payload.get("time_limit", 4))))
    seed = int(payload.get("seed") or random.randrange(1, 10 ** 6))
    jobs = [(payload, allocations, n, seed * 31 + i, time_limit) for i, n in enumerate(names)]

    results = None
    if payload.get("parallel", True) and len(jobs) > 1:
        try:
            with ProcessPoolExecutor(max_workers=min(len(jobs), 5)) as ex:
                results = list(ex.map(_run_one, *zip(*jobs)))
        except Exception:  # e.g. restricted environments -> sequential fallback
            results = None
    if results is None:
        results = [_run_one(*j) for j in jobs]

    results.sort(key=lambda r: (r["status"] != "complete", r["metrics"]["unplaced_lessons"],
                                len(r["violations"]), r["score"]))
    for i, r in enumerate(results):
        r["rank"] = i + 1
    return {"ok": True, "seed": seed, "preflight": pf, "assignment": assignment,
            "allocations": allocations, "schedules": results}
