<?php

use App\Http\Controllers\Tasks\RecurrenceController;
use Illuminate\Support\Facades\Route;

// Part of the plan feature "recurring" (config/plans.php).
Route::middleware('plan:recurring')->group(function () {
    Route::middleware('can:write,organization')->group(function () {
        Route::put('/projects/{project}/tasks/{task}/repeat', [RecurrenceController::class, 'store'])->name('recurrence.store');
        Route::delete('/projects/{project}/tasks/{task}/repeat', [RecurrenceController::class, 'destroy'])->name('recurrence.destroy');
    });
});
