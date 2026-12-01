<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', 'School Timetable Planner & Tracker')</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-slate-50 text-slate-800 min-h-screen">
    <nav class="bg-indigo-900 text-white shadow">
        <div class="max-w-7xl mx-auto px-4 py-3 flex flex-wrap items-center justify-between gap-3">
            <a href="{{ route('dashboard') }}" class="font-bold text-lg tracking-tight flex items-center gap-2">
                <span class="bg-indigo-600 px-2.5 py-1 rounded text-sm">8P</span>
                <span>Timetable Planner & Live Tracker</span>
            </a>
            <div class="flex flex-wrap gap-1 text-sm">
                <a href="{{ route('dashboard') }}" class="px-3 py-1.5 rounded hover:bg-indigo-800 {{ request()->routeIs('dashboard') ? 'bg-indigo-700 font-semibold' : '' }}">Dashboard</a>
                <a href="{{ route('subjects.index') }}" class="px-3 py-1.5 rounded hover:bg-indigo-800 {{ request()->routeIs('subjects.*') ? 'bg-indigo-700 font-semibold' : '' }}">1. Subjects</a>
                <a href="{{ route('teachers.index') }}" class="px-3 py-1.5 rounded hover:bg-indigo-800 {{ request()->routeIs('teachers.*') ? 'bg-indigo-700 font-semibold' : '' }}">2. Teachers</a>
                <a href="{{ route('classes.index') }}" class="px-3 py-1.5 rounded hover:bg-indigo-800 {{ request()->routeIs('classes.*') ? 'bg-indigo-700 font-semibold' : '' }}">3. Classes</a>
                <a href="{{ route('allocations.index') }}" class="px-3 py-1.5 rounded hover:bg-indigo-800 {{ request()->routeIs('allocations.*') ? 'bg-indigo-700 font-semibold' : '' }}">4. Auto-Assign</a>
                <a href="{{ route('timetable.generate.form') }}" class="px-3 py-1.5 rounded hover:bg-indigo-800 {{ request()->routeIs('timetable.*') ? 'bg-indigo-700 font-semibold' : '' }}">5. Generate (5 Algos)</a>
                <a href="{{ route('tracker') }}" class="px-3 py-1.5 rounded bg-emerald-600 hover:bg-emerald-500 font-semibold">Live Tracker</a>
            </div>
        </div>
    </nav>

    <main class="max-w-7xl mx-auto px-4 py-6">
        @if(session('success'))
            <div class="mb-4 p-3 rounded bg-emerald-50 border border-emerald-300 text-emerald-800 text-sm font-medium">
                {{ session('success') }}
            </div>
        @endif

        @if(session('warnings'))
            <div class="mb-4 p-3 rounded bg-amber-50 border border-amber-300 text-amber-800 text-sm">
                <ul class="list-disc pl-5">
                    @foreach((array) session('warnings') as $w)
                        <li>{{ $w }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @if($errors->any())
            <div class="mb-4 p-3 rounded bg-rose-50 border border-rose-300 text-rose-800 text-sm">
                <div class="font-bold mb-1">Please fix the following:</div>
                <ul class="list-disc pl-5 space-y-0.5">
                    @foreach($errors->all() as $err)
                        <li>{{ $err }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @yield('content')
    </main>
</body>
</html>
