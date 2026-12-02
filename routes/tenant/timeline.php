<?php

use App\Http\Controllers\Tasks\TimelineController;
use Illuminate\Support\Facades\Route;

Route::get('/projects/{project}/timeline', [TimelineController::class, 'show'])->name('tasks.timeline');

Route::middleware('can:write,organization')->group(function () {
    Route::post('/projects/{project}/tasks/{task}/dependencies', [TimelineController::class, 'store'])->name('dependencies.store');
    Route::delete('/projects/{project}/tasks/{task}/dependencies/{prerequisiteId}', [TimelineController::class, 'destroy'])
        ->whereNumber('prerequisiteId')->name('dependencies.destroy');
    Route::put('/projects/{project}/timeline/{task}', [TimelineController::class, 'dates'])->name('timeline.dates');
    Route::post('/projects/{project}/timeline/baselines', [TimelineController::class, 'saveBaseline'])->middleware('plan:baselines')->name('timeline.baselines.store');
    Route::delete('/projects/{project}/timeline/baselines/{baselineId}', [TimelineController::class, 'deleteBaseline'])
        ->whereNumber('baselineId')->middleware('plan:baselines')->name('timeline.baselines.destroy');
});
