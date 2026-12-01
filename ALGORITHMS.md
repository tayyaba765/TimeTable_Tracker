# Scheduling & Assignment Algorithms (`ALGORITHMS.md`)

This document provides the mathematical formulation, data structures, and step-by-step algorithmic specification for every solver in [`d:\Timetable_tracker\fastapi-app\timetable`](file:///d:/Timetable_tracker/fastapi-app/timetable).

---

## 1. Two-Stage Optimization Pipeline

School timetabling from simple `Teacher → Qualified Subjects` input combines two NP-hard problems:
1. **Stage 1 — Teacher-to-Section Workload Assignment ([`assigner.py`](file:///d:/Timetable_tracker/fastapi-app/timetable/assigner.py))**: Deciding *who* teaches *which subject* to *which class section* so workloads are balanced across all 32 teachers and section continuity is preserved.
2. **Stage 2 — Period Slotting & Metaheuristic Optimization ([`core.py`](file:///d:/Timetable_tracker/fastapi-app/timetable/core.py) & [`algorithms.py`](file:///d:/Timetable_tracker/fastapi-app/timetable/algorithms.py))**: Assigning concrete `(day, period)` time slots to all 680 weekly teaching periods across 16 sections without a single teacher, class, or lab-room clash.

```mermaid
flowchart TD
    Input["Input: 16 Sections, 14 Subjects, 32 Teachers + Qualified Subject Pools"]
    PF["Stage 0: Pre-Flight Capacity & Coverage Verification"]
    S1A["Stage 1A: Scarcity-Ordered Greedy Allocation\n(Most-Constrained Subject First + Continuity Bonus)"]
    S1B["Stage 1B: Subject Division\n(Split quota across 2 teachers when single capacity exceeded)"]
    S1C["Stage 1C: Local-Search Load Equalizer\n(Minimize Sum of Squared Loads + Teacher-Class Pair Penalty)"]
    Lessons["Expand Allocations into Atomic Lessons\n(Single 1-period lessons + Double 2-period lab blocks)"]
    Bitmask["64-Bit Integer Bitmask State Engine\nO(1) Feasibility Checks"]
    Alg1["Algorithm 1:\nGreedy + Ejection Repair"]
    Alg2["Algorithm 2:\nCSP Backtracking (MRV)"]
    Alg3["Algorithm 3:\nSimulated Annealing"]
    Alg4["Algorithm 4:\nTabu Search"]
    Alg5["Algorithm 5:\nGenetic Algorithm (OX)"]
    Rank["Independent Validator & Soft-Score Ranker (#1..#5)"]

    Input --> PF --> S1A --> S1B --> S1C --> Lessons --> Bitmask
    Bitmask --> Alg1 & Alg2 & Alg3 & Alg4 & Alg5 --> Rank
```

---

## 2. Stage 0: Pre-Flight Mathematical Checks ([`service.py`](file:///d:/Timetable_tracker/fastapi-app/timetable/service.py))

Before running any solver, both Laravel and FastAPI verify four necessary feasibility conditions:

1. **Subject Qualification Coverage**:
   $$\forall s \in S:\quad |Q_s| \ge 1$$
   where $Q_s \subseteq T$ is the set of teachers qualified to teach subject $s$.

2. **Section Weekly Slot Fit**:
   $$\forall c \in C:\quad \sum_{s \in S_c} q_s \le D \times P$$
   where $S_c$ is the set of subjects applicable to class $c$'s grade, $q_s$ is `periods_per_week`, $D$ is days per week (6), and $P$ is periods per day (8, giving $6 \times 8 = 48$ slots/week; Grades 1–4 require 41 and Grades 5–8 require 44).

3. **Subject Pool Capacity**:
   $$\forall s \in S:\quad \sum_{t \in Q_s} \text{Cap}^{\text{week}}_t \ge |C_s| \times q_s$$

4. **Teacher Daily-to-Weekly Feasibility**:
   $$\forall t \in T:\quad \text{Load}_t \le \min\left(\text{Cap}^{\text{week}}_t,\; D \times \text{Cap}^{\text{day}}_t\right)$$

---

## 3. Stage 1: Teacher → Section Auto-Assignment ([`assigner.py`](file:///d:/Timetable_tracker/fastapi-app/timetable/assigner.py))

### 3.1 Scarcity-First Demand Ordering
Each unallocated `(class c, subject s, needed_periods)` demand is sorted by **scarcity** so bottleneck subjects (fewest teachers or highest demand-to-capacity ratio) get first pick of teacher capacity:
$$\text{ScarcityKey}(c, s) = \left(|Q_s|,\; -\frac{\text{TotalDemand}(s)}{\sum_{t \in Q_s} \text{Cap}^{\text{week}}_t},\; -q_s,\; \text{grade}(c)\right)$$

### 3.2 Continuity-Aware Teacher Selection
For a demand `(c, s, need)`, every qualified teacher $t \in Q_s$ has available room:
$$\text{room}(t, c) = \min\big(\text{Cap}^{\text{week}}_t - \text{load}[t],\; D \cdot M_{\text{tc}} - \text{tc\_load}[t, c]\big)$$
where $M_{\text{tc}} = 2$ is the maximum periods per day a teacher may meet the same class ($D \cdot M_{\text{tc}} = 12$ periods/week).

Thus, if a teacher already teaches `English (5)` to `Grade 1 Red`, they still have $12 - 5 = 7$ periods of weekly room with `Grade 1 Red` and receive a **continuity bonus** to also take `English Grammar (4)` in `Grade 1 Red` (total $5 + 4 = 9 \le 12$, which schedules cleanly as 1–2 periods/day):

$$\text{Score}(t, c, \text{take}) = \frac{\text{load}[t] + \text{take}}{\text{Cap}^{\text{week}}_t} - \text{ContinuityBonus}(t, c) - 0.5 \cdot \mathbb{I}(\text{take} = \text{need})$$

where $\text{ContinuityBonus}(t, c)$ rewards:
- $+0.35$ if teacher $t$ already teaches another subject in the **same section** $c$ (e.g., `English + English Grammar` or `Urdu + Urdu Grammar`),
- $+0.15$ if teacher $t$ already teaches the **sibling section** of the same grade (e.g., `Grade 4 Red` and `Grade 4 Blue`),
- $+0.05$ if teacher $t$ teaches an **adjacent grade** ($|\text{grade}(c) - \text{grade}(c')| = 1$).

### 3.3 Automatic Subject Division
If no single teacher has enough remaining capacity for the full quota `need` (or if the admin splits a subject manually in Step 4), and `allow_split = True`, the assigner takes the maximum feasible chunk $\text{take} < \text{need}$ (in multiples of 2 for double-period subjects) from the best teacher and loops on the remaining $\text{need} - \text{take}$ periods with a second qualified teacher.

### 3.4 Variance-Minimizing Local Search Rebalancer
After initial greedy assignment, [`assigner.py`](file:///d:/Timetable_tracker/fastapi-app/timetable/assigner.py#L118-L163) runs up to 60 rounds of steepest-descent local search over unlocked allocations, moving an allocation of $p$ periods from teacher $t_{\text{src}}$ to another qualified teacher $t_{\text{dst}} \in Q_s$ whenever it strictly reduces the combined objective:

$$\Phi = \sum_{t \in T} (\text{load}[t])^2 \;+\; W_{\text{pair}} \sum_{t \in T} \sum_{c \in C} \mathbb{I}(\text{tc\_load}[t, c] > 0)$$

with $W_{\text{pair}} = 14.0$. Because $\Delta \big(\text{load}_{\text{src}}^2 + \text{load}_{\text{dst}}^2\big) = 2p(\text{load}_{\text{dst}} - \text{load}_{\text{src}} + p)$, transferring load from a heavier teacher to a lighter teacher quadratically compresses the spread across all 32 teachers while keeping each teacher focused on as few distinct sections as possible.

---

## 4. Stage 2: Bitmask Representation & Constraint Model ([`core.py`](file:///d:/Timetable_tracker/fastapi-app/timetable/core.py))

### 4.1 Lesson Expansion & Time-Slot Indexing
- Each week has $N_S = D \times P$ slots (for $D=6, P=8$, $N_S = 48$ slots indexed $0 \dots 47$, where $\text{slot} = d \cdot P + p$).
- Each allocation `(c, s, t, periods)` is expanded into atomic `Lesson` objects:
  - Single-period subjects (`double_period = False`) expand into `periods` lessons of `length = 1`.
  - Double-period labs (`Computer Lab`, `double_period = True`) expand into `periods // 2` lessons of `length = 2` consecutive periods.

### 4.2 $O(1)$ Bitmask Feasibility (`State.feasible_mask`)
Every class $c$, teacher $t$, and lab room $r$ maintains a 48-bit integer occupancy mask (`class_occ[c]`, `teacher_occ[t]`, `room_occ[r]`) where bit $k$ is `1` iff slot $k$ is busy.

To find all legal start slots for lesson $l = (c, s, t, r, \text{length})$ in $O(1)$ bitwise operations:
```python
busy = self.class_occ[L.c] | self.teacher_occ[L.t] | (self.room_occ[L.r] if L.r >= 0 else 0)
free = ~busy & self.full
if L.length == 2:
    # Both slot k and slot k+1 must be free, on the same day, and not straddling recess break
    free = free & (free >> 1) & self.valid_start[2]
```
Next, day-level counters filter out any day $d \in \{0 \dots D-1\}$ where placing lesson $l$ would violate:
- **H4 (Teacher Daily Max)**: `t_day[t][d] + L.length <= t_max_day[t]` (max 6 periods/day)
- **H5 (Teacher-Class Daily Cap)**: `tc_day[(t, c)][d] + L.length <= max_tc` (max **2 periods/day** with the same class)
- **H6 (Subject Daily Cap)**: `cs_day[(c, s)][d] + 1 <= s_max_day[s]` (max 1 session/day per subject)

Bitwise ANDing `free & day_mask` yields the exact bitmask of all conflict-free slots in a few CPU cycles.

### 4.3 Soft Objective Function (`State.total_cost`)
All 5 algorithms minimize the same weighted soft-constraint penalty:

$$f(\text{State}) = W_{\text{unplaced}} \cdot U + W_{\text{morning}} \cdot M + W_{\text{hole}} \cdot H + W_{\text{gap}} \cdot G + W_{\text{bal}} \cdot B$$

| Term | Weight | Formula / Meaning |
| :--- | :---: | :--- |
| $U$ (`unplaced_lessons`) | `1000.0` | Number of lessons not yet placed (0 in all complete schedules). |
| $M$ (`morning_misses`) | `2.0` | Periods of morning-priority subjects (`Maths`, `English`, `Science`, `Quran`) placed after the recess break ($p \ge 4$). |
| $H$ (`class_holes`) | `4.0` | Idle free periods *before* the last occupied period of a class's day (`bits.bit_length() - popcount(bits)`). Forces any free periods to the very end of the day. |
| $G$ (`teacher_gaps`) | `1.0` | Idle periods between a teacher's first and last lesson on day $d$: $(\text{last} - \text{first} + 1) - \text{popcount}(\text{bits})$. |
| $B$ (`teacher_imbalance`) | `1.0` | Daily workload variance across the week: $\sum_{t, d} \big(\text{t\_day}[t][d] - \bar{d}_t\big)^2$. |

Crucially, during local search moves/swaps, [`State.local_cost()`](file:///d:/Timetable_tracker/fastapi-app/timetable/core.py#L228-L240) recomputes **only** the affected `(teacher, day)` and `(class, day)` pairs in $O(1)$ incremental time.

### 4.4 Min-Conflict Ejection Chain Repair (`repair`)
Whenever a constructive pass cannot place a lesson $l$ because `feasible_mask(l) == 0`, [`repair()`](file:///d:/Timetable_tracker/fastapi-app/timetable/core.py#L345-L382) resolves the bottleneck without violating hard constraints:
1. Evaluates every structurally valid start slot $s$ using [`conflicts_for(st, l, s)`](file:///d:/Timetable_tracker/fastapi-app/timetable/core.py#L288-L342) to find the minimal set of existing lessons that block $l$ at slot $s$ (either by slot collision or daily cap).
2. Picks the non-tabu slot $s^*$ with the smallest conflict weight.
3. Ejects the blocking lessons back into the unplaced queue, marks their old slots tabu for $8 + \text{rand}(8)$ iterations so they cannot immediately bounce back, and places $l$ at $s^*$.
4. Repeats until `unplaced == 0`.

---

## 5. The 5 Scheduling Algorithms ([`algorithms.py`](file:///d:/Timetable_tracker/fastapi-app/timetable/algorithms.py))

### Algorithm 1: Randomized Greedy + Ejection Repair (`run_greedy`)
- **Strategy**: Sorts all lessons by static difficulty:
  $$\text{difficulty}(l) = 100 \cdot \text{length}_l + 50 \cdot \mathbb{I}(r_l \ge 0) + \text{TotalLoad}(t_l) + 0.5 \cdot \text{TotalLoad}(c_l) + 10 \cdot \mathbb{I}(\text{morning}_l)$$
  so double-period labs and heavily loaded teachers are placed first.
- For each lesson, evaluates every bit in `feasible_mask(l)` using exact incremental soft cost (`best_start_exact`) and places it in the minimum-penalty slot.
- Any leftover lessons are resolved by `repair()`. Runs up to 6 randomized restarts within the time budget and returns the lowest-cost schedule.

### Algorithm 2: CSP Backtracking with MRV & Forward Checking (`run_backtracking`)
- **Strategy**: Models timetabling as a Constraint Satisfaction Problem.
- **MRV (Minimum Remaining Values)**: At each search node, maintains the exact bitmask domain size $\text{dom}[l] = \text{popcount}(\text{feasible\_mask}(l))$ for all unplaced lessons, dirty-updating only lessons that share a class, teacher, or room with the last placed lesson.
- Always branches on the unplaced lesson with the **smallest domain** $\text{dom}[l]$ (ties broken by longest length and highest difficulty).
- **Value Ordering**: Orders candidate slots by `quick_score` (morning priority + early period + light teacher day) and caps branching factor at $k=4$.
- **Chronological Backtracking**: If any unplaced lesson's domain drops to `0`, backtracks up the search stack; if the backtrack cap (`4000` backtracks) or time budget is reached, completes any remaining lessons with `repair()`.

### Algorithm 3: Simulated Annealing (`run_annealing`)
- **Strategy**: Generates an initial conflict-free timetable via `construct() + repair()`, then explores the feasible neighborhood using two move operators in [`random_neighbour()`](file:///d:/Timetable_tracker/fastapi-app/timetable/core.py#L436-L466):
  1. **`try_move(l, new_start)`**: Moves lesson $l$ into an empty slot of the same class that satisfies all teacher/room/daily bitmasks.
  2. **`try_swap(a, b)`**: Swaps the time slots of two lessons $a, b$ belonging to the same class and having the same length, provided both teachers and rooms remain conflict-free.
- **Metropolis Acceptance & Geometric Cooling**:
  At wall-clock fraction $\tau \in [0, 1]$, temperature cools geometrically from $T_0 = 3.0$ to $T_{\min} = 0.02$:
  $$T(\tau) = T_0 \left(\frac{T_{\min}}{T_0}\right)^\tau, \qquad P(\text{accept}) = \begin{cases} 1 & \text{if } \Delta f \le 0 \\ \exp(-\Delta f / T(\tau)) & \text{if } \Delta f > 0 \end{cases}$$
  Allowing uphill moves early escapes local traps; tracking `best_pos` preserves the best schedule visited.

### Algorithm 4: Tabu Search (`run_tabu`)
- **Strategy**: Starts from a repaired greedy solution and performs aggressive neighborhood sampling at each iteration:
  1. Samples `sample = 25` feasible `move`/`swap` neighbors and computes their exact $\Delta f$.
  2. Sorts candidates from best (most negative $\Delta f$) to worst.
  3. Selects the best candidate whose `(lesson, old_slot)` pair is **not** on the tabu list — **or** overrides the tabu restriction via the **Aspiration Criterion** if the move produces a new global best (`cur + delta < best_cost`).
  4. Applies the move and records the reverse assignment in `tabu[(lesson, old_slot)] = iter + 10 + rand(10)` to prevent cycling.

### Algorithm 5: Genetic Algorithm with Order Crossover (`run_genetic`)
- **Representation**: Indirect chromosome encoding — each individual in the population ($N_{\text{pop}} = 14$) is a **permutation $\pi$ of all lesson indices** representing the priority order in which the decoder places lessons.
- **Decoder & Fitness**: Decodes permutation $\pi$ via `construct(order=π)` and scores fitness as $1000 \cdot U + f(\text{State})$.
- **Evolutionary Loop** (65% of time budget):
  - **Elitism**: Top 2 fittest chromosomes survive unchanged into the next generation.
  - **Tournament Selection**: Picks parents via 3-way tournament selection.
  - **Order Crossover (OX)**: Copies a random slice $\pi_1[a:b]$ from Parent 1 and fills the remaining positions in the relative order they appear in Parent 2, guaranteeing a valid permutation of lessons.
  - **Swap Mutation**: Swaps nearby lessons within a $\pm 40$ window with 60% probability.
- **Post-Evolution Polish** (final 35% of time budget): Decodes the champion permutation, runs `repair()` to ensure 0 unplaced lessons, and applies a greedy hill-climb (`Δf <= 0`) over feasible moves/swaps.

---

## 6. Benchmark Comparison on Your 32-Teacher School Dataset

Running [`test_engine.py`](file:///d:/Timetable_tracker/fastapi-app/test_engine.py) (`680` weekly periods across `16` sections, `32` teachers, `14` subjects, 3.0s budget):

| Rank | Algorithm | Hard Violations | Unplaced Lessons | Class Holes | Teacher Idle Gaps | Morning Misses | Soft Score | Runtime |
| :---: | :--- | :---: | :---: | :---: | :---: | :---: | :---: | :---: |
| **#1** | **Genetic Algorithm** | **0** | **0** | 4 | 125 | 6 | **204.33** | 3.0s |
| **#2** | **Simulated Annealing** | **0** | **0** | 1 | 135 | 25 | **254.33** | 3.0s |
| **#3** | **Tabu Search** | **0** | **0** | 0 | 149 | 27 | **256.33** | 3.0s |
| **#4** | **Greedy + Repair** | **0** | **0** | 8 | 183 | 14 | **318.33** | 1.9s |
| **#5** | **CSP Backtracking (MRV)** | **0** | **0** | 2 | 285 | 91 | **514.33** | 0.3s |

- **Want the fastest valid schedule (< 0.5s)?** Use **CSP Backtracking (MRV)** or **Greedy + Repair**.
- **Want zero class holes and tight teacher days?** Use **Tabu Search** or **Simulated Annealing**.
- **Want the best overall soft score and morning priority placement?** Use **Genetic Algorithm**.
