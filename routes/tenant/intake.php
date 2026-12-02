<?php

use App\Http\Controllers\Projects\IntakeFormController;
use Illuminate\Support\Facades\Route;

// Part of the plan feature "intake_forms" (config/plans.php).
Route::middleware('plan:intake_forms')->group(function () {
    Route::middleware('can:manage,organization')->group(function () {
        Route::get('/projects/{project}/forms', [IntakeFormController::class, 'index'])->name('intake.index');
        Route::post('/projects/{project}/forms', [IntakeFormController::class, 'store'])->name('intake.store');
        Route::put('/projects/{project}/forms/{formId}', [IntakeFormController::class, 'update'])->whereNumber('formId')->name('intake.update');
        Route::delete('/projects/{project}/forms/{formId}', [IntakeFormController::class, 'destroy'])->whereNumber('formId')->name('intake.destroy');
    });
});
