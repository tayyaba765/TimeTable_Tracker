<?php

namespace App\Http\Controllers;

use App\Models\SchoolClass;
use Illuminate\Http\Request;

class SchoolClassController extends Controller
{
    public function index()
    {
        return view('classes.index', ['classes' => SchoolClass::ordered()->withCount('allocations')->get()]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'grade' => 'required|integer|min:1|max:12',
            'section' => 'required|string|max:30',
        ]);
        SchoolClass::firstOrCreate(
            ['grade' => $data['grade'], 'section' => $data['section']],
            ['name' => "Grade {$data['grade']} {$data['section']}"]
        );

        return back()->with('success', 'Section added.');
    }

    /** Quick setup: grades X..Y × comma separated sections. */
    public function bulk(Request $request)
    {
        $data = $request->validate([
            'grade_from' => 'required|integer|min:1|max:12',
            'grade_to' => 'required|integer|min:1|max:12|gte:grade_from',
            'sections' => 'required|string|max:200',
        ]);
        $sections = array_filter(array_map('trim', explode(',', $data['sections'])));
        $n = 0;
        for ($g = $data['grade_from']; $g <= $data['grade_to']; $g++) {
            foreach ($sections as $sec) {
                SchoolClass::firstOrCreate(['grade' => $g, 'section' => $sec], ['name' => "Grade {$g} {$sec}"]);
                $n++;
            }
        }

        return back()->with('success', "{$n} sections ensured.");
    }

    public function destroy(SchoolClass $class)
    {
        $class->delete();

        return back()->with('success', 'Section deleted.');
    }
}
