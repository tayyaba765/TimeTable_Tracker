<?php

return [
    // FastAPI solver service
    'solver_url' => env('TIMETABLE_SOLVER_URL', 'http://127.0.0.1:8001'),
    'solver_timeout' => (int) env('TIMETABLE_SOLVER_TIMEOUT', 300),

    // School week
    'days' => (int) env('TIMETABLE_DAYS', 6),            // 6 = Mon..Sat (48 slots) - your grades 5-8 need 44
    'periods' => (int) env('TIMETABLE_PERIODS', 8),
    'break_after' => (int) env('TIMETABLE_BREAK_AFTER', 4),  // break after 4th period
    'max_teacher_class_per_day' => (int) env('TIMETABLE_MAX_TEACHER_CLASS_PER_DAY', 2),

    // Bell schedule (used by the live tracker)
    'timezone' => env('TIMETABLE_TIMEZONE', 'Asia/Karachi'),
    'school_start' => env('TIMETABLE_START', '08:00'),
    'period_minutes' => (int) env('TIMETABLE_PERIOD_MINUTES', 40),
    'break_minutes' => (int) env('TIMETABLE_BREAK_MINUTES', 20),

    'day_names' => ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'],

    'algorithms' => [
        'greedy' => 'Greedy + Repair',
        'backtracking' => 'CSP Backtracking (MRV)',
        'annealing' => 'Simulated Annealing',
        'tabu' => 'Tabu Search',
        'genetic' => 'Genetic Algorithm',
    ],
];
