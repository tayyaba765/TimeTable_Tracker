@extends('layouts.app')

@section('title', '3. Classes & Sections')

@section('content')
<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    <div class="space-y-6">
        <div class="bg-white p-5 rounded-lg shadow-sm border border-slate-200">
            <h2 class="font-bold text-lg mb-3">Add Single Section</h2>
            <form action="{{ route('classes.store') }}" method="POST" class="space-y-3 text-sm">
                @csrf
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block font-medium mb-1">Grade (1–12)</label>
                        <input type="number" name="grade" required min="1" max="12" value="1" class="w-full border rounded px-3 py-2">
                    </div>
                    <div>
                        <label class="block font-medium mb-1">Section Name</label>
                        <input type="text" name="section" required placeholder="Red, Blue, A, B" class="w-full border rounded px-3 py-2">
                    </div>
                </div>
                <button type="submit" class="bg-indigo-600 hover:bg-indigo-700 text-white px-4 py-2 rounded font-semibold">Add Section</button>
            </form>
        </div>

        <div class="bg-white p-5 rounded-lg shadow-sm border border-slate-200">
            <h2 class="font-bold text-lg mb-3">Bulk Generate Sections</h2>
            <form action="{{ route('classes.bulk') }}" method="POST" class="space-y-3 text-sm">
                @csrf
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block font-medium mb-1">From Grade</label>
                        <input type="number" name="grade_from" required min="1" max="12" value="1" class="w-full border rounded px-3 py-2">
                    </div>
                    <div>
                        <label class="block font-medium mb-1">To Grade</label>
                        <input type="number" name="grade_to" required min="1" max="12" value="8" class="w-full border rounded px-3 py-2">
                    </div>
                </div>
                <div>
                    <label class="block font-medium mb-1">Sections (comma-separated)</label>
                    <input type="text" name="sections" required value="Red, Blue" class="w-full border rounded px-3 py-2">
                </div>
                <button type="submit" class="bg-slate-800 hover:bg-slate-900 text-white px-4 py-2 rounded font-semibold">Ensure All Sections</button>
            </form>
        </div>
    </div>

    <div class="lg:col-span-2 bg-white p-5 rounded-lg shadow-sm border border-slate-200">
        <h2 class="font-bold text-lg mb-4">School Classes & Sections ({{ $classes->count() }})</h2>
        <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
            @foreach($classes as $c)
                <div class="border rounded-lg p-3 flex items-center justify-between bg-slate-50">
                    <div>
                        <div class="font-bold text-slate-800">{{ $c->name }}</div>
                        <div class="text-xs text-slate-500">{{ $c->allocations_count }} subject slots</div>
                    </div>
                    <form action="{{ route('classes.destroy', $c) }}" method="POST" onsubmit="return confirm('Delete {{ $c->name }}?')">
                        @csrf @method('DELETE')
                        <button class="text-rose-500 hover:text-rose-700 text-xs font-semibold">✕</button>
                    </form>
                </div>
            @endforeach
        </div>
    </div>
</div>
@endsection
