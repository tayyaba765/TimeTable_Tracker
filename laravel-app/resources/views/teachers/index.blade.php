@extends('layouts.app')

@section('title', '2. Teachers & Their Subjects')

@section('content')
<div class="max-w-6xl mx-auto space-y-6">
    <div class="bg-white p-6 rounded-lg shadow-sm border border-slate-200">
        <h2 class="text-xl font-bold mb-4">{{ $edit ? 'Edit Teacher: '.$edit->name : 'Add Teacher & Subjects (Quick-Entry Form)' }}</h2>

        <form action="{{ $edit ? route('teachers.update', $edit) : route('teachers.store') }}" method="POST">
            @csrf
            @if($edit) @method('PUT') @endif

            <div class="grid grid-cols-1 md:grid-cols-4 gap-4 mb-4">
                <div class="md:col-span-2">
                    <label class="block font-medium mb-1 text-sm">Teacher Name</label>
                    <input type="text" name="name" required value="{{ old('name', $edit->name ?? '') }}" placeholder="e.g., Ayesha Tariq" class="w-full border rounded px-3 py-2">
                </div>
                <div>
                    <label class="block font-medium mb-1 text-sm">Max Periods / Day</label>
                    <input type="number" name="max_periods_per_day" min="1" max="8" value="{{ old('max_periods_per_day', $edit->max_periods_per_day ?? 6) }}" class="w-full border rounded px-3 py-2">
                </div>
                <div>
                    <label class="block font-medium mb-1 text-sm">Max Periods / Week</label>
                    <input type="number" name="max_periods_per_week" min="1" max="48" value="{{ old('max_periods_per_week', $edit->max_periods_per_week ?? 30) }}" class="w-full border rounded px-3 py-2">
                </div>
            </div>

            <div class="mb-4">
                <label class="block font-medium mb-2 text-sm">Select Subjects Taught</label>
                @php
                    $checkedIds = old('subject_ids', $edit ? $edit->subjects->pluck('id')->all() : []);
                @endphp
                <div class="grid grid-cols-2 md:grid-cols-4 gap-2 text-sm">
                    @foreach($subjects as $subject)
                        <label class="flex items-center space-x-2 border p-2 rounded cursor-pointer hover:bg-slate-50">
                            <input type="checkbox" name="subject_ids[]" value="{{ $subject->id }}" @checked(in_array($subject->id, $checkedIds))>
                            <span>{{ $subject->name }} <span class="text-xs text-slate-500">({{ $subject->periods_per_week }}/wk)</span></span>
                        </label>
                    @endforeach
                </div>
            </div>

            <div class="flex items-center gap-2">
                <button type="submit" class="bg-blue-600 hover:bg-blue-700 text-white px-5 py-2 rounded font-semibold text-sm">
                    {{ $edit ? 'Update Teacher' : 'Save Teacher' }}
                </button>
                @if($edit)
                    <a href="{{ route('teachers.index') }}" class="px-4 py-2 border rounded text-sm">Cancel</a>
                @endif
            </div>
        </form>
    </div>

    <div class="bg-white p-6 rounded-lg shadow-sm border border-slate-200">
        <div class="flex flex-wrap items-center justify-between gap-4 mb-4">
            <h2 class="text-lg font-bold">Registered Teachers ({{ $teachers->count() }})</h2>
            <div class="flex gap-2">
                <form action="{{ route('allocations.auto') }}" method="POST">
                    @csrf
                    <input type="hidden" name="mode" value="rebalance">
                    <button type="submit" class="bg-indigo-600 hover:bg-indigo-700 text-white px-4 py-2 rounded text-sm font-semibold">
                        Auto-Assign Teachers to Sections
                    </button>
                </form>
                <a href="{{ route('timetable.generate.form') }}" class="bg-emerald-600 hover:bg-emerald-700 text-white px-4 py-2 rounded text-sm font-semibold">
                    Auto-Generate 8-Period Timetable →
                </a>
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full border-collapse border text-sm">
                <thead>
                    <tr class="bg-slate-100 text-left text-xs uppercase text-slate-600">
                        <th class="border p-2.5">#</th>
                        <th class="border p-2.5">Teacher</th>
                        <th class="border p-2.5">Qualified Subjects</th>
                        <th class="border p-2.5">Assigned Sections</th>
                        <th class="border p-2.5">Weekly Load</th>
                        <th class="border p-2.5 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($teachers as $i => $teacher)
                        @php
                            $periods = $teacher->allocations->sum('periods');
                            $sections = $teacher->allocations->pluck('school_class_id')->unique()->count();
                        @endphp
                        <tr class="hover:bg-slate-50">
                            <td class="border p-2.5 text-slate-500">{{ $i + 1 }}</td>
                            <td class="border p-2.5 font-semibold">{{ $teacher->name }}</td>
                            <td class="border p-2.5">
                                <div class="flex flex-wrap gap-1">
                                    @foreach($teacher->subjects as $sub)
                                        <span class="px-2 py-0.5 rounded text-xs font-medium" style="background: {{ $sub->color }}">{{ $sub->name }}</span>
                                    @endforeach
                                </div>
                            </td>
                            <td class="border p-2.5">{{ $sections }} section(s)</td>
                            <td class="border p-2.5 font-semibold {{ $periods > $teacher->max_periods_per_week ? 'text-rose-600' : 'text-slate-800' }}">
                                {{ $periods }} / {{ $teacher->max_periods_per_week }} p/wk
                            </td>
                            <td class="border p-2.5 text-right space-x-2">
                                <a href="{{ route('teachers.index', ['edit' => $teacher->id]) }}" class="text-indigo-600 hover:underline">Edit</a>
                                <form action="{{ route('teachers.destroy', $teacher) }}" method="POST" class="inline" onsubmit="return confirm('Delete teacher?')">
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
