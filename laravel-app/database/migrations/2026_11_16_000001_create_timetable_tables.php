<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. teachers
        Schema::create('teachers', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->unsignedTinyInteger('max_periods_per_day')->default(6);
            $table->unsignedTinyInteger('max_periods_per_week')->default(30);
            $table->timestamps();
        });

        // 2. subjects (+ grade range, lab room, double period)
        Schema::create('subjects', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->unsignedTinyInteger('periods_per_week')->default(4);
            $table->unsignedTinyInteger('grade_from')->default(1);
            $table->unsignedTinyInteger('grade_to')->default(12);
            $table->boolean('requires_lab')->default(false);
            $table->string('room')->nullable();                  // e.g. science_lab, computer_lab
            $table->boolean('double_period')->default(false);    // 2 consecutive periods (labs)
            $table->unsignedTinyInteger('max_per_day')->default(1);
            $table->boolean('is_morning_priority')->default(false);
            $table->string('color', 9)->default('#e0e7ff');
            $table->timestamps();
        });

        // 3. which subjects a teacher CAN teach (admin input)
        Schema::create('subject_teacher', function (Blueprint $table) {
            $table->id();
            $table->foreignId('teacher_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained()->cascadeOnDelete();
            $table->unique(['teacher_id', 'subject_id']);
        });

        // 4. class sections
        Schema::create('school_classes', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->unsignedTinyInteger('grade');
            $table->string('section', 30);
            $table->timestamps();
            $table->unique(['grade', 'section']);
        });

        // 5. who teaches what to which section (auto-assigned, imported or manual override)
        Schema::create('allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_class_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained()->cascadeOnDelete();
            $table->foreignId('teacher_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('periods');
            $table->boolean('locked')->default(false);           // locked = never changed by auto-assign
            $table->string('source', 20)->default('auto');      // auto | excel | manual
            $table->timestamps();
            $table->unique(['school_class_id', 'subject_id', 'teacher_id']);
        });

        // 6. each generated candidate timetable
        Schema::create('timetable_versions', function (Blueprint $table) {
            $table->id();
            $table->string('batch', 40)->index();               // one "Generate" click = one batch
            $table->string('algorithm', 30);
            $table->string('label');
            $table->string('status', 20);                       // complete | partial | invalid
            $table->unsignedTinyInteger('rank')->default(0);
            $table->float('score')->default(0);
            $table->json('metrics')->nullable();
            $table->json('violations')->nullable();
            $table->unsignedInteger('seed')->nullable();
            $table->unsignedTinyInteger('days');
            $table->unsignedTinyInteger('periods');
            $table->unsignedTinyInteger('break_after')->default(0);
            $table->boolean('is_active')->default(false);
            $table->timestamps();
        });

        // 7. generated slots
        Schema::create('timetable_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('timetable_version_id')->constrained()->cascadeOnDelete();
            $table->foreignId('school_class_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained()->cascadeOnDelete();
            $table->foreignId('teacher_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('day');     // 0 = Mon ... 5 = Sat
            $table->unsignedTinyInteger('period');  // 0..7
            $table->boolean('is_double')->default(false);
            $table->timestamps();

            // database-level protection against double-booking (per version)
            $table->unique(['timetable_version_id', 'school_class_id', 'day', 'period'], 'unique_class_slot');
            $table->unique(['timetable_version_id', 'teacher_id', 'day', 'period'], 'unique_teacher_slot');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('timetable_entries');
        Schema::dropIfExists('timetable_versions');
        Schema::dropIfExists('allocations');
        Schema::dropIfExists('school_classes');
        Schema::dropIfExists('subject_teacher');
        Schema::dropIfExists('subjects');
        Schema::dropIfExists('teachers');
    }
};
