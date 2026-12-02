<?php

use App\Http\Controllers\Projects\ProjectTemplateController;
use Illuminate\Support\Facades\Route;

// Part of the plan feature "templates" (config/plans.php).
Route::middleware('plan:templates')->group(function () {
    Route::get('/templates', [ProjectTemplateController::class, 'index'])->name('templates.index');

    Route::middleware('can:manage,organization')->group(function () {
        Route::post('/projects/{project}/save-as-template', [ProjectTemplateController::class, 'store'])->name('templates.store');
        Route::delete('/templates/{templateId}', [ProjectTemplateController::class, 'destroy'])->whereNumber('templateId')->name('templates.destroy');
    });
});
