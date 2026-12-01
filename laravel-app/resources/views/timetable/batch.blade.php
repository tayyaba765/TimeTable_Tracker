@extends('layouts.app')

@section('title', 'Compare Generated Schedules - Batch '.$batch)

@section('content')
<div class="flex items-center justify-between mb-6">
    <div>
        <h1 class="text-xl font-bold">Algorithm Comparison — Batch {{ $batch }}</h1>
        <p class="text-sm text-slate-600">Lower score is better (0 unplaced lessons, fewer class holes, fewer teacher gaps, more morning priorities met).</p>
    </div>
    <a href="{{ route('timetable.generate.form') }}" class="px-4 py-2 rounded border bg-white text-sm font-semibold">← Back to Generator</a>
</div>

<div class="bg-white rounded-lg shadow-sm border border-slate-200 overflow-x-auto">
    <table class="w-full text-sm border-collapse">
        <thead>
            <tr class="bg-slate-100 text-left text-xs uppercase text-slate-600">
                <th class="p-3">Rank</th>
                <th class="p-3">Algorithm</th>
                <th class="p-3">Status</th>
                <th class="p-3">Soft Penalty Score</th>
                <th class="p-3">Unplaced</th>
                <th class="p-3">Class Holes</th>
                <th class="p-3">Teacher Idle Gaps</th>
                <th class="p-3">Morning Misses</th>
                <th class="p-3">Runtime</th>
                <th class="p-3 text-right">Actions</th>
            </tr>
        </thead>
        <tbody class="divide-y">
            @foreach($versions as $v)
                @php $m = $v->metrics ?? []; @endphp
                <tr class="{{ $v->is_active ? 'bg-emerald-50/60' : 'hover:bg-slate-50' }}">
                    <td class="p-3 font-extrabold text-indigo-700">#{{ $v->rank }}</td>
                    <td class="p-3 font-bold">
                        {{ $v->label }}
                        @if($v->is_active)
                            <span class="ml-1 px-2 py-0.5 rounded bg-emerald-600 text-white text-xs">ACTIVE</span>
                        @endif
                    </td>
                    <td class="p-3">
                        <span class="px-2 py-0.5 rounded text-xs font-semibold {{ $v->status === 'complete' ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800' }}">
                            {{ strtoupper($v->status) }}
                        </span>
                    </td>
                    <td class="p-3 font-semibold">{{ $v->score }}</td>
                    <td class="p-3">{{ $m['unplaced_lessons'] ?? 0 }}</td>
                    <td class="p-3">{{ $m['class_holes'] ?? 0 }}</td>
                    <td class="p-3">{{ $m['teacher_gaps'] ?? 0 }}</td>
                    <td class="p-3">{{ $m['morning_misses'] ?? 0 }}</td>
                    <td class="p-3">{{ $m['runtime_sec'] ?? 0 }}s</td>
                    <td class="p-3 text-right space-x-2">
                        <a href="{{ route('timetable.show', $v) }}" class="bg-indigo-600 hover:bg-indigo-700 text-white px-3 py-1.5 rounded text-xs font-semibold">Inspect Grid</a>
                        @if(!$v->is_active)
                            <form action="{{ route('timetable.activate', $v) }}" method="POST" class="inline">
                                @csrf
                                <button class="bg-emerald-600 hover:bg-emerald-700 text-white px-3 py-1.5 rounded text-xs font-semibold">Set Active</button>
                            </form>
                        @endif
                        <a href="{{ route('timetable.export', $v) }}" class="text-slate-600 hover:underline text-xs">CSV</a>
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
@endsection
