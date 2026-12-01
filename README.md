# School Timetable Project: Architecture & Solver Technical Summary
## Add subject and Weekly Quota 
subject name ,periods,lab_room,max_per_day,double_period,morning_priority
<img width="1600" height="900" alt="image" src="https://github.com/user-attachments/assets/bfa425c0-0e02-4e21-8036-f482562904bd" />
## Add teacher name Maximum periods per week, Max periods per day, select subjects taught 
<img width="1600" height="900" alt="image" src="https://github.com/user-attachments/assets/51be97bf-5c88-4a04-b654-363045402942" />
## Add sections for a growing school
<img width="1600" height="900" alt="image" src="https://github.com/user-attachments/assets/f5e17e77-b40b-46b7-8227-9e700b4aa5e8" />
## Capacity wise checking of subjects and teachers geography and history teacher for younger classes is missing or they will be accomoodated with best fill
<img width="1600" height="900" alt="image" src="https://github.com/user-attachments/assets/9c061a96-c1d2-4921-b987-dcdc4e600238" />
## Timetable for teachers
<img width="1600" height="900" alt="image" src="https://github.com/user-attachments/assets/48d2b65c-088a-4b2d-bb5a-e3a74d545b98" />
## Timetable for classes
<img width="1600" height="900" alt="image" src="https://github.com/user-attachments/assets/b3718efe-e35b-478b-91a0-5f92dd33a60a" />
## Live tracker to count the free teachers to be filled if a teacher not present or late
<img width="1600" height="900" alt="image" src="https://github.com/user-attachments/assets/8b5a0c2a-7b43-4d69-a78f-71e4f178cffd" />
## best algorithm
is genetic
Genetic: 🧬 "Evolve solutions."
Tabu: 🚫 "Search, but remember where I've been."
Simulated Annealing: 🔥 "Sometimes accept a bad move to escape."
Greedy: 🏃 "Take the best choice now."
CSP: 📋 "Follow the rules."
Backtracking: ↩️ "If stuck, go back."
MRV: 🎯 "Solve the most restricted thing first."
<img width="1600" height="900" alt="image" src="https://github.com/user-attachments/assets/474b80eb-80a0-40a6-98f0-3436573c26bd" />



| Rank | Algorithm | Type | Simple Idea | Your Result |
| :---: | :--- | :--- | :--- | :--- |
| 🥇 1 | **Genetic Algorithm** | Evolutionary / population-based | Creates many schedules and evolves the better ones | **Best** |
| 🥈 2 | **Tabu Search** | Local search / metaheuristic | Improves a schedule while remembering bad/recent moves | Very good |
| 🥉 3 | **Simulated Annealing** | Local search / metaheuristic | Makes improvements but sometimes accepts worse moves to escape traps. Starts with one solution and looks around it for a better solution. | Good |
| 4 | **Greedy + Repair** | Greedy / heuristic | Makes the best-looking choice now, then repairs problems | Fast but weaker |
| 5 | **CSP Backtracking (MRV)** | Constraint satisfaction / exact search | Tries possibilities while respecting constraints; backtracks when stuck. Uses Constraint Satisfaction Problem rules. | Very fast but poor soft-score |







Problem is a problem where you have:
1. Variables
2. Possible values
3. Rules/constraints and if does-not work go back and try again  | Very fast but poor soft-score |

A heuristic is a strategy that tries to find a good answer without necessarily checking every possible answer.
A metaheuristic is a more general strategy for guiding that search.
Optimization
     │
     └── Metaheuristics
           │
           ├── Tabu Search
           ├── Simulated Annealing
           └── Genetic Algorithm*

## Genetic algorithm
Algorithm 5: Genetic Algorithm
Type: population-based search over orderings, not timetables. This is called indirect encoding.
Chromosome: a permutation of all lesson indices.
Decoder: construct(order=chromosome, exact=False) builds a timetable. Fitness = 1000 × failed + cost.
Initial population (14): the difficulty-sorted order plus 13 perturbed copies. Each copy does n/4 random swaps within ±40 positions.
Evolve for 65% of the time:
Elitism: the best 2 go straight to the next generation.
Tournament selection: pick 3 random individuals, and the best is a parent. Do it twice.
Order Crossover (OX), 85% chance: copy a slice from parent 1 into the child. Fill the remaining slots using parent 2's order. The child stays a valid permutation.
Mutation, 60% chance: a few swaps of nearby lessons.
Decode each child to get its fitness.
Finish: decode the champion, repair it, then hill-climb until time ends. Random moves are kept only if Δ ≤ 0.
 <img width="1600" height="900" alt="image" src="https://github.com/user-attachments/assets/2460e661-9cb3-4e92-8d23-7c85cb294ca9" />

## Algorithm 4: Tabu Search
Type: local search with memory.
Same start as annealing.
Each iteration:
Sample 25 random neighbours. Apply each to measure Δ, then undo it.
Sort by Δ, best first.
Take the first one not tabu.
Aspiration: a tabu move is allowed anyway if it would beat the best cost ever seen.
Apply it and mark the old (lesson, old slot) tabu for 10 to 19 iterations.
Every 200 iterations, repair if anything is unplaced.
Return the best snapshot.

Keywords: tabu list, tenure, aspiration criterion, sampled neighbourhood, cycling.
Difference from annealing: tabu always takes the best available step, even if it is slightly worse, and uses memory to prevent loops. Annealing uses probability.

<img width="1600" height="900" alt="image" src="https://github.com/user-attachments/assets/fa180270-cebe-4f5c-98ea-05bf15a6ce2e" />

## Algorithm 3: Simulated Annealing
Type: single-solution local search that sometimes accepts worse moves. The name comes from slowly cooling metal.
Build a start with construct (noise 0.1) and repair.
Loop until time is up:
Temperature: T = 3.0 × (0.02 / 3.0)^(fraction of time used). This is geometric cooling.
Make one random neighbour (move or swap) and get Δ.
Metropolis rule: if Δ ≤ 0, accept. Else accept with probability exp(−Δ / T). If not accepted, undo.
Whenever the cost is a new best, save a snapshot of positions.
Return the best snapshot, not the final state.

Keywords: temperature, cooling schedule, Metropolis acceptance, escape local minima.
Behaviour: at high T, a +3 move is accepted about 37% of the time (e⁻¹). At low T (0.02), almost never.

<img width="1600" height="900" alt="image" src="https://github.com/user-attachments/assets/141421bb-a865-4c38-9ee1-cc2372d72773" />
## Algorithm 2: CSP Backtracking (MRV + forward checking)

Type: systematic tree search. It treats each lesson as a variable and its start slot as a value.

Compute each unplaced lesson's domain size = popcount(feasible_mask).
MRV (Minimum Remaining Values): pick the lesson with the smallest domain. Ties go to the longer lesson, then the harder one, then a random value.
If its domain is greater than 0:
take up to 4 best slots by quick_score (this is the branching limit)
place the first one and push a frame [lesson, candidates, index] on the stack
Forward checking: after each placement, recompute domains only for lessons that share the class, teacher or room. These are the "dirty" ones.
Dead end: if some lesson has domain 0, backtrack. Pop the last frame, remove its lesson, and try its next candidate if it is still legal. Otherwise pop further up. This is chronological backtracking.
Stop at 4000 backtracks or 70% of the time. Finish leftovers with repair.

Keywords: CSP, MRV, domain, forward checking, branching factor, backtrack limit.
Strength: very fast. Weakness: it only looks for any valid answer. It does no quality optimisation, so its score is the worst.

<img width="1600" height="900" alt="image" src="https://github.com/user-attachments/assets/6368d5f6-e1ec-4c2f-9bcd-973cd1a812b1" />

## Algorithm 1:Greedy Algorithm
Type: constructive heuristic with random restarts.

Restart 1: construct with no noise.
repair the leftovers.
Compute the cost and keep it if best so far.
Restarts 2 to 6 use 25% noise in the difficulty order. Extra restarts only run while within 60% of the time limit.
Return the best.

Keywords: most-constrained-first, ejection repair, restart, noise.
Strength: fast. Weakness: no improvement phase, so teacher gaps stay high.
<img width="1600" height="900" alt="image" src="https://github.com/user-attachments/assets/64aef738-7eed-4032-8c66-144be2d306e4" />
Best score <img width="1600" height="900" alt="image" src="https://github.com/user-attachments/assets/b45e854f-308f-44ef-824d-dad9833ac47f" />


<img width="1600" height="900" alt="image" src="https://github.com/user-attachments/assets/4cb3e963-b1fb-438f-824b-7db686ba2afc" />




## 1. Executive Summary & Scale

The system automates teacher workload allocation and period slotting for a school environment under strict operational constraints.

* **Domain Scale:**
  * Teachers ($T$): $32$
  * Class Sections ($S$): $16$ (Grade 1 Red/Blue through Grade 8 Red/Blue)
  * Subjects ($U$): $14$
  * Total Weekly Lessons ($L$): $680$
* **Grid Topology:** $6\text{ days} \times 8\text{ periods/day} = 48\text{ slots/section/week}$.
* **Core Objectives:**
  1. **Workload Allocation Stage:** Map Teacher $\times$ Subject $\times$ Section to assign weekly period quotas.
  2. **Period Slotting Stage:** Map allocated lessons to discrete slot indices $k \in \{0, 1, \dots, 47\}$.
  3. **Live Substitute Tracking:** Real-time lookup of ongoing lessons and available substitute teachers.

---

## 2. System Architecture

The project employs a decoupled two-service microservice pattern:

```
+------------------------------------+        JSON (HTTP)       +-----------------------------------+
|            Laravel App             |  --------------------->  |           FastAPI Solver          |
|         (PHP + SQLite @ 8000)      |                          |          (Python @ 8001)          |
|  - UI / Management Dashboard       |  <---------------------  |  - Workload Balancing Engine      |
|  - Database Storage & Persistence  |        Result Data       |  - 5 Parallel Search Algorithms   |
|  - Pre-flight Sanity Checks        |                          |  - Bitmask Optimization Core      |
|  - Live Substitute Tracker         |                          |  - Pure Math & Stateless Compute  |
+------------------------------------+                          +-----------------------------------+
```

### Technical Specs
| Service | Tech Stack | Port | Primary Responsibility |
| :--- | :--- | :---: | :--- |
| **Web Frontend / API** | Laravel (PHP) + SQLite | `8000` | User workflows, CRUD operations, database persistence, CSV exports, live monitoring (`/tracker`). |
| **Solver Core** | FastAPI (Python 3.x) | `8001` | Pure mathematical optimization, workload balancing, parallel execution of 5 search algorithms. |

### Database Schemas (7 Core Tables)
1. `teachers`: ID, name, max daily load ($L_d^{\max} = 6$), max weekly load ($L_w^{\max} = 30$).
2. `subjects`: ID, name, weekly quota ($Q_u$), lab flag, double-period flag, morning priority flag.
3. `subject_teacher`: Junction table for teacher qualification matrix ($M_{t,u} \in \{0,1\}$).
4. `school_classes`: Section definitions ($S$).
5. `allocations`: Mappings of $(t, u, s) \to \text{periods}$.
6. `timetable_versions`: Candidate schedule records and penalty scores.
7. `timetable_entries`: Slot-level records $(s, t, u, \text{slot\_index})$.

> **Database Safety Net:** Unique indexes exist across `(section_id, slot_index)` and `(teacher_id, slot_index)` to ensure zero double-booking at the persistence layer even in the event of solver software bugs.

---

## 3. Mathematical & System Notations

### Bitwise Grid Representation
Let $k \in \{0, 1, \dots, 47\}$ represent a specific weekly slot index ($k = d \cdot 8 + p$, where day $d \in \{0 \dots 5\}$ and period $p \in \{0 \dots 7\}$).

Each entity $e$ (Class $c$, Teacher $t$, Lab Room $r$) maintains a 48-bit bitmask integer $B_e \in [0, 2^{48}-1]$:

$$B_e = \sum_{k=0}^{47} b_{e,k} \cdot 2^k \quad \text{where } b_{e,k} = \begin{cases} 1 & \text{if occupied at slot } k \\ 0 & \text{if free at slot } k \end{cases}$$

Checking if slot $k$ is available across class $c$, teacher $t$, and lab $r$ reduces to an $\mathcal{O}(1)$ bitwise operation:

$$\text{IsAvailable}(c, t, r, k) = \Big( (B_c \mid B_t \mid B_r) \ \& \ (1 \ll k) \Big) == 0$$

### Key Algorithmic Concepts
* **Pre-flight Check:** Mathematical sanity check validating $\sum Q_u \le 48 \times |S|$ and $\sum L_w^{\max} \ge \sum Q_u$.
* **Continuity Bonus:** Objective term rewarding assigning related subjects (e.g., *English* and *English Grammar*) within section $s$ to the same teacher $t$ to minimize distinct teacher contacts per section.
* **Ejection Repair:** Local perturbation mechanism. When a lesson $l_i$ cannot be placed, an overlapping lesson $l_j$ is evicted, $l_i$ is placed in slot $k$, and $l_j$ is pushed into a queue. Evicted moves enter a Tabu list $T_{evict}$ for tenure $\tau$ to prevent infinite cycling.

---

## 4. Constraint Formulations & Objective Function

### Hard Constraints (Feasibility Criteria)
All candidates must achieve zero violations ($H_i = 0$):

1. **Class Collision:** $\forall c, k: \sum_{u} x_{c,u,k} \le 1$
2. **Teacher Collision:** $\forall t, k: \sum_{c} x_{c,t,k} \le 1$
3. **Lab Capacity:** $\forall r, k: \sum_{c} x_{c,r,k} \le 1$
4. **Teacher Daily/Weekly Limits:** $\sum_{k \in \text{Day}(d)} x_{t,k} \le 6$ and $\sum_{k=0}^{47} x_{t,k} \le 30$
5. **Teacher-Class Daily Frequency:** Max $2$ periods per teacher per class per day.
6. **Subject Daily Frequency:** Max $1$ instance of subject $u$ per class per day (unless marked as double-period).
7. **Double Period Contiguity:** Double periods must satisfy $k_2 = k_1 + 1$ and $k_1, k_2 \notin \text{Recess}$.
8. **Quota Completion:** Scheduled count equals weekly required quota $Q_u$.

### Soft Constraints & Cost Function
The global quality of a schedule is measured by minimizing the objective function $f(X)$:

$$f(X) = w_1 P_{\text{unplaced}} + w_2 P_{\text{holes}} + w_3 P_{\text{morning}} + w_4 P_{\text{gaps}} + w_5 P_{\text{imbalance}}$$

| Constraint Parameter | Variable Notation | Weight ($w_i$) | Objective Description |
| :--- | :---: | :---: | :--- |
| **Unplaced Lesson** | $P_{\text{unplaced}}$ | $1000$ | Massive penalty per unassigned lesson. |
| **Class Holes** | $P_{\text{holes}}$ | $4$ | Penalizes free periods occurring between scheduled classes in a student's day. |
| **Morning Misses** | $P_{\text{morning}}$ | $2$ | Penalizes placing core subjects (Maths, English, Science, Quran) after recess ($p \ge 4$). |
| **Teacher Gaps** | $P_{\text{gaps}}$ | $1$ | Idle periods between a teacher's first and last period on a given day. |
| **Teacher Imbalance** | $P_{\text{imbalance}}$ | $1$ | Variance of workload across daily teacher schedules $\sum_d (L_{t,d} - \bar{L}_t)^2$. |

---

## 5. Algorithmic Implementations

1. **Greedy + Ejection Repair:**
   * Sorts lessons by constraint strictness (double periods, sparse teacher availability).
   * Inserts into lowest-cost slot $k$; invokes ejection repair when stuck.
2. **CSP Backtracking (MRV - Minimum Remaining Values):**
   * Selects lesson variable with the narrowest domain size $|D(l_i)|$.
   * Backtracks recursively upon reaching an unresolvable domain state ($D(l_i) = \emptyset$).
3. **Simulated Annealing (SA):**
   * Maintains state $S$. Generates candidate state $S'$ via random swaps.
   * Accepts $S'$ if $\Delta E < 0$, else accepts with Boltzmann probability $P(\Delta E, T) = \exp\left(-\frac{\Delta E}{T}\right)$.
   * Cooling schedule: $T_{k+1} = \alpha T_k$ with geometric decay ($\alpha \approx 0.95$).
4. **Tabu Search:**
   * Explores neighborhood $N(S)$ by swapping lesson positions.
   * Maintains a Tabu list $T_{list}$ of inverse moves to prevent cycles.
   * **Aspiration Criterion:** Allows tabu moves if $f(S') < f(S_{\text{best}})$.
5. **Genetic Algorithm (GA):**
   * **Chromosome:** Ordinal permutation sequence of lessons to place.
   * **Operators:** Tournament Selection ($k=3$), Partially-Mapped Crossover (PMX), Swap Mutation, Elitism (top 5% preserved).

---

## 6. Benchmarks & Empirical Results

Evaluated across $680$ weekly lessons:

| Rank | Algorithm | Soft Penalty Score $f(X)$ | Runtime (s) | Key Characteristics |
| :---: | :--- | :---: | :---: | :--- |
| **1** | **Genetic Algorithm** | $\mathbf{204.33}$ | $33.0\text{s}$ | **Optimal:** Highest overall optimization quality & morning placement. |
| **2** | **Simulated Annealing** | $254.33$ | $33.0\text{s}$ | Highly balanced teacher workloads, low class holes ($1$). |
| **3** | **Tabu Search** | $256.33$ | $33.0\text{s}$ | **Zero class holes**, optimal compact schedules for students. |
| **4** | **Greedy + Repair** | $318.33$ | $1.9\text{s}$ | Rapid baseline solution generator. |
| **5** | **CSP Backtracking** | $514.33$ | $0.3\text{s}$ | Fastest feasible solution draft ($0$ hard rule violations). |

---

## 7. Operational & Deployment Guide

### Service Setup

#### Terminal 1: FastAPI Solver Engine (`8001`)
```powershell
cd d:\Timetable_tracker\fastapi-app
python -m venv venv
.\venv\Scripts\activate
pip install fastapi uvicorn
python -m pip install --upgrade fastapi pydantic pydantic-core uvicorn
uvicorn main:app --reload --port 8001
python -m uvicorn main:app --reload --port 8001
```

#### Terminal 2: Laravel Web Interface (`8000`)
```powershell
cd d:\Timetable_tracker\laravel-app
composer require guzzlehttp/guzzle
php artisan migrate:fresh --seed
php artisan serve --port=8000
```

Access Interface at: `http://127.0.0.1:8000`

### Operational Warnings
* **Database Resets:** Running `php artisan migrate:fresh --seed` drops all SQLite tables and reinstantiates the 32-teacher default seed data. Do not execute in live production environments.
* **Environment Isolation:** Do not re-initialize `venv` inside `fastapi-app` without backing up any custom runner shims (e.g., `venv\main.py`).

---
Rules
↓
Variables
↓
Constraints
↓
Objective
---

FEASIBLE
A valid timetable was found.
OPTIMAL
The solver proved that the timetable is optimal.
Other status
No usable solution was found.

## 8. Summary Statement

> The system couples a **Laravel** persistence and live-tracking application with a stateless **FastAPI** computational engine. Workload allocation is optimized via quadratic load-balancing search, while period slotting leverages 48-bit bitmask operations across five heuristic optimization algorithms to produce clash-free schedules for $680$ weekly lessons.
