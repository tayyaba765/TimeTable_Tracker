<?php

use App\Http\Controllers\AllocationController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\SchoolClassController;
use App\Http\Controllers\SubjectController;
use App\Http\Controllers\TeacherController;
use App\Http\Controllers\TimetableController;
use App\Http\Controllers\TrackerController;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;

Route::get('/', DashboardController::class)->name('dashboard');

// Step 1-3: admin input
Route::resource('subjects', SubjectController::class)->only(['index', 'store', 'update', 'destroy']);
Route::resource('teachers', TeacherController::class)->only(['index', 'store', 'update', 'destroy']);
Route::post('classes/bulk', [SchoolClassController::class, 'bulk'])->name('classes.bulk');
Route::resource('classes', SchoolClassController::class)->only(['index', 'store', 'destroy'])
    ->parameters(['classes' => 'class']);

// Step 4: auto-assign teachers to sections (+ manual override / division)
Route::get('allocations', [AllocationController::class, 'index'])->name('allocations.index');
Route::post('allocations/auto', [AllocationController::class, 'autoAssign'])->name('allocations.auto');
Route::post('allocations/clear', [AllocationController::class, 'clear'])->name('allocations.clear');
Route::put('allocations/class/{class}', [AllocationController::class, 'updateClass'])->name('allocations.class');

// Step 5: generate with 5 algorithms, compare, activate
Route::get('timetable/generate', [TimetableController::class, 'generateForm'])->name('timetable.generate.form');
Route::post('timetable/generate', [TimetableController::class, 'generate'])->name('timetable.generate');
Route::get('timetable/batch/{batch}', [TimetableController::class, 'batch'])->name('timetable.batch');
Route::delete('timetable/batch/{batch}', [TimetableController::class, 'destroyBatch'])->name('timetable.batch.destroy');
Route::get('timetable/{version}', [TimetableController::class, 'show'])->name('timetable.show');
Route::post('timetable/{version}/activate', [TimetableController::class, 'activate'])->name('timetable.activate');
Route::get('timetable/{version}/export', [TimetableController::class, 'exportCsv'])->name('timetable.export');

// Step 6: live tracker
Route::get('tracker', TrackerController::class)->name('tracker');

// (kept from the original project) quick FastAPI connectivity check
Route::get('/fastapi-users', function () {
    return Http::get(rtrim(config('timetable.solver_url'), '/').'/')->json();
});
