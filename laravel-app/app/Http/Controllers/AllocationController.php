<?php

namespace App\Http\Controllers;

use App\Models\Allocation;
use App\Models\SchoolClass;
use App\Models\Subject;
use App\Models\Teacher;
use App\Services\TimetableGeneratorService;
use Illuminate\Http\Request;
use RuntimeException;

class AllocationController extends Controller
{
    public function index(Request $request)
    {
        $classes = SchoolClass::ordered()->get();
        $subjects = Subject::with('teachers')->orderBy('id')->get();
        $allocations = Allocation::with('teacher')->get();
        $matrix = $allocations->groupBy(fn ($a) => $a->school_class_id.'-'.$a->subject_id);

        $teachers = Teacher::withSum('allocations', 'periods')->orderByDesc('allocations_sum_periods')->get();
        $loads = $teachers->pluck('allocations_sum_periods')->map(fn ($v) => (int) $v);
        $stats = [
            'mean' => round($loads->avg() ?? 0, 1),
            'min' => $loads->min() ?? 0,
            'max' => $loads->max() ?? 0,
            'std' => $loads->count() ? round(sqrt($loads->map(fn ($v) => ($v - $loads->avg()) ** 2)->avg()), 2) : 0,
        ];

        $editClass = $request->filled('class') ? SchoolClass::find($request->integer('class')) : null;
        $editRows = $editClass
            ? Allocation::with('subject', 'teacher')->where('school_class_id', $editClass->id)->get()->sortBy('subject_id')
            : collect();

        return view('allocations.index', compact(
            'classes', 'subjects', 'matrix', 'teachers', 'stats', 'editClass', 'editRows'
        ));
    }

    public function autoAssign(Request $request, TimetableGeneratorService $service)
    {
        $mode = $request->input('mode') === 'fill' ? 'fill' : 'rebalance';
        try {
            $result = $service->autoAssign($mode);
        } catch (RuntimeException $e) {
            return back()->withErrors($e->getMessage());
        }
        $s = $result['stats'];

        return back()
            ->with('success', "Auto-assign ({$mode}) done: load min {$s['min_load']} / mean {$s['mean_load']} / max {$s['max_load']} periods, std {$s['std_load']}.")
            ->with('warnings', $result['warnings']);
    }

    /** Manual override / division for one section. */
    public function updateClass(Request $request, SchoolClass $class)
    {
        $data = $request->validate([
            'rows' => 'array',
            'rows.*.teacher_id' => 'required|exists:teachers,id',
            'rows.*.periods' => 'required|integer|min:0|max:20',
            'new.subject_id' => 'nullable|exists:subjects,id',
            'new.teacher_id' => 'nullable|exists:teachers,id',
            'new.periods' => 'nullable|integer|min:1|max:20',
        ]);

        foreach ($data['rows'] ?? [] as $id => $row) {
            $alloc = Allocation::where('school_class_id', $class->id)->find($id);
            if (! $alloc) {
                continue;
            }
            if ((int) $row['periods'] === 0 || $request->boolean("rows.$id.delete")) {
                $alloc->delete();

                continue;
            }
            $alloc->update([
                'teacher_id' => $row['teacher_id'],
                'periods' => $row['periods'],
                'locked' => $request->boolean("rows.$id.locked"),
                'source' => 'manual',
            ]);
        }

        if (! empty($data['new']['subject_id']) && ! empty($data['new']['teacher_id']) && ! empty($data['new']['periods'])) {
            Allocation::updateOrCreate(
                ['school_class_id' => $class->id, 'subject_id' => $data['new']['subject_id'], 'teacher_id' => $data['new']['teacher_id']],
                ['periods' => $data['new']['periods'], 'locked' => true, 'source' => 'manual']
            );
        }

        return back()->with('success', "Allocations for {$class->name} saved. Locked rows are kept by auto-assign.");
    }

    public function clear()
    {
        Allocation::where('locked', false)->delete();

        return back()->with('success', 'All unlocked allocations cleared.');
    }
}
