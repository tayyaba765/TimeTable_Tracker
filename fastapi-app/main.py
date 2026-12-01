"""
Timetable Solver API (FastAPI)

Run:   venv\\Scripts\\python -m uvicorn main:app --port 8001 --reload
Docs:  http://127.0.0.1:8001/docs
"""
from typing import List, Optional

from fastapi import FastAPI
from pydantic import BaseModel, Field

from timetable.algorithms import ALGORITHMS
from timetable.assigner import auto_assign
from timetable.core import validate_entries
from timetable.sample_data import build_payload
from timetable.service import generate, preflight

app = FastAPI(title="Timetable Solver", version="1.0.0",
              description="Auto-assigns teachers to sections and builds conflict-free timetables "
                          "with 5 different algorithms.")


class ClassIn(BaseModel):
    id: int
    name: str
    grade: int = 0


class SubjectIn(BaseModel):
    id: int
    name: str
    periods_per_week: int = 4
    grade_from: Optional[int] = 1
    grade_to: Optional[int] = 99
    room: Optional[str] = None
    double_period: bool = False
    max_per_day: int = 1
    is_morning_priority: bool = False
    teacher_ids: List[int] = []


class TeacherIn(BaseModel):
    id: int
    name: str
    max_periods_per_day: int = 6
    max_periods_per_week: int = 30


class AllocationIn(BaseModel):
    school_class_id: int
    subject_id: int
    teacher_id: int
    periods: int


class SchoolIn(BaseModel):
    days: int = Field(6, ge=1, le=7)
    periods: int = Field(8, ge=1, le=12)
    break_after: int = Field(4, ge=0, le=12, description="break after this many periods (0 = none)")
    max_teacher_class_per_day: int = Field(2, ge=1, le=8,
                                           description="a teacher meets one section at most N periods a day")
    allow_split: bool = Field(True, description="allow dividing one subject of a section between teachers")
    classes: List[ClassIn]
    subjects: List[SubjectIn]
    teachers: List[TeacherIn]
    allocations: List[AllocationIn] = Field([], description="fixed/locked teacher->section allocations")


class GenerateIn(SchoolIn):
    algorithms: List[str] = Field(list(ALGORITHMS), description="any of: " + ", ".join(ALGORITHMS))
    time_limit: float = Field(4.0, ge=1, le=60, description="seconds per algorithm")
    seed: Optional[int] = None
    auto_assign: bool = Field(False, description="ignore allocations and auto-assign everything")
    parallel: bool = True
    force: bool = False


class ValidateIn(SchoolIn):
    entries: List[dict]


@app.get("/")
def health():
    return {"status": "ok", "service": "timetable-solver", "algorithms": list(ALGORITHMS)}


@app.get("/algorithms")
def algorithms():
    return [{"key": k, **v} for k, v in ALGORITHMS.items()]


@app.post("/preflight")
def preflight_ep(body: SchoolIn):
    data = body.model_dump()
    return preflight(data, data.get("allocations"))


@app.post("/assign")
def assign_ep(body: SchoolIn):
    return auto_assign(body.model_dump())


@app.post("/generate")
def generate_ep(body: GenerateIn):
    return generate(body.model_dump())


@app.post("/validate")
def validate_ep(body: ValidateIn):
    data = body.model_dump()
    errors = validate_entries(data, data["allocations"], data["entries"])
    return {"valid": not errors, "errors": errors}


@app.get("/demo")
def demo(time_limit: float = 3.0):
    """Runs all 5 algorithms on the built-in sample school (from teachers-subjects.xlsx)."""
    payload = build_payload()
    payload["time_limit"] = time_limit
    result = generate(payload)
    for s in result["schedules"]:
        s.pop("entries", None)
    return result
