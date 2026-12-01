<?php

namespace App\Http\Controllers;

use App\Models\SchoolClass;
use App\Models\Subject;
use Illuminate\Http\Request;

class SubjectController extends Controller
{
    public function index(Request $request)
    {
        $subjects = Subject::withCount('teachers')->orderBy('id')->get();
        $classes = SchoolClass::all();
        $edit = $request->filled('edit') ? Subject::find($request->integer('edit')) : null;

        // per-grade weekly totals so the admin sees whether it fits 40 (5 days) / 48 (6 days)
        $grades = $classes->pluck('grade')->unique()->sort()->values();
        $totals = $grades->mapWithKeys(fn ($g) => [
            $g => $subjects->filter(fn ($s) => $s->appliesToGrade($g))->sum('periods_per_week'),
        ]);

        return view('subjects.index', compact('subjects', 'edit', 'totals'));
    }

    public function store(Request $request)
    {
        Subject::create($this->validated($request));

        return back()->with('success', 'Subject added.');
    }

    public function update(Request $request, Subject $subject)
    {
        $subject->update($this->validated($request));

        return redirect()->route('subjects.index')->with('success', 'Subject updated.');
    }

    public function destroy(Subject $subject)
    {
        $subject->delete();

        return back()->with('success', 'Subject deleted.');
    }

    protected function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => 'required|string|max:100',
            'periods_per_week' => 'required|integer|min:1|max:20',
            'grade_from' => 'required|integer|min:1|max:12',
            'grade_to' => 'required|integer|min:1|max:12|gte:grade_from',
            'room' => 'nullable|string|max:50',
            'max_per_day' => 'required|integer|min:1|max:4',
            'color' => 'nullable|string|max:9',
        ]);
        $data['double_period'] = $request->boolean('double_period');
        $data['is_morning_priority'] = $request->boolean('is_morning_priority');
        $data['requires_lab'] = filled($data['room'] ?? null);
        $data['color'] = $data['color'] ?? '#e0e7ff';

        return $data;
    }
}
