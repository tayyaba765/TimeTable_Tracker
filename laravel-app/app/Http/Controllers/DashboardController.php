<?php

namespace App\Http\Controllers;

use App\Models\Allocation;
use App\Models\SchoolClass;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\TimetableEntry;
use App\Models\TimetableVersion;
use App\Services\TimetableGeneratorService;

class DashboardController extends Controller
{
    public function __invoke(TimetableGeneratorService $service)
    {
        $active = TimetableVersion::withCount('entries')->where('is_active', true)->latest()->first();

        $subjects = Subject::withCount('teachers')->orderBy('id')->get();
        $teachers = Teacher::with(['subjects', 'allocations.schoolClass', 'allocations.subject'])->orderBy('id')->get();
        $classes = SchoolClass::ordered()->with(['allocations.subject', 'allocations.teacher'])->get();
        $versions = TimetableVersion::withCount('entries')->orderByDesc('id')->take(5)->get();

        $steps = [
            ['Subjects & weekly quotas', $subjects->count(), route('subjects.index')],
            ['Teachers & their subjects', $teachers->count(), route('teachers.index')],
            ['Classes / sections', $classes->count(), route('classes.index')],
            ['Teacher → section allocations', Allocation::count(), route('allocations.index')],
            ['Generated timetables', TimetableVersion::count(), route('timetable.generate.form')],
            ['Active timetable slots', $active ? $active->entries_count : TimetableEntry::count(), $active ? route('timetable.show', $active) : route('timetable.generate.form')],
        ];

        $teacherLoads = $teachers->map(fn (Teacher $t) => $t->allocations->sum('periods'));
        $loadStats = [
            'total_periods' => $teacherLoads->sum(),
            'min' => $teacherLoads->min() ?? 0,
            'max' => $teacherLoads->max() ?? 0,
            'avg' => round($teacherLoads->avg() ?? 0, 1),
        ];

        return view('dashboard', [
            'steps' => $steps,
            'active' => $active,
            'subjects' => $subjects,
            'teachers' => $teachers,
            'classes' => $classes,
            'versions' => $versions,
            'loadStats' => $loadStats,
            'solverOnline' => $service->solverOnline(),
            'preflight' => $service->preflight(),
        ]);
    }
}
