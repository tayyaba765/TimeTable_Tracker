<?php

namespace App\Http\Controllers;

use App\Models\SchoolClass;
use App\Models\Teacher;
use App\Models\TimetableVersion;
use App\Services\BellSchedule;
use Illuminate\Http\Request;

/** Live tracker: what every class / teacher is doing in a given period + free teachers for substitution. */
class TrackerController extends Controller
{
    public function __invoke(Request $request)
    {
        $version = TimetableVersion::active();
        if (! $version) {
            return redirect()->route('timetable.generate.form')->withErrors('Generate and activate a timetable first.');
        }

        $bell = BellSchedule::fromConfig($version->periods, $version->break_after);
        [$nowDay, $nowPeriod] = $bell->now($version->days);
        $day = $request->has('day') ? $request->integer('day') : ($nowDay ?? 0);
        $period = $request->has('period') ? $request->integer('period') : ($nowPeriod ?? 0);
        $isLive = ! $request->has('day') && $nowDay !== null && $nowPeriod !== null;

        $entries = $version->entries()->with('teacher', 'subject', 'schoolClass')
            ->where('day', $day)->get();
        $current = $entries->where('period', $period)->keyBy('school_class_id');
        $next = $entries->where('period', $period + 1)->keyBy('school_class_id');
        $busyTeacherIds = $current->pluck('teacher_id')->all();

        $teachers = Teacher::orderBy('name')->get();
        $todayLoad = $entries->groupBy('teacher_id')->map->count();
        $free = $teachers->reject(fn ($t) => in_array($t->id, $busyTeacherIds))
            ->sortBy(fn ($t) => $todayLoad[$t->id] ?? 0)->values();   // least-loaded first = best substitutes

        return view('tracker.index', [
            'version' => $version,
            'classes' => SchoolClass::ordered()->get(),
            'days' => array_slice(config('timetable.day_names'), 0, $version->days),
            'times' => $bell->times(),
            'day' => $day,
            'period' => $period,
            'isLive' => $isLive,
            'current' => $current,
            'next' => $next,
            'free' => $free,
            'todayLoad' => $todayLoad,
        ]);
    }
}
