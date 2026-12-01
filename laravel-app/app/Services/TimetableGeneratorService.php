<?php

namespace App\Services;

use App\Models\Allocation;
use App\Models\SchoolClass;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\TimetableEntry;
use App\Models\TimetableVersion;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

class TimetableGeneratorService
{
    /** Build the JSON the FastAPI solver understands. */
    public function payload(?int $days = null, bool $withAllocations = true, bool $onlyLocked = false): array
    {
        $payload = [
            'days' => $days ?? config('timetable.days'),
            'periods' => config('timetable.periods'),
            'break_after' => config('timetable.break_after'),
            'max_teacher_class_per_day' => config('timetable.max_teacher_class_per_day'),
            'allow_split' => true,
            'classes' => SchoolClass::ordered()->get()->map(fn ($c) => [
                'id' => $c->id, 'name' => $c->name, 'grade' => $c->grade,
            ])->values()->all(),
            'subjects' => Subject::with('teachers:id')->get()->map(fn ($s) => [
                'id' => $s->id,
                'name' => $s->name,
                'periods_per_week' => $s->periods_per_week,
                'grade_from' => $s->grade_from,
                'grade_to' => $s->grade_to,
                'room' => $s->room ?: ($s->requires_lab ? 'lab_'.$s->id : null),
                'double_period' => $s->double_period,
                'max_per_day' => $s->max_per_day,
                'is_morning_priority' => $s->is_morning_priority,
                'teacher_ids' => $s->teachers->pluck('id')->all(),
            ])->values()->all(),
            'teachers' => Teacher::all(['id', 'name', 'max_periods_per_day', 'max_periods_per_week'])->toArray(),
            'allocations' => [],
        ];

        if ($withAllocations) {
            $q = Allocation::query();
            if ($onlyLocked) {
                $q->where('locked', true);
            }
            $payload['allocations'] = $q->get(['school_class_id', 'subject_id', 'teacher_id', 'periods'])->toArray();
        }

        return $payload;
    }

    /**
     * Laravel-side pre-flight check: instant, human readable warnings before calling the solver.
     *
     * @return array{errors: string[], warnings: string[]}
     */
    public function preflight(?int $days = null): array
    {
        $days = $days ?? config('timetable.days');
        $periods = config('timetable.periods');
        $errors = [];
        $warnings = [];
        $classes = SchoolClass::ordered()->get();
        $subjects = Subject::with('teachers')->get();

        if ($classes->isEmpty()) {
            $errors[] = 'Add at least one class/section first.';
        }
        if ($subjects->isEmpty()) {
            $errors[] = 'Add subjects and weekly quotas first.';
        }

        // Missing subject coverage
        foreach ($subjects as $s) {
            if ($s->teachers->isEmpty() && $classes->contains(fn ($c) => $s->appliesToGrade($c->grade))) {
                $errors[] = "No teacher is assigned to teach {$s->name}.";
            }
        }

        // Each section must fit into the week
        foreach ($classes as $c) {
            $need = $subjects->filter(fn ($s) => $s->appliesToGrade($c->grade))->sum('periods_per_week');
            if ($need > $days * $periods) {
                $errors[] = "{$c->name} needs {$need} periods/week but {$days} days × {$periods} periods = "
                    .($days * $periods).' slots. Use a 6-day week or reduce quotas.';
            }
        }

        // Insufficient teacher capacity per subject
        foreach ($subjects as $s) {
            $nClasses = $classes->filter(fn ($c) => $s->appliesToGrade($c->grade))->count();
            $demand = $nClasses * $s->periods_per_week;
            $cap = $s->teachers->sum('max_periods_per_week');
            if ($demand > 0 && $s->teachers->isNotEmpty() && $demand > $cap) {
                $n = $s->teachers->count();
                $errors[] = "{$s->name} requires {$demand} periods/week across {$nClasses} classes, but you only have "
                    ."{$n} {$s->name} teacher(s) (max {$cap} periods). Please assign at least 1 more {$s->name} teacher.";
            }
        }

        // Allocations sanity (manual overrides can break things)
        $allocs = Allocation::with('teacher', 'subject', 'schoolClass')->get();
        foreach ($allocs->groupBy('teacher_id') as $rows) {
            $t = $rows->first()->teacher;
            $sum = $rows->sum('periods');
            if ($sum > $t->max_periods_per_week) {
                $warnings[] = "{$t->name} is allocated {$sum} periods (weekly max {$t->max_periods_per_week}).";
            }
            if ($sum > $days * $t->max_periods_per_day) {
                $errors[] = "{$t->name} is allocated {$sum} periods but can teach at most "
                    .($days * $t->max_periods_per_day)." in {$days} days.";
            }
        }
        $maxTc = $days * config('timetable.max_teacher_class_per_day');
        foreach ($allocs->groupBy(fn ($a) => $a->teacher_id.'-'.$a->school_class_id) as $rows) {
            if ($rows->sum('periods') > $maxTc) {
                $a = $rows->first();
                $errors[] = "{$a->teacher->name} has {$rows->sum('periods')} periods with {$a->schoolClass->name}; "
                    ."the 2-per-day rule allows only {$maxTc}. Divide the subject with another teacher.";
            }
        }
        foreach ($allocs->groupBy(fn ($a) => $a->school_class_id.'-'.$a->subject_id) as $rows) {
            $a = $rows->first();
            if ($rows->sum('periods') !== $a->subject->periods_per_week) {
                $warnings[] = "{$a->schoolClass->name} / {$a->subject->name}: allocated {$rows->sum('periods')} of "
                    ."{$a->subject->periods_per_week} periods (missing periods are auto-assigned).";
            }
        }

        return ['errors' => $errors, 'warnings' => $warnings];
    }

    /** Call the FastAPI solver. */
    protected function call(string $endpoint, array $payload): array
    {
        try {
            $response = Http::timeout(config('timetable.solver_timeout'))
                ->acceptJson()
                ->post(rtrim(config('timetable.solver_url'), '/').$endpoint, $payload);
        } catch (ConnectionException $e) {
            throw new RuntimeException('Cannot reach the FastAPI solver at '.config('timetable.solver_url')
                .'. Start it with: cd fastapi-app && venv\\Scripts\\python -m uvicorn main:app --port 8001');
        }
        if (! $response->successful()) {
            throw new RuntimeException('Solver error ('.$response->status().'): '.Str::limit($response->body(), 400));
        }

        return $response->json();
    }

    public function solverOnline(): bool
    {
        try {
            return Http::timeout(2)->get(config('timetable.solver_url'))->successful();
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * STEP 1 - auto-assign teachers to sections.
     * mode "fill"      : keep every existing allocation, only fill what is missing
     * mode "rebalance" : keep only locked allocations, recompute everything else for an even load
     */
    public function autoAssign(string $mode = 'rebalance'): array
    {
        $payload = $this->payload(null, true, $mode === 'rebalance');
        $result = $this->call('/assign', $payload);

        DB::transaction(function () use ($mode, $result) {
            if ($mode === 'rebalance') {
                Allocation::where('locked', false)->delete();
            }
            foreach ($result['allocations'] as $a) {
                if ($a['fixed']) {
                    continue;   // already stored
                }
                $row = Allocation::firstOrNew([
                    'school_class_id' => $a['school_class_id'],
                    'subject_id' => $a['subject_id'],
                    'teacher_id' => $a['teacher_id'],
                ]);
                $row->periods = ($row->exists ? $row->periods : 0) + $a['periods'];
                $row->source = $row->source ?? 'auto';
                $row->locked = $row->locked ?? false;
                $row->save();
            }
        });

        return $result;
    }

    /**
     * STEP 2 - run the selected algorithms and store every candidate timetable as a version.
     *
     * @return string batch id
     */
    public function generate(array $algorithms, int $days, float $timeLimit, ?int $seed = null): string
    {
        if (Allocation::count() === 0) {
            $this->autoAssign('rebalance');
        }

        $payload = $this->payload($days);
        $payload['algorithms'] = $algorithms;
        $payload['time_limit'] = $timeLimit;
        $payload['seed'] = $seed ?? random_int(1, 999999);

        $result = $this->call('/generate', $payload);

        if (! ($result['ok'] ?? false)) {
            throw new RuntimeException('Pre-flight failed: '.implode(' ', $result['preflight']['errors'] ?? []));
        }
        if (empty($result['schedules'])) {
            throw new RuntimeException('No conflict-free timetable possible with current teacher/subject counts.');
        }

        $batch = now()->format('Ymd-His').'-'.Str::lower(Str::random(4));

        DB::transaction(function () use ($result, $batch, $payload) {
            foreach ($result['schedules'] as $s) {
                $version = TimetableVersion::create([
                    'batch' => $batch,
                    'algorithm' => $s['algorithm'],
                    'label' => $s['label'],
                    'status' => $s['status'],
                    'rank' => $s['rank'],
                    'score' => $s['score'],
                    'metrics' => $s['metrics'],
                    'violations' => $s['violations'],
                    'seed' => $result['seed'],
                    'days' => $payload['days'],
                    'periods' => $payload['periods'],
                    'break_after' => $payload['break_after'],
                ]);
                $now = now();
                $rows = array_map(fn ($e) => [
                    'timetable_version_id' => $version->id,
                    'school_class_id' => $e['school_class_id'],
                    'subject_id' => $e['subject_id'],
                    'teacher_id' => $e['teacher_id'],
                    'day' => $e['day'],
                    'period' => $e['period'],
                    'is_double' => $e['is_double'] ?? false,
                    'created_at' => $now,
                    'updated_at' => $now,
                ], $s['entries']);
                foreach (array_chunk($rows, 400) as $chunk) {
                    TimetableEntry::insert($chunk);
                }
            }
            // auto-activate the best complete candidate when nothing is active yet
            if (! TimetableVersion::where('is_active', true)->exists()) {
                $best = TimetableVersion::where('batch', $batch)->where('status', 'complete')->orderBy('rank')->first();
                $best?->update(['is_active' => true]);
            }
        });

        return $batch;
    }
}
