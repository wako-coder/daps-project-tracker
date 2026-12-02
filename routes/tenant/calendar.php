<?php

use App\Http\Controllers\Integrations\CalendarFeedController;
use Illuminate\Support\Facades\Route;

Route::middleware('can:manage,organization')->group(function () {
    Route::post('/projects/{project}/calendar', [CalendarFeedController::class, 'reset'])->name('projects.calendar.reset');
    Route::delete('/projects/{project}/calendar', [CalendarFeedController::class, 'stop'])->name('projects.calendar.stop');
});
