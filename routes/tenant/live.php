<?php

use App\Http\Controllers\Projects\LiveChangesController;
use Illuminate\Support\Facades\Route;

// Asked by open pages every 20 seconds; a light limit per person.
Route::middleware('throttle:30,1')->group(function () {
    Route::get('/live/projects/{project}', [LiveChangesController::class, 'project'])->name('live.project');
    Route::get('/live/projects/{project}/tasks/{task}', [LiveChangesController::class, 'task'])->name('live.task');
});
