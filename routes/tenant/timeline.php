<?php

use App\Http\Controllers\Tasks\TimelineController;
use Illuminate\Support\Facades\Route;

Route::get('/projects/{project}/timeline', [TimelineController::class, 'show'])->name('tasks.timeline');

Route::middleware('can:write,organization')->group(function () {
    Route::post('/projects/{project}/tasks/{task}/dependencies', [TimelineController::class, 'store'])->name('dependencies.store');
    Route::delete('/projects/{project}/tasks/{task}/dependencies/{prerequisiteId}', [TimelineController::class, 'destroy'])
        ->whereNumber('prerequisiteId')->name('dependencies.destroy');
});
