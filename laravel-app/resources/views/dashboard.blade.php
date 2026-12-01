@extends('layouts.app')

@section('title', 'Dashboard - School Timetable Planner & Tracker')

@section('content')
{{-- Header & Live Solver Status --}}
<div class="flex flex-wrap items-center justify-between gap-4 mb-6">
    <div>
        <h1 class="text-2xl font-bold text-slate-900">School Timetable Planner & Live Tracker</h1>
        <p class="text-sm text-slate-600">
            {{ $teachers->count() }} Teachers · {{ $subjects->count() }} Subjects · {{ $classes->count() }} Sections (Grades 1–8 Red & Blue) · {{ $loadStats['total_periods'] }} Weekly Periods
        </p>
    </div>
    <div class="flex flex-wrap items-center gap-3">
        <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full text-xs font-semibold {{ $solverOnline ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-800' }}">
            <span class="w-2 h-2 rounded-full {{ $solverOnline ? 'bg-emerald-600' : 'bg-rose-600' }}"></span>
            FastAPI Solver: {{ $solverOnline ? 'Online (127.0.0.1:8001)' : 'Offline (start uvicorn on port 8001)' }}
        </span>
        @if($active)
            <a href="{{ route('timetable.show', $active) }}" class="bg-indigo-600 hover:bg-indigo-700 text-white px-4 py-2 rounded text-sm font-semibold shadow-sm">
                Active Schedule: {{ $active->label }} ({{ $active->entries_count }} slots)
            </a>
        @endif
    </div>
</div>

{{-- 6-Step Pipeline Cards --}}
<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4 mb-6">
    @foreach($steps as $i => [$label, $count, $url])
        <a href="{{ $url }}" class="bg-white p-4 rounded-lg shadow-sm border border-slate-200 hover:border-indigo-400 transition flex items-center justify-between">
            <div>
                <div class="text-xs font-semibold uppercase tracking-wider text-indigo-600">Step {{ $i + 1 }}</div>
                <div class="font-bold text-slate-800 mt-0.5">{{ $label }}</div>
            </div>
            <div class="text-2xl font-extrabold {{ $count > 0 ? 'text-emerald-600' : 'text-slate-400' }}">
                {{ $count }}
            </div>
        </a>
    @endforeach
</div>

{{-- Pre-Flight Check + Quick Actions --}}
<div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
    <div class="bg-white p-5 rounded-lg shadow-sm border border-slate-200">
        <h2 class="font-bold text-lg mb-3">Pre-Flight Capacity & Coverage Check</h2>
        @if(empty($preflight['errors']) && empty($preflight['warnings']))
            <div class="p-3 bg-emerald-50 border border-emerald-200 text-emerald-800 rounded text-sm">
                All {{ $subjects->count() }} subjects have qualified teachers, all {{ $classes->count() }} sections fit within the weekly grid, and all teacher daily/weekly caps are respected.
            </div>
        @else
            @if(!empty($preflight['errors']))
                <div class="p-3 bg-rose-50 border border-rose-200 text-rose-800 rounded text-sm mb-3">
                    <div class="font-bold mb-1">Blocking Errors:</div>
                    <ul class="list-disc pl-5 space-y-1">
                        @foreach($preflight['errors'] as $e)
                            <li>{{ $e }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif
            @if(!empty($preflight['warnings']))
                <div class="p-3 bg-amber-50 border border-amber-200 text-amber-800 rounded text-sm">
                    <div class="font-bold mb-1">Warnings:</div>
                    <ul class="list-disc pl-5 space-y-1">
                        @foreach($preflight['warnings'] as $w)
                            <li>{{ $w }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif
        @endif
    </div>

    <div class="bg-white p-5 rounded-lg shadow-sm border border-slate-200 flex flex-col justify-between">
        <div>
            <h2 class="font-bold text-lg mb-1">One-Click Auto-Assign & Schedule Maker</h2>
            <p class="text-sm text-slate-600 mb-4">
                Workload across {{ $teachers->count() }} teachers: <b>Min {{ $loadStats['min'] }}p</b> · <b>Avg {{ $loadStats['avg'] }}p</b> · <b>Max {{ $loadStats['max'] }}p</b> per week.
            </p>
        </div>
        <div class="flex flex-wrap gap-2.5">
            <form action="{{ route('allocations.auto') }}" method="POST">
                @csrf
                <input type="hidden" name="mode" value="rebalance">
                <button type="submit" class="bg-indigo-600 hover:bg-indigo-700 text-white px-4 py-2 rounded text-sm font-semibold">
                    Auto-Assign & Balance 32 Teachers
                </button>
            </form>
            <form action="{{ route('timetable.generate') }}" method="POST">
                @csrf
                <input type="hidden" name="days" value="6">
                <input type="hidden" name="time_limit" value="3">
                @foreach(array_keys(config('timetable.algorithms')) as $alg)
                    <input type="hidden" name="algorithms[]" value="{{ $alg }}">
                @endforeach
                <button type="submit" class="bg-emerald-600 hover:bg-emerald-700 text-white px-4 py-2 rounded text-sm font-semibold">
                    Generate 5 Schedules Now
                </button>
            </form>
            <a href="{{ route('tracker') }}" class="bg-slate-800 hover:bg-slate-900 text-white px-4 py-2 rounded text-sm font-semibold">
                Live Classroom Tracker
            </a>
        </div>
    </div>
</div>

{{-- Subjects & Classes Overview --}}
<div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
    <div class="bg-white p-5 rounded-lg shadow-sm border border-slate-200">
        <div class="flex items-center justify-between mb-3">
            <h2 class="font-bold text-lg">Subjects & Weekly Quotas ({{ $subjects->count() }})</h2>
            <a href="{{ route('subjects.index') }}" class="text-xs font-semibold text-indigo-600 hover:underline">Manage Subjects →</a>
        </div>
        <div class="grid grid-cols-2 sm:grid-cols-3 gap-2 text-xs">
            @foreach($subjects as $s)
                <div class="p-2.5 rounded border flex items-center justify-between" style="background: {{ $s->color }}">
                    <div>
                        <div class="font-bold text-slate-900">{{ $s->name }}</div>
                        <div class="text-slate-600">G{{ $s->grade_from }}–G{{ $s->grade_to }} · {{ $s->teachers_count }} teachers</div>
                    </div>
                    <span class="font-extrabold text-slate-800 bg-white/80 px-2 py-0.5 rounded">{{ $s->periods_per_week }}/wk</span>
                </div>
            @endforeach
        </div>
    </div>

    <div class="bg-white p-5 rounded-lg shadow-sm border border-slate-200">
        <div class="flex items-center justify-between mb-3">
            <h2 class="font-bold text-lg">Classes & Sections ({{ $classes->count() }})</h2>
            <a href="{{ route('classes.index') }}" class="text-xs font-semibold text-indigo-600 hover:underline">Manage Classes →</a>
        </div>
        <div class="grid grid-cols-2 sm:grid-cols-4 gap-2 text-xs">
            @foreach($classes as $c)
                @php $classPeriods = $c->allocations->sum('periods'); @endphp
                <a href="{{ route('allocations.index', ['class' => $c->id]) }}" class="p-2.5 rounded border bg-slate-50 hover:border-indigo-400 transition">
                    <div class="font-bold text-slate-900">{{ $c->name }}</div>
                    <div class="text-slate-600 mt-0.5">{{ $c->allocations->count() }} slots · <b>{{ $classPeriods }}p/wk</b></div>
                </a>
            @endforeach
        </div>
    </div>
</div>

{{-- Recent Generated Timetable Versions --}}
@if($versions->isNotEmpty())
    <div class="bg-white p-5 rounded-lg shadow-sm border border-slate-200 mb-6">
        <div class="flex items-center justify-between mb-3">
            <h2 class="font-bold text-lg">Recent Generated Timetables</h2>
            <a href="{{ route('timetable.generate.form') }}" class="text-xs font-semibold text-indigo-600 hover:underline">All Batches →</a>
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-5 gap-3 text-xs">
            @foreach($versions as $v)
                <a href="{{ route('timetable.show', $v) }}" class="p-3 rounded-lg border {{ $v->is_active ? 'border-emerald-500 bg-emerald-50/60' : 'hover:bg-slate-50' }}">
                    <div class="flex items-center justify-between">
                        <span class="font-extrabold text-indigo-700">#{{ $v->rank }} {{ $v->label }}</span>
                        @if($v->is_active)
                            <span class="px-1.5 py-0.5 rounded bg-emerald-600 text-white text-[10px] font-bold">ACTIVE</span>
                        @endif
                    </div>
                    <div class="mt-1 text-slate-600">Score: <b>{{ $v->score }}</b> · {{ $v->entries_count }} slots</div>
                    <div class="mt-1 text-[11px] text-slate-500">
                        Holes: {{ $v->metrics['class_holes'] ?? 0 }} · Gaps: {{ $v->metrics['teacher_gaps'] ?? 0 }}
                    </div>
                </a>
            @endforeach
        </div>
    </div>
@endif

{{-- Full 32-Teacher Roster Table (Matching teachers-subjects.xlsx) --}}
<div class="bg-white p-5 rounded-lg shadow-sm border border-slate-200">
    <div class="flex flex-wrap items-center justify-between gap-2 mb-4">
        <div>
            <h2 class="font-bold text-lg">Teacher Workload & Section Assignments ({{ $teachers->count() }} Teachers)</h2>
            <p class="text-xs text-slate-500">Directly reflects the `Teacher`, `Subject`, `SchoolClass`, and `Allocation` models seeded from `teachers-subjects.xlsx`.</p>
        </div>
        <a href="{{ route('teachers.index') }}" class="text-xs font-semibold text-indigo-600 hover:underline">Add / Edit Teachers →</a>
    </div>

    <div class="overflow-x-auto">
        <table class="w-full text-xs border-collapse border">
            <thead>
                <tr class="bg-slate-100 text-left uppercase text-slate-600">
                    <th class="border p-2.5">#</th>
                    <th class="border p-2.5">Teacher Name</th>
                    <th class="border p-2.5">Assigned Classes & Sections</th>
                    <th class="border p-2.5">Subjects Taught (Qualified Pool)</th>
                    <th class="border p-2.5 text-center">Total Classes</th>
                    <th class="border p-2.5 text-center">Total Weekly Periods</th>
                </tr>
            </thead>
            <tbody>
                @foreach($teachers as $i => $t)
                    @php
                        $byClass = $t->allocations->groupBy(fn ($a) => $a->schoolClass?->name ?? 'Unknown');
                        $distinctClasses = $byClass->count();
                        $slotCount = $t->allocations->count();
                        $totalPeriods = $t->allocations->sum('periods');
                    @endphp
                    <tr class="hover:bg-slate-50">
                        <td class="border p-2.5 text-slate-500">{{ $i + 1 }}</td>
                        <td class="border p-2.5 font-bold text-slate-900">{{ $t->name }}</td>
                        <td class="border p-2.5">
                            @if($byClass->isEmpty())
                                <span class="text-slate-400 italic">Standby / Co-Teaching & Remedial Support</span>
                            @else
                                <div class="flex flex-wrap gap-1">
                                    @foreach($byClass as $className => $rows)
                                        <span class="px-2 py-0.5 rounded bg-slate-100 border text-slate-800">
                                            <b>{{ $className }}</b>:
                                            {{ $rows->map(fn ($r) => $r->subject->name.' ('.$r->periods.')')->join(' + ') }}
                                        </span>
                                    @endforeach
                                </div>
                            @endif
                        </td>
                        <td class="border p-2.5">
                            <div class="flex flex-wrap gap-1">
                                @foreach($t->subjects as $s)
                                    <span class="px-2 py-0.5 rounded font-medium" style="background: {{ $s->color }}">
                                        {{ $s->name }} ({{ $s->periods_per_week }})
                                    </span>
                                @endforeach
                            </div>
                        </td>
                        <td class="border p-2.5 text-center font-medium">
                            {{ $distinctClasses }} <span class="text-slate-400">({{ $slotCount }} slots)</span>
                        </td>
                        <td class="border p-2.5 text-center font-extrabold {{ $totalPeriods > $t->max_periods_per_week ? 'text-rose-600' : 'text-indigo-700' }}">
                            {{ $totalPeriods }} / {{ $t->max_periods_per_week }}
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endsection
