<?php

use App\Http\Controllers\Risks\RiskController;
use Illuminate\Support\Facades\Route;

Route::get('/projects/{project}/risks', [RiskController::class, 'index'])->name('risks.index');

Route::middleware('can:write,organization')->group(function () {
    Route::post('/projects/{project}/risks', [RiskController::class, 'store'])->name('risks.store');
    Route::get('/projects/{project}/risks/{risk}/edit', [RiskController::class, 'edit'])->name('risks.edit');
    Route::put('/projects/{project}/risks/{risk}', [RiskController::class, 'update'])->name('risks.update');
    Route::delete('/projects/{project}/risks/{risk}', [RiskController::class, 'destroy'])->name('risks.destroy');
});
