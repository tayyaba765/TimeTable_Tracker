@extends('layouts.app')

@section('title', '5. Multi-Algorithm Timetable Generator')

@section('content')
<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    <div class="bg-white p-5 rounded-lg shadow-sm border border-slate-200">
        <h2 class="font-bold text-lg mb-2">Generate 8-Period Timetables</h2>
        <p class="text-xs text-slate-600 mb-4">
            Runs up to 5 distinct scheduling algorithms in parallel via FastAPI and ranks them by zero clashes, zero class holes, teacher gap minimization, and morning priority.
        </p>

        <form action="{{ route('timetable.generate') }}" method="POST" class="space-y-4 text-sm">
            @csrf
            <div>
                <label class="block font-medium mb-1">School Week</label>
                <select name="days" class="w-full border rounded px-3 py-2">
                    <option value="6" selected>6 Days (Mon–Sat × 8 periods = 48 slots/wk — fits 44p G5–G8)</option>
                    <option value="5">5 Days (Mon–Fri × 8 periods = 40 slots/wk)</option>
                </select>
            </div>

            <div>
                <label class="block font-medium mb-1">Time Budget per Algorithm (seconds)</label>
                <input type="number" name="time_limit" value="3" min="1" max="30" step="0.5" class="w-full border rounded px-3 py-2">
            </div>

            <div>
                <label class="block font-medium mb-2">Algorithms to Run (Compare 4–5 Schedules)</label>
                <div class="space-y-1.5">
                    @foreach(config('timetable.algorithms') as $key => $label)
                        <label class="flex items-center gap-2 border p-2 rounded cursor-pointer hover:bg-slate-50">
                            <input type="checkbox" name="algorithms[]" value="{{ $key }}" checked>
                            <span class="font-medium">{{ $label }}</span>
                        </label>
                    @endforeach
                </div>
            </div>

            <button type="submit" class="w-full bg-emerald-600 hover:bg-emerald-700 text-white py-2.5 rounded font-bold shadow">
                Generate & Compare Schedules
            </button>
        </form>
    </div>

    <div class="lg:col-span-2 bg-white p-5 rounded-lg shadow-sm border border-slate-200">
        <h2 class="font-bold text-lg mb-4">Generated Schedule Batches</h2>
        @if($batches->isEmpty())
            <p class="text-sm text-slate-500">No timetables generated yet. Click "Generate & Compare Schedules" on the left.</p>
        @else
            <div class="space-y-4">
                @foreach($batches as $batchId => $versions)
                    <div class="border rounded-lg p-4">
                        <div class="flex items-center justify-between mb-2">
                            <a href="{{ route('timetable.batch', $batchId) }}" class="font-bold text-indigo-700 hover:underline">
                                Batch {{ $batchId }} ({{ $versions->count() }} schedules)
                            </a>
                            <form action="{{ route('timetable.batch.destroy', $batchId) }}" method="POST">
                                @csrf @method('DELETE')
                                <button class="text-xs text-rose-600 hover:underline">Delete Batch</button>
                            </form>
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-5 gap-2 text-xs">
                            @foreach($versions as $v)
                                <a href="{{ route('timetable.show', $v) }}" class="p-2.5 rounded border {{ $v->is_active ? 'border-emerald-500 bg-emerald-50' : 'hover:bg-slate-50' }}">
                                    <div class="font-bold">#{{ $v->rank }} {{ $v->label }}</div>
                                    <div class="text-slate-600 mt-0.5">Score: {{ $v->score }}</div>
                                    <div class="mt-1">
                                        <span class="px-1.5 py-0.5 rounded text-[11px] font-semibold {{ $v->status === 'complete' ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800' }}">
                                            {{ strtoupper($v->status) }}
                                        </span>
                                        @if($v->is_active)
                                            <span class="px-1.5 py-0.5 rounded text-[11px] font-semibold bg-indigo-600 text-white">ACTIVE</span>
                                        @endif
                                    </div>
                                </a>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </div>
</div>
@endsection
