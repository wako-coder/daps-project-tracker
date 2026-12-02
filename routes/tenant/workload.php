<?php

use App\Http\Controllers\Tasks\WorkloadController;
use Illuminate\Support\Facades\Route;

// Part of the plan feature "workload" (config/plans.php).
Route::middleware('plan:workload')->group(function () {
    Route::get('/workload', [WorkloadController::class, 'show'])->name('workload.show');

    Route::middleware('can:manage,organization')->group(function () {
        Route::put('/workload/reassign', [WorkloadController::class, 'reassign'])->name('workload.reassign');
        Route::put('/workload/capacity/{user}', [WorkloadController::class, 'capacity'])->name('workload.capacity');
    });
});
