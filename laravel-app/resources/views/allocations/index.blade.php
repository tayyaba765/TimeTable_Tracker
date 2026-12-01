@extends('layouts.app')

@section('title', '4. Teacher → Class Auto-Assignment & Division')

@section('content')
<div class="flex flex-wrap items-center justify-between gap-4 mb-6">
    <div>
        <h1 class="text-xl font-bold">Step 4: Teacher → Section Auto-Assignment & Subject Division</h1>
        <p class="text-sm text-slate-600">
            Load stats across 32 teachers: <b>Min {{ $stats['min'] }}</b> · <b>Mean {{ $stats['mean'] }}</b> · <b>Max {{ $stats['max'] }}</b> periods/wk (Std Dev {{ $stats['std'] }}).
            Click any class header to manually override or divide a subject between 2 teachers.
        </p>
    </div>
    <div class="flex flex-wrap gap-2">
        <form action="{{ route('allocations.auto') }}" method="POST">
            @csrf
            <input type="hidden" name="mode" value="fill">
            <button class="bg-sky-600 hover:bg-sky-700 text-white px-3.5 py-2 rounded text-sm font-semibold">
                Fill Missing Only
            </button>
        </form>
        <form action="{{ route('allocations.auto') }}" method="POST">
            @csrf
            <input type="hidden" name="mode" value="rebalance">
            <button class="bg-indigo-600 hover:bg-indigo-700 text-white px-3.5 py-2 rounded text-sm font-semibold">
                Re-Balance All (Keep Locked)
            </button>
        </form>
        <a href="{{ route('timetable.generate.form') }}" class="bg-emerald-600 hover:bg-emerald-700 text-white px-4 py-2 rounded text-sm font-semibold">
            Next: Run 5 Solvers →
        </a>
    </div>
</div>

@if($editClass)
    <div class="bg-indigo-50 border border-indigo-200 rounded-lg p-5 mb-6">
        <div class="flex items-center justify-between mb-3">
            <h2 class="font-bold text-indigo-950">Edit / Divide Subject Allocations for {{ $editClass->name }}</h2>
            <a href="{{ route('allocations.index') }}" class="text-xs text-indigo-700 hover:underline">Close Editor</a>
        </div>
        <form action="{{ route('allocations.class', $editClass) }}" method="POST" class="space-y-3 text-sm">
            @csrf @method('PUT')
            <div class="grid grid-cols-1 md:grid-cols-2 gap-2">
                @foreach($editRows as $row)
                    <div class="bg-white p-2.5 rounded border flex items-center justify-between gap-2">
                        <span class="font-semibold w-36 truncate">{{ $row->subject->name }}</span>
                        <select name="rows[{{ $row->id }}][teacher_id]" class="border rounded px-2 py-1 flex-1">
                            @foreach($teachers as $t)
                                <option value="{{ $t->id }}" @selected($t->id === $row->teacher_id)>{{ $t->name }}</option>
                            @endforeach
                        </select>
                        <input type="number" name="rows[{{ $row->id }}][periods]" value="{{ $row->periods }}" min="0" max="20" class="w-16 border rounded px-2 py-1 text-center">
                        <label class="text-xs flex items-center gap-1" title="Lock so auto-assign never overwrites">
                            <input type="checkbox" name="rows[{{ $row->id }}][locked]" value="1" @checked($row->locked)> Lock
                        </label>
                    </div>
                @endforeach
            </div>
            <div class="pt-2 border-t flex flex-wrap items-center gap-2">
                <span class="text-xs font-semibold uppercase text-indigo-900">Add / Divide Subject Slot:</span>
                <select name="new[subject_id]" class="border rounded px-2 py-1 bg-white">
                    <option value="">-- Subject --</option>
                    @foreach($subjects as $s)
                        <option value="{{ $s->id }}">{{ $s->name }}</option>
                    @endforeach
                </select>
                <select name="new[teacher_id]" class="border rounded px-2 py-1 bg-white">
                    <option value="">-- Second Teacher --</option>
                    @foreach($teachers as $t)
                        <option value="{{ $t->id }}">{{ $t->name }}</option>
                    @endforeach
                </select>
                <input type="number" name="new[periods]" placeholder="Periods" min="1" max="10" class="w-24 border rounded px-2 py-1 bg-white">
                <button type="submit" class="bg-indigo-600 hover:bg-indigo-700 text-white px-4 py-1.5 rounded font-semibold">Save {{ $editClass->name }}</button>
            </div>
        </form>
    </div>
@endif

<div class="bg-white rounded-lg shadow-sm border border-slate-200 overflow-x-auto mb-6">
    <table class="w-full text-xs border-collapse">
        <thead>
            <tr class="bg-slate-100 text-slate-700">
                <th class="border p-2 text-left sticky left-0 bg-slate-100">Subject (Quota)</th>
                @foreach($classes as $c)
                    <th class="border p-2 text-center min-w-[95px]">
                        <a href="{{ route('allocations.index', ['class' => $c->id]) }}" class="hover:underline text-indigo-700 font-bold">
                            {{ $c->name }}
                        </a>
                    </th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach($subjects as $s)
                <tr>
                    <td class="border p-2 font-semibold sticky left-0 bg-white">
                        {{ $s->name }} <span class="text-slate-400">({{ $s->periods_per_week }})</span>
                    </td>
                    @foreach($classes as $c)
                        @php $cells = $matrix->get($c->id.'-'.$s->id, collect()); @endphp
                        <td class="border p-1.5 text-center {{ !$s->appliesToGrade($c->grade) ? 'bg-slate-100 text-slate-300' : '' }}">
                            @if(!$s->appliesToGrade($c->grade))
                                —
                            @elseif($cells->isEmpty())
                                <span class="text-rose-500 font-bold">Unassigned</span>
                            @else
                                @foreach($cells as $cell)
                                    <div class="px-1 py-0.5 rounded mb-0.5 {{ $cells->count() > 1 ? 'bg-amber-100 text-amber-900 font-semibold' : 'bg-slate-50' }}">
                                        {{ $cell->teacher->name }} ({{ $cell->periods }})
                                        @if($cell->locked) 🔒 @endif
                                    </div>
                                @endforeach
                            @endif
                        </td>
                    @endforeach
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
@endsection
