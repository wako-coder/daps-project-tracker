<?php

use App\Http\Controllers\Tasks\LabelController;
use App\Http\Controllers\Tasks\MyTasksController;
use App\Http\Controllers\Tasks\TaskBoardController;
use App\Http\Controllers\Tasks\TaskCalendarController;
use App\Http\Controllers\Tasks\TaskController;
use Illuminate\Support\Facades\Route;

/*
 * The tasks module. Required inside the /orgs/{organization} group of
 * routes/web.php, which also holds the four routes that change a task
 * (tasks.store, tasks.edit, tasks.update, tasks.destroy).
 */

// Every member, viewers included: read.
Route::get('/my-tasks', MyTasksController::class)->name('tasks.mine');
Route::get('/projects/{project}/board', TaskBoardController::class)->name('tasks.board');
Route::get('/projects/{project}/calendar', TaskCalendarController::class)->name('tasks.calendar');
Route::get('/projects/{project}/tasks/{task}', [TaskController::class, 'show'])->name('tasks.show');

// The owner and admins: the organization's labels.
Route::middleware('can:manage,organization')->group(function () {
    Route::get('/settings/labels', [LabelController::class, 'index'])->name('labels.index');
    Route::post('/settings/labels', [LabelController::class, 'store'])->name('labels.store');
    Route::put('/settings/labels/{label}', [LabelController::class, 'update'])->name('labels.update');
    Route::delete('/settings/labels/{label}', [LabelController::class, 'destroy'])->name('labels.destroy');
});
