<?php

use App\Http\Controllers\Tasks\AutomationController;
use Illuminate\Support\Facades\Route;

Route::get('/projects/{project}/automations', [AutomationController::class, 'index'])->name('automations.index');

Route::middleware('can:manage,organization')->group(function () {
    Route::post('/projects/{project}/automations', [AutomationController::class, 'store'])->name('automations.store');
    Route::put('/projects/{project}/automations/{automation}', [AutomationController::class, 'update'])->name('automations.update');
    Route::delete('/projects/{project}/automations/{automation}', [AutomationController::class, 'destroy'])->name('automations.destroy');
});
