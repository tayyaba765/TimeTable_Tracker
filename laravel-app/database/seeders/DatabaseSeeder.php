<?php

namespace Database\Seeders;

use App\Models\Allocation;
use App\Models\SchoolClass;
use App\Models\Subject;
use App\Models\Teacher;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            Allocation::query()->delete();
            DB::table('subject_teacher')->delete();
            Teacher::query()->delete();
            Subject::query()->delete();
            SchoolClass::query()->delete();

            // 1. Create 16 Class Sections: Grade 1..8 x (Red, Blue)
            $classMap = [];
            for ($g = 1; $g <= 8; $g++) {
                foreach (['Red', 'Blue'] as $sec) {
                    $name = "Grade {$g} {$sec}";
                    $cls = SchoolClass::create([
                        'name' => $name,
                        'grade' => $g,
                        'section' => $sec,
                    ]);
                    $classMap["{$g}-{$sec}"] = $cls->id;
                }
            }

            // 2. Create 14 Subjects (matching teachers-subjects.xlsx)
            // Grades 1-4: 40 periods/week (English 5, Eng Gram 4, Urdu 5, Urdu Gram 4, Math 5, Sci Theory 4, Sci Lab 1, Comp Theory 1, Comp Lab 2, Islamiat 4, Quran 1, SST 5 = 41 -> or 40/44 across 6 days)
            // Grades 5-8: 44 periods/week (SST replaced by Geography 4 + History 4)
            $subjectsData = [
                ['name' => 'English',           'periods_per_week' => 5, 'grade_from' => 1, 'grade_to' => 8, 'room' => null,           'double_period' => false, 'is_morning_priority' => true,  'color' => '#dbeafe'],
                ['name' => 'English Grammar',   'periods_per_week' => 4, 'grade_from' => 1, 'grade_to' => 8, 'room' => null,           'double_period' => false, 'is_morning_priority' => false, 'color' => '#e0e7ff'],
                ['name' => 'Urdu',              'periods_per_week' => 5, 'grade_from' => 1, 'grade_to' => 8, 'room' => null,           'double_period' => false, 'is_morning_priority' => false, 'color' => '#fef3c7'],
                ['name' => 'Urdu Grammar',      'periods_per_week' => 4, 'grade_from' => 1, 'grade_to' => 8, 'room' => null,           'double_period' => false, 'is_morning_priority' => false, 'color' => '#fde68a'],
                ['name' => 'Mathematics',       'periods_per_week' => 5, 'grade_from' => 1, 'grade_to' => 8, 'room' => null,           'double_period' => false, 'is_morning_priority' => true,  'color' => '#dcfce7'],
                ['name' => 'Science Theory',    'periods_per_week' => 4, 'grade_from' => 1, 'grade_to' => 8, 'room' => null,           'double_period' => false, 'is_morning_priority' => true,  'color' => '#d1fae5'],
                ['name' => 'Science Lab',       'periods_per_week' => 1, 'grade_from' => 1, 'grade_to' => 8, 'room' => 'science_lab',  'double_period' => false, 'is_morning_priority' => false, 'color' => '#a7f3d0'],
                ['name' => 'Computer Theory',   'periods_per_week' => 1, 'grade_from' => 1, 'grade_to' => 8, 'room' => null,           'double_period' => false, 'is_morning_priority' => false, 'color' => '#f3e8ff'],
                ['name' => 'Computer Lab',      'periods_per_week' => 2, 'grade_from' => 1, 'grade_to' => 8, 'room' => 'computer_lab', 'double_period' => true,  'is_morning_priority' => false, 'color' => '#e9d5ff'],
                ['name' => 'Islamiat',          'periods_per_week' => 4, 'grade_from' => 1, 'grade_to' => 8, 'room' => null,           'double_period' => false, 'is_morning_priority' => false, 'color' => '#ccfbf1'],
                ['name' => 'Quran',             'periods_per_week' => 1, 'grade_from' => 1, 'grade_to' => 8, 'room' => null,           'double_period' => false, 'is_morning_priority' => true,  'color' => '#99f6e4'],
                ['name' => 'SST',               'periods_per_week' => 5, 'grade_from' => 1, 'grade_to' => 4, 'room' => null,           'double_period' => false, 'is_morning_priority' => false, 'color' => '#ffedd5'],
                ['name' => 'Geography',         'periods_per_week' => 4, 'grade_from' => 5, 'grade_to' => 8, 'room' => null,           'double_period' => false, 'is_morning_priority' => false, 'color' => '#fee2e2'],
                ['name' => 'History',           'periods_per_week' => 4, 'grade_from' => 5, 'grade_to' => 8, 'room' => null,           'double_period' => false, 'is_morning_priority' => false, 'color' => '#fce7f3'],
            ];

            $subjectMap = [];
            foreach ($subjectsData as $s) {
                $subj = Subject::create($s + [
                    'requires_lab' => ! empty($s['room']),
                    'max_per_day' => 1,
                ]);
                $subjectMap[$s['name']] = $subj->id;
            }

            // 3. Create 32 Teachers & their Subject Pool Qualifications (from teachers-subjects.xlsx)
            $teachersData = [
                'Ayesha Tariq'   => ['English', 'English Grammar'],
                'Hina Malik'     => ['English', 'English Grammar'],
                'Sana Farooq'    => ['English', 'English Grammar'],
                'Kiran Waheed'   => ['English', 'English Grammar'],
                'Amna Sheikh'    => ['English', 'English Grammar'],
                'Mehwish Hayat'  => ['English', 'English Grammar', 'SST'],
                'Bilal Ahmed'    => ['Mathematics'],
                'Kamran Shah'    => ['Mathematics'],
                'Tariq Mehmood'  => ['Mathematics'],
                'Faisal Iqbal'   => ['Mathematics', 'Science Theory', 'Science Lab'],
                'Zara Siddiqui'  => ['Science Theory', 'Science Lab'],
                'Rabia Anwar'    => ['Science Theory', 'Science Lab'],
                'Fatima Zahra'   => ['Science Theory', 'Science Lab'],
                'Zeeshan Haider' => ['Science Lab', 'Computer Lab'],
                'Nadia Javed'    => ['Computer Theory', 'Computer Lab', 'SST'],
                'Salman Yousaf'  => ['Computer Theory', 'Computer Lab', 'SST'],
                'Daniyal Abbas'  => ['Computer Theory', 'Computer Lab', 'SST'],
                'Fahad Mustafa'  => ['Computer Theory', 'Computer Lab', 'Geography'],
                'Usman Ali'      => ['Urdu', 'Urdu Grammar'],
                'Sadia Khan'     => ['Urdu', 'Urdu Grammar'],
                'Hamza Raza'     => ['Urdu', 'Urdu Grammar'],
                'Mahnoor Butt'   => ['Urdu', 'Urdu Grammar'],
                'Waqas Akram'    => ['Urdu', 'Urdu Grammar'],
                'Sidra Aslam'    => ['Urdu', 'Urdu Grammar', 'Islamiat', 'Quran'],
                'Adeel Hussain'  => ['Islamiat', 'Quran'],
                'Junaid Jamshed' => ['Islamiat', 'Quran'],
                'Bushra Naeem'   => ['Islamiat', 'Quran'],
                'Omar Farooq'    => ['Geography', 'History'],
                'Hassan Riaz'    => ['Geography', 'History'],
                'Maryam Nawaz'   => ['History', 'Quran'],
                'Imran Qureshi'  => ['History', 'Geography', 'SST'],
                'Nimra Chaudhry' => ['History', 'Geography', 'SST'],
            ];

            $teacherMap = [];
            foreach ($teachersData as $name => $subNames) {
                $teacher = Teacher::create([
                    'name' => $name,
                    'max_periods_per_day' => 6,
                    'max_periods_per_week' => 30,
                ]);
                $teacher->subjects()->sync(array_map(fn ($n) => $subjectMap[$n], $subNames));
                $teacherMap[$name] = $teacher->id;
            }

            // 4. Seed the exact Excel Allocations (unlocked by default so Auto-Assign can rebalance or keep them)
            $addAlloc = function (string $tName, array $sections, array $subQuotas) use ($teacherMap, $classMap, $subjectMap) {
                foreach ($sections as $secKey) {
                    foreach ($subQuotas as $sName => $periods) {
                        Allocation::updateOrCreate(
                            [
                                'school_class_id' => $classMap[$secKey],
                                'subject_id' => $subjectMap[$sName],
                                'teacher_id' => $teacherMap[$tName],
                            ],
                            [
                                'periods' => $periods,
                                'locked' => false,
                                'source' => 'excel',
                            ]
                        );
                    }
                }
            };

            // English + English Grammar
            $addAlloc('Ayesha Tariq',  ['1-Red', '1-Blue', '2-Red'],  ['English' => 5, 'English Grammar' => 4]);
            $addAlloc('Hina Malik',    ['2-Blue', '3-Red', '3-Blue'], ['English' => 5, 'English Grammar' => 4]);
            $addAlloc('Sana Farooq',   ['4-Red', '4-Blue', '5-Red'],  ['English' => 5, 'English Grammar' => 4]);
            $addAlloc('Kiran Waheed',  ['5-Blue', '6-Red', '6-Blue'], ['English' => 5, 'English Grammar' => 4]);
            $addAlloc('Amna Sheikh',   ['7-Red', '7-Blue', '8-Red'],  ['English' => 5, 'English Grammar' => 4]);
            $addAlloc('Mehwish Hayat', ['8-Blue'],                    ['English' => 5, 'English Grammar' => 4]);
            $addAlloc('Mehwish Hayat', ['1-Red', '1-Blue'],           ['SST' => 5]);

            // Mathematics
            $addAlloc('Bilal Ahmed',   ['1-Red', '1-Blue', '2-Red', '2-Blue', '3-Red'],  ['Mathematics' => 5]);
            $addAlloc('Kamran Shah',   ['3-Blue', '4-Red', '4-Blue', '5-Red', '5-Blue'], ['Mathematics' => 5]);
            $addAlloc('Tariq Mehmood', ['6-Red', '6-Blue', '7-Red', '7-Blue', '8-Red'],  ['Mathematics' => 5]);
            $addAlloc('Faisal Iqbal',  ['8-Blue'],                                       ['Mathematics' => 5]);

            // Science Theory + Science Lab (including division in Grade 5 Red between Rabia Anwar & Faisal Iqbal)
            $addAlloc('Zara Siddiqui', ['1-Red', '1-Blue', '2-Red', '2-Blue', '3-Red'], ['Science Theory' => 4, 'Science Lab' => 1]);
            $addAlloc('Rabia Anwar',   ['3-Blue', '5-Blue', '6-Red', '6-Blue'],         ['Science Theory' => 4, 'Science Lab' => 1]);
            $addAlloc('Rabia Anwar',   ['5-Red'],                                       ['Science Theory' => 4]);
            $addAlloc('Faisal Iqbal',  ['4-Red', '4-Blue'],                             ['Science Theory' => 4, 'Science Lab' => 1]);
            $addAlloc('Faisal Iqbal',  ['5-Red'],                                       ['Science Lab' => 1]);
            $addAlloc('Fatima Zahra',  ['7-Red', '7-Blue', '8-Red', '8-Blue'],          ['Science Theory' => 4, 'Science Lab' => 1]);

            // Computer Theory + Computer Lab + SST / Geography
            $addAlloc('Nadia Javed',   ['1-Red', '1-Blue', '2-Red', '2-Blue'], ['Computer Theory' => 1, 'Computer Lab' => 2]);
            $addAlloc('Nadia Javed',   ['2-Red', '2-Blue'],                    ['SST' => 5]);
            $addAlloc('Salman Yousaf', ['3-Red', '3-Blue', '4-Red', '4-Blue'], ['Computer Theory' => 1, 'Computer Lab' => 2]);
            $addAlloc('Salman Yousaf', ['3-Red', '3-Blue'],                    ['SST' => 5]);
            $addAlloc('Daniyal Abbas', ['5-Red', '5-Blue', '6-Red', '6-Blue'], ['Computer Theory' => 1, 'Computer Lab' => 2]);
            $addAlloc('Daniyal Abbas', ['4-Red', '4-Blue'],                    ['SST' => 5]);
            $addAlloc('Fahad Mustafa', ['7-Red', '7-Blue', '8-Red', '8-Blue'], ['Computer Theory' => 1, 'Computer Lab' => 2]);
            $addAlloc('Fahad Mustafa', ['5-Red', '5-Blue'],                    ['Geography' => 4]);

            // Urdu + Urdu Grammar
            $addAlloc('Usman Ali',    ['1-Red', '1-Blue', '2-Red'],  ['Urdu' => 5, 'Urdu Grammar' => 4]);
            $addAlloc('Sadia Khan',   ['2-Blue', '3-Red', '3-Blue'], ['Urdu' => 5, 'Urdu Grammar' => 4]);
            $addAlloc('Hamza Raza',   ['4-Red', '4-Blue', '5-Red'],  ['Urdu' => 5, 'Urdu Grammar' => 4]);
            $addAlloc('Mahnoor Butt', ['5-Blue', '6-Red', '6-Blue'], ['Urdu' => 5, 'Urdu Grammar' => 4]);
            $addAlloc('Waqas Akram',  ['7-Red', '7-Blue', '8-Red'],  ['Urdu' => 5, 'Urdu Grammar' => 4]);
            $addAlloc('Sidra Aslam',  ['8-Blue'],                    ['Urdu' => 5, 'Urdu Grammar' => 4]);

            // Islamiat + Quran
            $addAlloc('Sidra Aslam',    ['1-Red', '1-Blue'],                             ['Islamiat' => 4, 'Quran' => 1]);
            $addAlloc('Adeel Hussain',  ['2-Red', '2-Blue', '3-Red', '3-Blue', '4-Red'], ['Islamiat' => 4, 'Quran' => 1]);
            $addAlloc('Junaid Jamshed', ['4-Blue', '5-Red', '5-Blue', '6-Red', '6-Blue'], ['Islamiat' => 4, 'Quran' => 1]);
            $addAlloc('Bushra Naeem',   ['7-Red', '7-Blue', '8-Red', '8-Blue'],          ['Islamiat' => 4, 'Quran' => 1]);

            // Geography + History
            $addAlloc('Omar Farooq',  ['6-Red', '6-Blue', '7-Red', '7-Blue'], ['Geography' => 4]);
            $addAlloc('Omar Farooq',  ['5-Red'],                              ['History' => 4]);
            $addAlloc('Hassan Riaz',  ['8-Red', '8-Blue'],                    ['Geography' => 4]);
            $addAlloc('Hassan Riaz',  ['5-Blue', '6-Red', '6-Blue'],          ['History' => 4]);
            $addAlloc('Maryam Nawaz', ['7-Red', '7-Blue', '8-Red', '8-Blue'], ['History' => 4]);
        });
    }
}
