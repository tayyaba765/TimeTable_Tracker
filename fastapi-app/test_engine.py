"""Standalone engine check:  venv\\Scripts\\python test_engine.py"""
import sys
import time

from timetable.assigner import auto_assign
from timetable.sample_data import build_payload
from timetable.service import generate


def main():
    limit = float(sys.argv[1]) if len(sys.argv) > 1 else 3.0
    payload = build_payload()
    a = auto_assign(payload)
    print("ASSIGNMENT stats:", a["stats"], "warnings:", a["warnings"])
    for l in a["teacher_loads"]:
        print("  %-16s %2d periods  %d sections" % (l["name"], l["periods"], l["classes"]))
    splits = [x for x in a["allocations"] if x["is_split"]]
    print("  split (divided) allocations:", len(splits))

    payload["time_limit"] = limit
    payload["seed"] = 7
    t0 = time.time()
    res = generate(payload)
    print("\nGENERATE ok=%s in %.1fs  preflight=%s" % (res["ok"], time.time() - t0, res["preflight"]))
    ok = True
    for s in res["schedules"]:
        m = s["metrics"]
        print("#%d %-24s %-9s score=%-8s unplaced=%d holes=%d gaps=%d morning=%d viol=%d %.1fs"
              % (s["rank"], s["label"], s["status"], s["score"], m["unplaced_lessons"], m["class_holes"],
                 m["teacher_gaps"], m["morning_misses"], len(s["violations"]), m["runtime_sec"]))
        if s["violations"]:
            ok = False
            print("    ", s["violations"][:5])
    sys.exit(0 if ok else 1)


if __name__ == "__main__":
    main()
