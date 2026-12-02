<?php

use App\Http\Controllers\Projects\GoalController;
use App\Http\Controllers\Projects\PortfolioController;
use Illuminate\Support\Facades\Route;

// Part of the plan feature "goals" (config/plans.php).
Route::middleware('plan:goals')->group(function () {
    Route::get('/portfolio', PortfolioController::class)->name('portfolio.show');
    Route::get('/goals', [GoalController::class, 'index'])->name('goals.index');
    Route::get('/goals/{goalId}', [GoalController::class, 'show'])->whereNumber('goalId')->name('goals.show');

    // The goal's owner may check in too, so this one is decided in the controller.
    Route::post('/goals/{goalId}/check-ins', [GoalController::class, 'checkIn'])->whereNumber('goalId')->middleware('can:write,organization')->name('goals.check-in');

    Route::middleware('can:manage,organization')->group(function () {
        Route::post('/goals', [GoalController::class, 'store'])->name('goals.store');
        Route::put('/goals/{goalId}', [GoalController::class, 'update'])->whereNumber('goalId')->name('goals.update');
        Route::delete('/goals/{goalId}', [GoalController::class, 'destroy'])->whereNumber('goalId')->name('goals.destroy');
    });
});
