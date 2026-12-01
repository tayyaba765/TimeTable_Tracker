# System Architecture (`ARCHITECTURE.md`)

This document describes the complete end-to-end architecture of the **School Timetable Planner, Multi-Algorithm Solver & Live Classroom Tracker** located in `d:\Timetable_tracker`.

---

## 1. High-Level Multi-Tier Architecture

The system uses a **decoupled two-service architecture**:
- **Web & Persistence Tier (`laravel-app/`, PHP 8.5 + Laravel 13 + SQLite)**: Handles admin input screens, relational data integrity, pre-flight capacity checks, timetable version management, CSV exports, and the real-time classroom/substitution tracker.
- **Compute & Optimization Tier (`fastapi-app/`, Python + FastAPI + Uvicorn)**: A stateless, high-speed mathematical optimization microservice that performs **Teacher → Section Auto-Assignment** and executes **5 parallel scheduling algorithms** using 64-bit integer bitmasks.

```mermaid
flowchart LR
    subgraph Admin["Browser (Admin / Principal)"]
        UI1["1. Subjects & Quotas"]
        UI2["2. Teachers & Subject Pool"]
        UI3["3. Classes & Sections"]
        UI4["4. Auto-Assign & Division Matrix"]
        UI5["5. 5-Algorithm Generator & Grid"]
        UI6["6. Live Period Tracker"]
    end

    subgraph Laravel["Laravel 13 Web Application (Port 8000)"]
        Controllers["Controllers\n(Dashboard, Subject, Teacher,\nSchoolClass, Allocation,\nTimetable, Tracker)"]
        Service["TimetableGeneratorService\n+ BellSchedule"]
        DB[("SQLite Database\n7 Normalized Tables\nUnique Slot Indexes")]
    end

    subgraph FastAPI["FastAPI Solver Microservice (Port 8001)"]
        API["FastAPI Endpoints\n/preflight, /assign,\n/generate, /validate"]
        Assigner["Phase 1: Auto-Assigner\n(Scarcity Greedy +\nVariance Local Search)"]
        Pool["Phase 2: ProcessPoolExecutor\n(5 Parallel Solvers)"]
        A1["1. Greedy + Repair"]
        A2["2. CSP Backtracking (MRV)"]
        A3["3. Simulated Annealing"]
        A4["4. Tabu Search"]
        A5["5. Genetic Algorithm"]
        Validator["Independent Hard-Constraint\nValidator & Ranker"]
    end

    Admin <-->|HTTP / Blade HTML| Controllers
    Controllers <--> Service
    Controllers <--> DB
    Service <--> DB
    Service <-->|JSON over HTTP\n127.0.0.1:8001| API
    API --> Assigner
    API --> Pool
    Pool --> A1 & A2 & A3 & A4 & A5
    A1 & A2 & A3 & A4 & A5 --> Validator
```

---

## 2. Directory & Module Structure

```text
d:\Timetable_tracker\
├── ARCHITECTURE.md                       # Complete system architecture guide
├── ALGORITHMS.md                         # Complete mathematical & algorithmic guide
├── STEP_BY_STEP_GUIDE.md                 # Step-by-step implementation walkthrough
├── teachers-subjects.xlsx                # Source 32-teacher, 14-subject, 16-section workbook
│
├── fastapi-app\                          # Python Optimization Microservice (Port 8001)
│   ├── main.py                           # FastAPI app, Pydantic schemas & REST endpoints
│   ├── test_engine.py                    # Standalone CLI benchmark & verification runner
│   ├── requirements.txt                  # Python dependencies (fastapi, uvicorn, pydantic)
│   ├── venv\                             # Python virtual environment
│   │   └── main.py                       # Entry-point shim forwarding to ../main.py
│   └── timetable\                        # Core solver package
│       ├── __init__.py
│       ├── assigner.py                   # Phase 1: Teacher -> Section auto-assign & load balancer
│       ├── core.py                       # Phase 2: Bitmask state, cost model, ejection repair, validator
│       ├── algorithms.py                 # 5 interchangeable schedule makers
│       ├── service.py                    # Pre-flight checks, multiprocess orchestration & ranking
│       └── sample_data.py                # Built-in 32-teacher school payload for standalone testing
│
└── laravel-app\                          # Laravel 13 Web Application (Port 8000)
    ├── config\
    │   └── timetable.php                 # Solver URL, bell schedule, days/periods, algorithm labels
    ├── database\
    │   ├── database.sqlite               # Relational database
    │   ├── migrations\
    │   │   └── 2026_11_16_000001_create_timetable_tables.php
    │   └── seeders\
    │       └── DatabaseSeeder.php        # Seeds 16 sections, 14 subjects, 32 teachers & Excel allocations
    ├── app\
    │   ├── Models\
    │   │   ├── Teacher.php               # Teacher entity + subject qualifications + allocations
    │   │   ├── Subject.php               # Subject quotas, grade range, lab room, double-period flag
    │   │   ├── SchoolClass.php           # Grade (1..8) + section (Red/Blue)
    │   │   ├── Allocation.php            # Teacher <-> Class <-> Subject weekly period assignment
    │   │   ├── TimetableVersion.php      # Candidate schedule metadata, metrics, rank & active flag
    │   │   └── TimetableEntry.php        # Individual (version, class, subject, teacher, day, period) slot
    │   ├── Services\
    │   │   ├── TimetableGeneratorService.php  # Payload builder, PHP pre-flight check, FastAPI client
    │   │   └── BellSchedule.php               # Period clock-time calculator & live period detector
    │   └── Http\Controllers\
    │       ├── DashboardController.php        # Pipeline status, pre-flight & 32-teacher summary table
    │       ├── SubjectController.php          # Step 1 CRUD + per-grade weekly quota totals
    │       ├── TeacherController.php          # Step 2 quick-entry form (Name + Subject checkboxes)
    │       ├── SchoolClassController.php      # Step 3 single & bulk section generator
    │       ├── AllocationController.php       # Step 4 auto-assign matrix, locks & subject division
    │       ├── TimetableController.php        # Step 5 multi-algorithm generator, batch comparison, CSV
    │       └── TrackerController.php          # Step 6 live period classroom & substitute teacher tracker
    ├── resources\views\
    │   ├── layouts\app.blade.php
    │   ├── dashboard.blade.php
    │   ├── subjects\index.blade.php
    │   ├── teachers\index.blade.php
    │   ├── classes\index.blade.php
    │   ├── allocations\index.blade.php
    │   ├── timetable\
    │   │   ├── generate.blade.php
    │   │   ├── batch.blade.php
    │   │   └── show.blade.php
    │   └── tracker\index.blade.php
    └── routes\web.php
```

---

## 3. Database Architecture & Entity-Relationship Diagram

The database schema in [`2026_11_16_000001_create_timetable_tables.php`](file:///d:/Timetable_tracker/laravel-app/database/migrations/2026_11_16_000001_create_timetable_tables.php) separates **Qualifications** (`subject_teacher`), **Section Assignments** (`allocations`), and **Scheduled Slots** (`timetable_versions` + `timetable_entries`).

```mermaid
erDiagram
    TEACHERS ||--o{ SUBJECT_TEACHER : "qualified for"
    SUBJECTS ||--o{ SUBJECT_TEACHER : "taught by pool"
    TEACHERS ||--o{ ALLOCATIONS : "assigned load"
    SUBJECTS ||--o{ ALLOCATIONS : "weekly quota"
    SCHOOL_CLASSES ||--o{ ALLOCATIONS : "section demand"
    TIMETABLE_VERSIONS ||--o{ TIMETABLE_ENTRIES : "contains slots"
    SCHOOL_CLASSES ||--o{ TIMETABLE_ENTRIES : "attends"
    SUBJECTS ||--o{ TIMETABLE_ENTRIES : "scheduled as"
    TEACHERS ||--o{ TIMETABLE_ENTRIES : "teaches"

    TEACHERS {
        bigint id PK
        string name
        tinyint max_periods_per_day "default 6"
        tinyint max_periods_per_week "default 30"
    }

    SUBJECTS {
        bigint id PK
        string name
        tinyint periods_per_week
        tinyint grade_from
        tinyint grade_to
        boolean requires_lab
        string room "science_lab | computer_lab | null"
        boolean double_period "2 consecutive slots"
        tinyint max_per_day "default 1"
        boolean is_morning_priority
        string color
    }

    SUBJECT_TEACHER {
        bigint id PK
        bigint teacher_id FK
        bigint subject_id FK
    }

    SCHOOL_CLASSES {
        bigint id PK
        string name "e.g. Grade 1 Red"
        tinyint grade "1..8"
        string section "Red | Blue"
    }

    ALLOCATIONS {
        bigint id PK
        bigint school_class_id FK
        bigint subject_id FK
        bigint teacher_id FK
        tinyint periods
        boolean locked "preserved during auto-assign"
        string source "auto | excel | manual"
    }

    TIMETABLE_VERSIONS {
        bigint id PK
        string batch "shared across 5 algos in 1 run"
        string algorithm "greedy|backtracking|annealing|tabu|genetic"
        string label
        string status "complete | partial | invalid"
        tinyint rank "1..5"
        float score "soft-constraint penalty"
        json metrics
        json violations
        boolean is_active
    }

    TIMETABLE_ENTRIES {
        bigint id PK
        bigint timetable_version_id FK
        bigint school_class_id FK
        bigint subject_id FK
        bigint teacher_id FK
        tinyint day "0=Mon .. 5=Sat"
        tinyint period "0..7"
        boolean is_double
    }
```

### Database-Level Integrity Guarantees
1. **No Duplicate Qualifications**: `UNIQUE(teacher_id, subject_id)` on `subject_teacher`.
2. **Unique Grade Sections**: `UNIQUE(grade, section)` on `school_classes`.
3. **Subject Division Support**: `UNIQUE(school_class_id, subject_id, teacher_id)` on `allocations` allows **multiple teachers to share one subject in the same class** (subject division) while preventing duplicate rows for the same teacher.
4. **Hard Double-Booking Protection**:
   - `UNIQUE(timetable_version_id, school_class_id, day, period)` (`unique_class_slot`) guarantees a class never has two subjects in the same period.
   - `UNIQUE(timetable_version_id, teacher_id, day, period)` (`unique_teacher_slot`) guarantees a teacher is never in two classes in the same period.

---

## 4. End-to-End Request & Data Flow Lifecycle

```mermaid
sequenceDiagram
    actor Admin
    participant UI as Laravel Controllers & Blade
    participant Svc as TimetableGeneratorService
    participant DB as SQLite Database
    participant API as FastAPI Solver (:8001)

    Admin->>UI: 1. Input Subjects, Teachers + Checkboxes, Classes
    UI->>DB: Save to subjects, teachers, subject_teacher, school_classes

    Admin->>UI: 2. Click "Auto-Assign & Balance 32 Teachers"
    UI->>Svc: autoAssign(mode = 'rebalance')
    Svc->>DB: Read classes, subjects + teacher_ids, teachers, locked allocations
    Svc->>API: POST /assign (JSON payload)
    API-->>Svc: Balanced allocations[] + teacher_loads[] + stats
    Svc->>DB: Transaction: replace unlocked rows in allocations

    Admin->>UI: 3. Click "Generate & Compare Schedules" (5 Algorithms)
    UI->>Svc: preflight(days)
    Svc-->>UI: Instant validation (coverage, capacity, daily/weekly caps)
    UI->>Svc: generate(algorithms, days, time_limit)
    Svc->>API: POST /generate (JSON payload + allocations)
    par Parallel ProcessPoolExecutor
        API->>API: Run Greedy + Repair
        API->>API: Run CSP Backtracking (MRV)
        API->>API: Run Simulated Annealing
        API->>API: Run Tabu Search
        API->>API: Run Genetic Algorithm
    end
    API->>API: Validate hard constraints & rank #1..#5 by soft score
    API-->>Svc: 5 ranked schedules with entries[] & metrics
    Svc->>DB: Transaction: insert 5 TimetableVersions + chunk-insert TimetableEntries
    Svc-->>UI: Redirect to /timetable/batch/{batch}

    Admin->>UI: 4. Inspect grids, activate best schedule & open /tracker
    UI->>DB: Query active TimetableVersion + BellSchedule::now()
    UI-->>Admin: Live classroom status across 16 sections + Free Substitute Teachers
```

---

## 5. Inter-Service JSON Contract (Laravel ↔ FastAPI)

### Request Payload (`POST /assign` and `POST /generate`)
Built by [`TimetableGeneratorService::payload()`](file:///d:/Timetable_tracker/laravel-app/app/Services/TimetableGeneratorService.php#L19-L55):
```json
{
  "days": 6,
  "periods": 8,
  "break_after": 4,
  "max_teacher_class_per_day": 2,
  "allow_split": true,
  "algorithms": ["greedy", "backtracking", "annealing", "tabu", "genetic"],
  "time_limit": 3.0,
  "classes": [
    {"id": 1, "name": "Grade 1 Red", "grade": 1}
  ],
  "subjects": [
    {
      "id": 1,
      "name": "English",
      "periods_per_week": 5,
      "grade_from": 1,
      "grade_to": 8,
      "room": null,
      "double_period": false,
      "max_per_day": 1,
      "is_morning_priority": true,
      "teacher_ids": [1, 2, 3, 4, 5, 6]
    }
  ],
  "teachers": [
    {"id": 1, "name": "Ayesha Tariq", "max_periods_per_day": 6, "max_periods_per_week": 30}
  ],
  "allocations": [
    {"school_class_id": 1, "subject_id": 1, "teacher_id": 1, "periods": 5}
  ]
}
```

### Response Payload (`POST /generate`)
```json
{
  "ok": true,
  "seed": 482910,
  "preflight": {"ok": true, "errors": [], "warnings": [], "total_demand": 680, "total_capacity": 960},
  "schedules": [
    {
      "rank": 1,
      "algorithm": "genetic",
      "label": "Genetic Algorithm",
      "status": "complete",
      "score": 204.33,
      "metrics": {
        "morning_misses": 6,
        "class_holes": 4,
        "teacher_gaps": 125,
        "teacher_imbalance": 32.1,
        "unplaced_lessons": 0,
        "runtime_sec": 3.0,
        "lessons": 648
      },
      "violations": [],
      "entries": [
        {"school_class_id": 1, "subject_id": 1, "teacher_id": 1, "day": 0, "period": 0, "is_double": false}
      ]
    }
  ]
}
```

---

## 6. Live Classroom Tracker & Bell Schedule Architecture

[`BellSchedule.php`](file:///d:/Timetable_tracker/laravel-app/app/Services/BellSchedule.php) and [`TrackerController.php`](file:///d:/Timetable_tracker/laravel-app/app/Http/Controllers/TrackerController.php) turn the static timetable into a live operational dashboard:
1. **Clock Mapping**: Starting from `TIMETABLE_START` (`08:00`), each period adds `40` minutes (`TIMETABLE_PERIOD_MINUTES`), automatically inserting a `20`-minute recess after Period 4 (`TIMETABLE_BREAK_AFTER = 4`).
2. **Real-Time Slot Detection**: Compares `Carbon::now('Asia/Karachi')` against the computed bell intervals to auto-select the active `(day, period)` when the principal opens `/tracker`.
3. **Substitute Teacher Ranking**: Identifies every teacher not teaching in the selected `(day, period)` and sorts them ascending by their total scheduled periods on that day (`$todayLoad[$teacher->id]`), surfacing the most rested free teachers at the top for instant substitution.
