@extends('layouts.app')

@section('title', $title.' - '.$version->label)

@section('content')
<div class="flex flex-wrap items-center justify-between gap-4 mb-5">
    <div>
        <div class="text-xs font-semibold uppercase text-indigo-600">
            {{ $version->label }} · Score {{ $version->score }} · Batch {{ $version->batch }}
            @if($version->is_active) <span class="ml-1 px-2 py-0.5 rounded bg-emerald-600 text-white">ACTIVE</span> @endif
        </div>
        <h1 class="text-2xl font-bold">{{ $title }}</h1>
    </div>

    <div class="flex flex-wrap items-center gap-2 text-sm">
        <a href="{{ route('timetable.batch', $version->batch) }}" class="px-3 py-1.5 border rounded bg-white">Compare 5 Algos</a>
        <a href="{{ route('timetable.export', $version) }}" class="px-3 py-1.5 border rounded bg-white">Export CSV</a>
        @if(!$version->is_active)
            <form action="{{ route('timetable.activate', $version) }}" method="POST">
                @csrf
                <button class="bg-emerald-600 text-white px-3.5 py-1.5 rounded font-semibold">Activate This Schedule</button>
            </form>
        @endif
    </div>
</div>

<div class="bg-white p-4 rounded-lg shadow-sm border border-slate-200 mb-5 flex flex-wrap items-center gap-4 text-sm">
    <form method="GET" action="{{ route('timetable.show', $version) }}" class="flex items-center gap-2">
        <input type="hidden" name="view" value="class">
        <label class="font-semibold">Class Timetable:</label>
        <select name="id" onchange="this.form.submit()" class="border rounded px-2.5 py-1.5">
            @foreach($classes as $c)
                <option value="{{ $c->id }}" @selected($view === 'class' && $selected === $c->id)>{{ $c->name }}</option>
            @endforeach
        </select>
    </form>

    <form method="GET" action="{{ route('timetable.show', $version) }}" class="flex items-center gap-2">
        <input type="hidden" name="view" value="teacher">
        <label class="font-semibold">Teacher Timetable:</label>
        <select name="id" onchange="this.form.submit()" class="border rounded px-2.5 py-1.5">
            @foreach($teachers as $t)
                <option value="{{ $t->id }}" @selected($view === 'teacher' && $selected === $t->id)>
                    {{ $t->name }} ({{ $teacherLoad[$t->id]['week'] ?? 0 }}p)
                </option>
            @endforeach
        </select>
    </form>

    <form method="GET" action="{{ route('timetable.show', $version) }}" class="flex items-center gap-2">
        <input type="hidden" name="view" value="day">
        <label class="font-semibold">Master Day Grid:</label>
        <select name="day" onchange="this.form.submit()" class="border rounded px-2.5 py-1.5">
            @foreach($days as $dIdx => $dName)
                <option value="{{ $dIdx }}" @selected($view === 'day' && $selected === $dIdx)>{{ $dName }}</option>
            @endforeach
        </select>
    </form>
</div>

@php $times = $bell->times(); @endphp

<div class="bg-white rounded-lg shadow-sm border border-slate-200 overflow-x-auto">
    <table class="w-full text-xs border-collapse">
        <thead>
            <tr class="bg-slate-100 text-slate-700">
                <th class="border p-2.5 text-left w-32">{{ $view === 'day' ? 'Class Section' : 'Day' }}</th>
                @for($p = 0; $p < $version->periods; $p++)
                    @if($version->break_after && $p === $version->break_after)
                        <th class="border p-2 bg-amber-50 text-amber-800 text-center w-12">BREAK</th>
                    @endif
                    <th class="border p-2.5 text-center">
                        <div class="font-bold">Period {{ $p + 1 }}</div>
                        <div class="text-[10px] text-slate-500 font-normal">{{ $times[$p]['start'] }}–{{ $times[$p]['end'] }}</div>
                    </th>
                @endfor
            </tr>
        </thead>
        <tbody>
            @php
                $rows = $view === 'day'
                    ? $classes->mapWithKeys(fn ($c) => [$c->id => $c->name])
                    : collect($days);
            @endphp
            @foreach($rows as $rowKey => $rowLabel)
                <tr>
                    <td class="border p-2.5 font-bold bg-slate-50">{{ $rowLabel }}</td>
                    @for($p = 0; $p < $version->periods; $p++)
                        @if($version->break_after && $p === $version->break_after)
                            <td class="border bg-amber-50/60 text-center text-[10px] text-amber-700 font-semibold">Recess</td>
                        @endif
                        @php $e = $grid[$rowKey][$p] ?? null; @endphp
                        <td class="border p-2 align-top min-w-[125px]">
                            @if($e)
                                @php $sub = $subjects[$e->subject_id]; @endphp
                                <div class="p-2 rounded border border-black/5" style="background: {{ $sub->color }}">
                                    <div class="font-bold text-slate-900">
                                        {{ $sub->name }}
                                        @if($e->is_double) <span class="text-[10px] px-1 rounded bg-black/10">2P</span> @endif
                                    </div>
                                    <div class="text-[11px] text-slate-700 mt-0.5">
                                        @if($view === 'teacher')
                                            {{ $e->schoolClass->name }}
                                        @else
                                            {{ $e->teacher->name }}
                                        @endif
                                    </div>
                                </div>
                            @else
                                <span class="text-slate-300">—</span>
                            @endif
                        </td>
                    @endfor
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
@endsection
