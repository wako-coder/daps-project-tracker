<?php

use App\Http\Controllers\Projects\MilestoneController;
use App\Http\Controllers\Projects\ProjectController;
use Illuminate\Support\Facades\Route;

/*
 * Projects module. Required inside the /orgs/{organization} group of
 * routes/web.php, which also holds the project show/create/edit/delete routes.
 */

// Everyone in the organization, viewers included: read.
Route::get('/projects', [ProjectController::class, 'index'])->name('projects.index');
Route::get('/projects/{project}/settings', [ProjectController::class, 'settings'])->name('projects.settings');

// The owner and admins: archiving and milestones.
Route::middleware('can:manage,organization')->group(function () {
    Route::post('/projects/{project}/archive', [ProjectController::class, 'archive'])->name('projects.archive');
    Route::post('/projects/{project}/unarchive', [ProjectController::class, 'unarchive'])->name('projects.unarchive');

    // {milestone} resolves through $project->milestones() (scoped bindings).
    Route::post('/projects/{project}/milestones', [MilestoneController::class, 'store'])->name('milestones.store');
    Route::put('/projects/{project}/milestones/{milestone}', [MilestoneController::class, 'update'])->name('milestones.update');
    Route::delete('/projects/{project}/milestones/{milestone}', [MilestoneController::class, 'destroy'])->name('milestones.destroy');
});
