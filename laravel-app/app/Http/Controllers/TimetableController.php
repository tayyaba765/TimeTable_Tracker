<?php

namespace App\Http\Controllers;

use App\Models\SchoolClass;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\TimetableVersion;
use App\Services\BellSchedule;
use App\Services\TimetableGeneratorService;
use Illuminate\Http\Request;
use RuntimeException;

class TimetableController extends Controller
{
    public function generateForm(TimetableGeneratorService $service)
    {
        $batches = TimetableVersion::orderByDesc('id')->get()->groupBy('batch')->take(10);

        return view('timetable.generate', [
            'batches' => $batches,
            'preflight' => $service->preflight(),
            'solverOnline' => $service->solverOnline(),
        ]);
    }

    public function generate(Request $request, TimetableGeneratorService $service)
    {
        $data = $request->validate([
            'algorithms' => 'required|array|min:1',
            'algorithms.*' => 'in:'.implode(',', array_keys(config('timetable.algorithms'))),
            'days' => 'required|integer|in:5,6',
            'time_limit' => 'required|numeric|min:1|max:30',
        ]);

        $pf = $service->preflight((int) $data['days']);
        if ($pf['errors']) {
            return back()->withErrors($pf['errors'])->withInput();
        }

        set_time_limit(600);
        try {
            $batch = $service->generate($data['algorithms'], (int) $data['days'], (float) $data['time_limit']);
        } catch (RuntimeException $e) {
            return back()->withErrors($e->getMessage())->withInput();
        }

        return redirect()->route('timetable.batch', $batch)->with('success', 'Timetables generated. Compare and activate one.');
    }

    public function batch(string $batch)
    {
        $versions = TimetableVersion::where('batch', $batch)->orderBy('rank')->get();
        abort_if($versions->isEmpty(), 404);

        return view('timetable.batch', compact('batch', 'versions'));
    }

    public function activate(TimetableVersion $version)
    {
        abort_if($version->status === 'invalid', 422, 'Invalid timetables cannot be activated.');
        TimetableVersion::where('is_active', true)->update(['is_active' => false]);
        $version->update(['is_active' => true]);

        return back()->with('success', "{$version->label} (#{$version->id}) is now the active timetable.");
    }

    public function destroyBatch(string $batch)
    {
        TimetableVersion::where('batch', $batch)->delete();

        return redirect()->route('timetable.generate.form')->with('success', 'Batch deleted.');
    }

    /** ?view=class&id=..  |  ?view=teacher&id=..  |  ?view=day&day=0  (master grid) */
    public function show(Request $request, TimetableVersion $version)
    {
        $view = $request->input('view', 'class');
        $classes = SchoolClass::ordered()->get();
        $teachers = Teacher::orderBy('name')->get();
        $subjects = Subject::all()->keyBy('id');
        $bell = BellSchedule::fromConfig($version->periods, $version->break_after);
        $days = array_slice(config('timetable.day_names'), 0, $version->days);

        $entries = $version->entries()->with('teacher', 'schoolClass')->get();
        $grid = [];
        $title = '';
        $selected = null;

        if ($view === 'teacher') {
            $selected = $request->integer('id') ?: $teachers->first()?->id;
            $title = optional($teachers->firstWhere('id', $selected))->name;
            foreach ($entries->where('teacher_id', $selected) as $e) {
                $grid[$e->day][$e->period] = $e;
            }
        } elseif ($view === 'day') {
            $selected = $request->integer('day');
            $title = $days[$selected] ?? '';
            foreach ($entries->where('day', $selected) as $e) {
                $grid[$e->school_class_id][$e->period] = $e;
            }
        } else {
            $view = 'class';
            $selected = $request->integer('id') ?: $classes->first()?->id;
            $title = optional($classes->firstWhere('id', $selected))->name;
            foreach ($entries->where('school_class_id', $selected) as $e) {
                $grid[$e->day][$e->period] = $e;
            }
        }

        // per-teacher weekly/daily load summary
        $teacherLoad = $entries->groupBy('teacher_id')->map(fn ($rows) => [
            'week' => $rows->count(),
            'days' => collect(range(0, $version->days - 1))->map(fn ($d) => $rows->where('day', $d)->count())->all(),
        ]);

        return view('timetable.show', compact(
            'version', 'view', 'classes', 'teachers', 'subjects', 'bell', 'days', 'grid', 'title', 'selected', 'teacherLoad'
        ));
    }

    public function exportCsv(TimetableVersion $version)
    {
        $days = config('timetable.day_names');
        $entries = $version->entries()->with('teacher', 'schoolClass', 'subject')->get()
            ->sortBy(fn ($e) => sprintf('%05d-%d-%d', $e->schoolClass->grade * 100 + $e->school_class_id, $e->day, $e->period));

        return response()->streamDownload(function () use ($entries, $days) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Class', 'Day', 'Period', 'Subject', 'Teacher']);
            foreach ($entries as $e) {
                fputcsv($out, [$e->schoolClass->name, $days[$e->day], $e->period + 1, $e->subject->name, $e->teacher->name]);
            }
            fclose($out);
        }, "timetable-{$version->id}-{$version->algorithm}.csv", ['Content-Type' => 'text/csv']);
    }
}
