# Step-by-Step Guide: School Timetable Planner, 5-Algorithm Solver & Live Tracker

This document explains everything built in `d:\Timetable_tracker` to turn your **32-teacher, 14-subject, 16-section (`teachers-subjects.xlsx`)** dataset into a full **Laravel + FastAPI** timetable generator and live classroom tracker.

---

## Overview of the Architecture

Instead of forcing an administrator to manually map which of the 32 teachers teaches which specific class section and slot them into 8 periods by hand, the system splits the problem into **two automated phases**:

1. **Phase 1 — Teacher → Section Auto-Assignment & Workload Equalizer (`fastapi-app/timetable/assigner.py`)**
   - Takes `Teacher Name + Qualified Subjects` (plus any locked overrides or subject divisions).
   - Distributes subject quotas across all 16 sections (`Grade 1 Red/Blue` through `Grade 8 Red/Blue`) using a **Most-Constrained-First greedy allocator** followed by **Local-Search Variance Minimization** (`sum(load²)` + continuity bonus so the same teacher handles sibling sections or paired subjects like `English + English Grammar` and `Urdu + Urdu Grammar`).
   - Supports **Subject Division** (splitting a subject's weekly quota in one class across two teachers, or splitting theory vs. lab such as `Grade 5 Red` Science Theory with Rabia Anwar and Science Lab with Faisal Iqbal).

2. **Phase 2 — Multi-Algorithm 8-Period Timetable Solver (`fastapi-app/timetable/core.py` & `algorithms.py`)**
   - Expands every `(class, subject, teacher, periods)` allocation into individual or double-period lessons.
   - Uses 64-bit integer **bitmasks** for instant $O(1)$ slot feasibility checks across classes, teachers, and lab rooms.
   - Runs **5 distinct scheduling algorithms** in parallel, validates every hard constraint independently, ranks the resulting 5 timetables by soft-constraint quality, and saves all 5 versions in Laravel so the admin can inspect, compare, and activate the best one.

---

## Step 1: FastAPI Solver Engine (`d:\Timetable_tracker\fastapi-app`)

Because the existing virtual environment runs Python 3.7 (`fastapi-app/venv`), we engineered a zero-dependency, pure-Python bitmask constraint solver and metaheuristic suite that runs natively inside your existing `venv` without requiring C++ compiler toolchains.

### Files Created in `fastapi-app/`
- [`timetable/assigner.py`](file:///d:/Timetable_tracker/fastapi-app/timetable/assigner.py) — **Auto-Assignment & Rebalancing Step**:
  - Calculates section demands for every grade-applicable subject.
  - Sorts demands by scarcity (fewest qualified teachers first).
  - Assigns teachers while respecting `max_periods_per_week` (default 30) and the **at most 2 periods per teacher per class per day** cap (`days * max_teacher_class_per_day`).
  - Runs up to 60 rounds of swap/move local search to equalize weekly loads across all 32 teachers.
- [`timetable/core.py`](file:///d:/Timetable_tracker/fastapi-app/timetable/core.py) — **Bitmask State, Hard/Soft Constraints & Ejection Repair**:
  - **Hard Constraints Enforced (Zero Violations)**:
    - `H1`: At most 1 subject per class per period.
    - `H2`: At most 1 class per teacher per period (zero teacher clashes).
    - `H3`: At most 1 class per lab room (`science_lab`, `computer_lab`) per period.
    - `H4`: Teacher daily period cap (`max_periods_per_day`, default 6).
    - `H5`: Teacher meets the same class **at most 1 or 2 periods per day** (`max_teacher_class_per_day = 2`, e.g., English + English Grammar).
    - `H6`: At most `max_per_day` (default 1) session of the same subject in a class per day.
    - `H7`: Double-period labs (`Computer Lab`) occupy 2 consecutive periods and never straddle the mid-day recess break.
    - `H8`: Exact weekly quota delivered for every subject in every section.
  - **Soft Objectives Minimized**:
    - `S1`: Morning priority subjects (`Mathematics`, `English`, `Science Theory`, `Quran`) placed before the break.
    - `S2`: Zero idle "holes" inside a class's day.
    - `S3`: Minimal idle gaps between a teacher's first and last period of the day.
    - `S4`: Even daily workload across the days of the week for each teacher.
- [`timetable/algorithms.py`](file:///d:/Timetable_tracker/fastapi-app/timetable/algorithms.py) — **5 Scheduling Algorithms**:
  1. **Greedy + Ejection Repair (`greedy`)**: Most-difficult-first constructive heuristic with min-conflict tabu ejection repair across multiple restarts.
  2. **CSP Backtracking with MRV (`backtracking`)**: Minimum Remaining Values variable ordering + bitmask forward checking + chronological backtracking.
  3. **Simulated Annealing (`annealing`)**: Geometric cooling schedule over feasible move/swap neighborhoods that escapes local minima.
  4. **Tabu Search (`tabu`)**: Samples candidate moves/swaps each iteration, prevents cycling via a short-term tabu tenure list, and applies an aspiration criterion for new global bests.
  5. **Genetic Algorithm (`genetic`)**: Evolves a population of lesson priority permutations using Order Crossover (OX), tournament selection, mutation, and a final hill-climb polish.
- [`timetable/service.py`](file:///d:/Timetable_tracker/fastapi-app/timetable/service.py) — **Pre-Flight Validator & Parallel Runner**:
  - Runs pre-flight capacity checks, executes all 5 algorithms in parallel via `ProcessPoolExecutor`, validates all entries from scratch, and ranks the 5 candidate schedules `#1` to `#5`.
- [`main.py`](file:///d:/Timetable_tracker/fastapi-app/main.py) & [`venv/main.py`](file:///d:/Timetable_tracker/fastapi-app/venv/main.py) — **FastAPI Endpoints**:
  - `GET /` — Health check & available algorithms.
  - `POST /preflight` — Instant capacity and coverage check.
  - `POST /assign` — Auto-assigns teachers to class sections and equalizes workload.
  - `POST /generate` — Runs the 5 scheduling algorithms and returns ranked schedules.
  - `POST /validate` — Standalone constraint verifier.
  - `GET /demo` — Runs all 5 algorithms on the built-in 32-teacher school dataset.

---

## Step 2: Database Schema & Models (`d:\Timetable_tracker\laravel-app`)

Created migration [`2026_11_16_000001_create_timetable_tables.php`](file:///d:/Timetable_tracker/laravel-app/database/migrations/2026_11_16_000001_create_timetable_tables.php) and Eloquent models in `app/Models/`:

1. **`teachers` ([`Teacher.php`](file:///d:/Timetable_tracker/laravel-app/app/Models/Teacher.php))**: `name`, `max_periods_per_day` (default 6), `max_periods_per_week` (default 30).
2. **`subjects` ([`Subject.php`](file:///d:/Timetable_tracker/laravel-app/app/Models/Subject.php))**: `name`, `periods_per_week`, `grade_from`, `grade_to`, `requires_lab`, `room`, `double_period`, `max_per_day`, `is_morning_priority`, `color`.
3. **`subject_teacher` (Pivot)**: Many-to-many link recording which subjects each teacher is qualified to teach.
4. **`school_classes` ([`SchoolClass.php`](file:///d:/Timetable_tracker/laravel-app/app/Models/SchoolClass.php))**: `name` (e.g. `Grade 1 Red`), `grade` (`1..8`), `section` (`Red`, `Blue`).
5. **`allocations` ([`Allocation.php`](file:///d:/Timetable_tracker/laravel-app/app/Models/Allocation.php))**: Maps `(school_class_id, subject_id, teacher_id, periods, locked, source)`. Supports both automatic pool assignment and locked manual overrides / subject divisions.
6. **`timetable_versions` ([`TimetableVersion.php`](file:///d:/Timetable_tracker/laravel-app/app/Models/TimetableVersion.php))**: Stores each generated schedule candidate (`batch`, `algorithm`, `label`, `status`, `rank`, `score`, `metrics`, `is_active`).
7. **`timetable_entries` ([`TimetableEntry.php`](file:///d:/Timetable_tracker/laravel-app/app/Models/TimetableEntry.php))**: Stores individual `(timetable_version_id, school_class_id, subject_id, teacher_id, day, period, is_double)` slots with unique database indexes preventing class or teacher double-booking:
   - `unique(['timetable_version_id', 'school_class_id', 'day', 'period'])`
   - `unique(['timetable_version_id', 'teacher_id', 'day', 'period'])`

---

## Step 3: Seeding Your Exact 32-Teacher Excel Data (`DatabaseSeeder.php`)

[`database/seeders/DatabaseSeeder.php`](file:///d:/Timetable_tracker/laravel-app/database/seeders/DatabaseSeeder.php) populates:
- **16 Class Sections**: `Grade 1 Red`, `Grade 1 Blue` … `Grade 8 Red`, `Grade 8 Blue`.
- **14 Subjects**:
  - Grades 1–8: `English (5)`, `English Grammar (4)`, `Urdu (5)`, `Urdu Grammar (4)`, `Mathematics (5)`, `Science Theory (4)`, `Science Lab (1, science_lab)`, `Computer Theory (1)`, `Computer Lab (2, computer_lab, double period)`, `Islamiat (4)`, `Quran (1)`.
  - Grades 1–4: `SST (5)` (Total = 41 periods/week).
  - Grades 5–8: `Geography (4)` + `History (4)` (Total = 44 periods/week).
- **All 32 Teachers** from `teachers-subjects.xlsx` (`Ayesha Tariq`, `Hina Malik`, `Sana Farooq`, `Kiran Waheed`, `Amna Sheikh`, `Mehwish Hayat`, `Bilal Ahmed`, `Kamran Shah`, `Tariq Mehmood`, `Faisal Iqbal`, `Zara Siddiqui`, `Rabia Anwar`, `Fatima Zahra`, `Zeeshan Haider`, `Nadia Javed`, `Salman Yousaf`, `Daniyal Abbas`, `Fahad Mustafa`, `Usman Ali`, `Sadia Khan`, `Hamza Raza`, `Mahnoor Butt`, `Waqas Akram`, `Sidra Aslam`, `Adeel Hussain`, `Junaid Jamshed`, `Bushra Naeem`, `Omar Farooq`, `Hassan Riaz`, `Maryam Nawaz`, `Imran Qureshi`, `Nimra Chaudhry`), including their subject qualifications and initial section allocations.

---

## Step 4: Laravel Services, Pre-Flight Check & Controllers

- [`app/Services/TimetableGeneratorService.php`](file:///d:/Timetable_tracker/laravel-app/app/Services/TimetableGeneratorService.php):
  - **`preflight()`**: Runs instant human-readable checks in Laravel before calling Python:
    1. Missing subject coverage (`No teacher is assigned to teach X`).
    2. Section total quota vs. available weekly slots (`days × periods`).
    3. Total qualified teacher capacity vs. total class demand per subject:
       $$\text{Total Qualified Teachers for } s \times \text{Max Weekly Periods} \ge \text{Number of Applicable Classes} \times \text{Subject Weekly Quota}$$
    4. Teacher daily/weekly cap and 2-periods-per-class-per-day cap checks.
  - **`autoAssign()`**: Calls FastAPI `POST /assign` and saves balanced allocations into `allocations`.
  - **`generate()`**: Calls FastAPI `POST /generate`, saves all 5 algorithm schedules under a shared `batch` ID, and auto-activates the `#1` ranked complete schedule.
- [`app/Services/BellSchedule.php`](file:///d:/Timetable_tracker/laravel-app/app/Services/BellSchedule.php): Computes period start/end clock times (default 08:00 start, 40-min periods, 20-min break after Period 4) and detects the live active day & period.

---

## Step 5: Blade UI Screens (`resources/views/`)

1. **Dashboard ([`resources/views/dashboard.blade.php`](file:///d:/Timetable_tracker/laravel-app/resources/views/dashboard.blade.php))**:
   - Displays live FastAPI solver status, 6-step progress cards, Pre-Flight validation panel, one-click Auto-Assign & 5-Algorithm Generate buttons, Subjects & Classes summary cards, and the complete 32-Teacher Roster table showing assigned classes/sections, subjects taught, slot counts, and weekly period loads.
2. **1. Subjects & Weekly Quotas ([`resources/views/subjects/index.blade.php`](file:///d:/Timetable_tracker/laravel-app/resources/views/subjects/index.blade.php))**:
   - Define subjects, weekly quotas, grade ranges, lab rooms, double-period flags, and morning priority. Shows per-grade total periods/week.
3. **2. Teachers & Their Subjects ([`resources/views/teachers/index.blade.php`](file:///d:/Timetable_tracker/laravel-app/resources/views/teachers/index.blade.php))**:
   - Quick-entry form to type a Teacher Name, check their qualified subjects, set daily/weekly limits, and trigger auto-assignment or timetable generation.
4. **3. Classes / Sections ([`resources/views/classes/index.blade.php`](file:///d:/Timetable_tracker/laravel-app/resources/views/classes/index.blade.php))**:
   - Single or bulk section creator (`Grades 1..8 × Red, Blue`).
5. **4. Auto-Assign & Subject Division Matrix ([`resources/views/allocations/index.blade.php`](file:///d:/Timetable_tracker/laravel-app/resources/views/allocations/index.blade.php))**:
   - Interactive `Subject × Section` matrix showing which teacher teaches which section. Click any class column header to lock an override or **divide a subject** across two teachers.
6. **5. Multi-Algorithm Generator, Comparison & Grid Viewer ([`resources/views/timetable/generate.blade.php`](file:///d:/Timetable_tracker/laravel-app/resources/views/timetable/generate.blade.php), [`batch.blade.php`](file:///d:/Timetable_tracker/laravel-app/resources/views/timetable/batch.blade.php), [`show.blade.php`](file:///d:/Timetable_tracker/laravel-app/resources/views/timetable/show.blade.php))**:
   - Compares all 5 algorithms side-by-side (Rank, Soft Score, Unplaced Lessons, Class Holes, Teacher Idle Gaps, Morning Misses, Runtime) and lets you inspect any schedule by **Class Section**, **Teacher**, or **Master Day Grid**, activate a schedule, or export to CSV.
7. **6. Live Classroom Tracker ([`resources/views/tracker/index.blade.php`](file:///d:/Timetable_tracker/laravel-app/resources/views/tracker/index.blade.php))**:
   - Shows what all 16 sections are studying right now (and next period), plus the list of **Free Teachers** available for substitution ordered by lightest daily load.

---

## How to Run the Application

### 1. Start the FastAPI Solver Service (Port 8001)
```powershell
cd d:\Timetable_tracker\fastapi-app
.\venv\Scripts\python.exe -m uvicorn main:app --host 127.0.0.1 --port 8001 --reload
```

### 2. Start the Laravel Web Application (Port 8000)
```powershell
cd d:\Timetable_tracker\laravel-app
php artisan migrate:fresh --seed
php artisan serve --port=8000
```

Then open **http://127.0.0.1:8000** in your browser.
uvicorn main:app --reload --port 8001
 python -m venv venv    
 cd fastapi-app      
 venv\Scripts\activate    

 pip install fastapi uvicorn    
 uvicorn main:app --reload --port 8001
 composer require guzzlehttp/guzzle   