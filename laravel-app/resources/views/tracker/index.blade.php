@extends('layouts.app')

@section('title', 'Live Period Tracker & Substitution Finder')

@section('content')
<div class="flex flex-wrap items-center justify-between gap-4 mb-6">
    <div>
        <div class="text-xs font-semibold uppercase text-emerald-700">
            Active Schedule: {{ $version->label }} {{ $isLive ? '· LIVE NOW' : '· Selected Slot' }}
        </div>
        <h1 class="text-2xl font-bold">
            Live Classroom Tracker — {{ $days[$day] ?? 'Day' }}, Period {{ $period + 1 }}
            ({{ $times[$period]['start'] ?? '' }}–{{ $times[$period]['end'] ?? '' }})
        </h1>
    </div>

    <form method="GET" action="{{ route('tracker') }}" class="flex items-center gap-2 bg-white p-2 rounded border text-sm">
        <select name="day" class="border rounded px-2.5 py-1.5" onchange="this.form.submit()">
            @foreach($days as $dIdx => $dName)
                <option value="{{ $dIdx }}" @selected($dIdx === $day)>{{ $dName }}</option>
            @endforeach
        </select>
        <select name="period" class="border rounded px-2.5 py-1.5" onchange="this.form.submit()">
            @foreach($times as $pIdx => $t)
                <option value="{{ $pIdx }}" @selected($pIdx === $period)>Period {{ $pIdx + 1 }} ({{ $t['start'] }}–{{ $t['end'] }})</option>
            @endforeach
        </select>
    </form>
</div>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    <div class="lg:col-span-2 bg-white p-5 rounded-lg shadow-sm border border-slate-200">
        <h2 class="font-bold text-lg mb-3">16 Class Sections — What's Happening in Period {{ $period + 1 }}</h2>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-sm">
            @foreach($classes as $c)
                @php
                    $cur = $current->get($c->id);
                    $nxt = $next->get($c->id);
                @endphp
                <div class="border rounded-lg p-3 flex items-center justify-between" style="background: {{ $cur?->subject?->color ?? '#f8fafc' }}">
                    <div>
                        <div class="font-bold text-slate-900">{{ $c->name }}</div>
                        @if($cur)
                            <div class="font-semibold text-slate-800">{{ $cur->subject->name }} — {{ $cur->teacher->name }}</div>
                        @else
                            <div class="text-slate-400 italic">Free Period</div>
                        @endif
                    </div>
                    <div class="text-right text-xs text-slate-600">
                        <div class=" uppercase text-[10px] text-slate-500">Next (P{{ $period + 2 }})</div>
                        <div class="font-medium">{{ $nxt ? $nxt->subject->name.' ('.$nxt->teacher->name.')' : '—' }}</div>
                    </div>
                </div>
            @endforeach
        </div>
    </div>

    <div class="bg-white p-5 rounded-lg shadow-sm border border-slate-200">
        <h2 class="font-bold text-lg mb-1">Free Teachers ({{ $free->count() }})</h2>
        <p class="text-xs text-slate-500 mb-3">Available for substitution in Period {{ $period + 1 }}, ordered by lightest load today.</p>
        <div class="space-y-2 text-sm max-h-[540px] overflow-y-auto">
            @foreach($free as $t)
                <div class="p-2.5 rounded border bg-emerald-50/50 flex items-center justify-between">
                    <span class="font-semibold">{{ $t->name }}</span>
                    <span class="text-xs px-2 py-0.5 rounded bg-white border">
                        {{ $todayLoad[$t->id] ?? 0 }} / {{ $t->max_periods_per_day }} today
                    </span>
                </div>
            @endforeach
        </div>
    </div>
</div>
@endsection
