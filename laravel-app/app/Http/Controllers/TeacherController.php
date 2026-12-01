<?php

namespace App\Http\Controllers;

use App\Models\Subject;
use App\Models\Teacher;
use Illuminate\Http\Request;

class TeacherController extends Controller
{
    public function index(Request $request)
    {
        $subjects = Subject::orderBy('id')->get();
        $teachers = Teacher::with('subjects', 'allocations')->orderBy('id')->get();
        $edit = $request->filled('edit') ? Teacher::with('subjects')->find($request->integer('edit')) : null;

        return view('teachers.index', compact('subjects', 'teachers', 'edit'));
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $teacher = Teacher::create($data);
        $teacher->subjects()->sync($request->input('subject_ids', []));

        return back()->with('success', "{$teacher->name} saved with ".count($request->input('subject_ids', [])).' subject(s).');
    }

    public function update(Request $request, Teacher $teacher)
    {
        $teacher->update($this->validated($request));
        $teacher->subjects()->sync($request->input('subject_ids', []));
        // drop allocations for subjects the teacher no longer teaches
        $teacher->allocations()->whereNotIn('subject_id', $request->input('subject_ids', []))->delete();

        return redirect()->route('teachers.index')->with('success', 'Teacher updated.');
    }

    public function destroy(Teacher $teacher)
    {
        $teacher->delete();

        return back()->with('success', 'Teacher deleted.');
    }

    protected function validated(Request $request): array
    {
        return $request->validate([
            'name' => 'required|string|max:100',
            'max_periods_per_day' => 'nullable|integer|min:1|max:12',
            'max_periods_per_week' => 'nullable|integer|min:1|max:60',
            'subject_ids' => 'array',
            'subject_ids.*' => 'exists:subjects,id',
        ]) + ['max_periods_per_day' => 6, 'max_periods_per_week' => 30];
    }
}
