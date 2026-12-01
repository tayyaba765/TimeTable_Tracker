@extends('layouts.app')

@section('title', '1. Subjects & Weekly Quotas')

@section('content')
<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    <div class="bg-white p-5 rounded-lg shadow-sm border border-slate-200">
        <h2 class="font-bold text-lg mb-4">{{ $edit ? 'Edit Subject: '.$edit->name : 'Add Subject & Weekly Quota' }}</h2>
        <form action="{{ $edit ? route('subjects.update', $edit) : route('subjects.store') }}" method="POST" class="space-y-3 text-sm">
            @csrf
            @if($edit) @method('PUT') @endif
            <div>
                <label class="block font-medium mb-1">Subject Name</label>
                <input type="text" name="name" required value="{{ old('name', $edit->name ?? '') }}" placeholder="e.g., Mathematics" class="w-full border rounded px-3 py-2">
            </div>
            <div class="grid grid-cols-3 gap-2">
                <div>
                    <label class="block font-medium mb-1">Periods/Wk</label>
                    <input type="number" name="periods_per_week" required min="1" max="20" value="{{ old('periods_per_week', $edit->periods_per_week ?? 4) }}" class="w-full border rounded px-2 py-2">
                </div>
                <div>
                    <label class="block font-medium mb-1">Grade From</label>
                    <input type="number" name="grade_from" required min="1" max="12" value="{{ old('grade_from', $edit->grade_from ?? 1) }}" class="w-full border rounded px-2 py-2">
                </div>
                <div>
                    <label class="block font-medium mb-1">Grade To</label>
                    <input type="number" name="grade_to" required min="1" max="12" value="{{ old('grade_to', $edit->grade_to ?? 8) }}" class="w-full border rounded px-2 py-2">
                </div>
            </div>
            <div class="grid grid-cols-3 gap-2">
                <div>
                    <label class="block font-medium mb-1">Lab Room</label>
                    <input type="text" name="room" value="{{ old('room', $edit->room ?? '') }}" placeholder="science_lab" class="w-full border rounded px-2 py-2">
                </div>
                <div>
                    <label class="block font-medium mb-1">Max/Day</label>
                    <input type="number" name="max_per_day" required min="1" max="4" value="{{ old('max_per_day', $edit->max_per_day ?? 1) }}" class="w-full border rounded px-2 py-2">
                </div>
                <div>
                    <label class="block font-medium mb-1">Badge Color</label>
                    <input type="color" name="color" value="{{ old('color', $edit->color ?? '#dbeafe') }}" class="w-full h-9 border rounded">
                </div>
            </div>
            <div class="flex flex-col gap-1.5 pt-1">
                <label class="inline-flex items-center gap-2">
                    <input type="checkbox" name="double_period" value="1" @checked(old('double_period', $edit->double_period ?? false))>
                    <span>Double Period (2 consecutive slots, e.g. Computer Lab)</span>
                </label>
                <label class="inline-flex items-center gap-2">
                    <input type="checkbox" name="is_morning_priority" value="1" @checked(old('is_morning_priority', $edit->is_morning_priority ?? false))>
                    <span>Morning Priority (schedule before break)</span>
                </label>
            </div>
            <div class="flex gap-2 pt-2">
                <button type="submit" class="bg-indigo-600 hover:bg-indigo-700 text-white px-4 py-2 rounded font-semibold">
                    {{ $edit ? 'Update Subject' : 'Save Subject' }}
                </button>
                @if($edit)
                    <a href="{{ route('subjects.index') }}" class="px-4 py-2 rounded border text-slate-600">Cancel</a>
                @endif
            </div>
        </form>

        @if($totals->isNotEmpty())
            <div class="mt-6 pt-4 border-t">
                <h3 class="font-semibold text-xs uppercase tracking-wider text-slate-500 mb-2">Weekly Quota Totals by Grade</h3>
                <div class="grid grid-cols-4 gap-2 text-center text-xs">
                    @foreach($totals as $grade => $sum)
                        <div class="p-2 rounded bg-slate-100">
                            <div class="font-bold text-slate-700">Grade {{ $grade }}</div>
                            <div class="text-indigo-700 font-semibold">{{ $sum }} p/wk</div>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif
    </div>

    <div class="lg:col-span-2 bg-white p-5 rounded-lg shadow-sm border border-slate-200">
        <h2 class="font-bold text-lg mb-4">Registered Subjects ({{ $subjects->count() }})</h2>
        <div class="overflow-x-auto">
            <table class="w-full text-sm border-collapse">
                <thead>
                    <tr class="bg-slate-100 text-left text-xs uppercase text-slate-600">
                        <th class="p-2.5">Subject</th>
                        <th class="p-2.5">Quota</th>
                        <th class="p-2.5">Grades</th>
                        <th class="p-2.5">Flags</th>
                        <th class="p-2.5">Teachers</th>
                        <th class="p-2.5 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y">
                    @foreach($subjects as $s)
                        <tr>
                            <td class="p-2.5 font-semibold flex items-center gap-2">
                                <span class="w-3.5 h-3.5 rounded inline-block border" style="background: {{ $s->color }}"></span>
                                {{ $s->name }}
                            </td>
                            <td class="p-2.5">{{ $s->periods_per_week }} / wk</td>
                            <td class="p-2.5">G{{ $s->grade_from }}–G{{ $s->grade_to }}</td>
                            <td class="p-2.5 space-x-1 text-xs">
                                @if($s->room) <span class="px-2 py-0.5 rounded bg-purple-100 text-purple-800">{{ $s->room }}</span> @endif
                                @if($s->double_period) <span class="px-2 py-0.5 rounded bg-amber-100 text-amber-800">Double</span> @endif
                                @if($s->is_morning_priority) <span class="px-2 py-0.5 rounded bg-sky-100 text-sky-800">Morning</span> @endif
                            </td>
                            <td class="p-2.5 font-medium {{ $s->teachers_count === 0 ? 'text-rose-600 font-bold' : '' }}">
                                {{ $s->teachers_count }} qualified
                            </td>
                            <td class="p-2.5 text-right space-x-2">
                                <a href="{{ route('subjects.index', ['edit' => $s->id]) }}" class="text-indigo-600 hover:underline">Edit</a>
                                <form action="{{ route('subjects.destroy', $s) }}" method="POST" class="inline" onsubmit="return confirm('Delete subject?')">
                                    @csrf @method('DELETE')
                                    <button class="text-rose-600 hover:underline">Delete</button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
