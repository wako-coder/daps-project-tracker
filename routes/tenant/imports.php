<?php

use App\Http\Controllers\Tasks\TaskImportController;
use Illuminate\Support\Facades\Route;

Route::middleware('can:manage,organization')->group(function () {
    Route::get('/projects/{project}/import', [TaskImportController::class, 'create'])->name('imports.create');
    Route::post('/projects/{project}/import', [TaskImportController::class, 'store'])->name('imports.store');
    Route::get('/projects/{project}/import/{importId}', [TaskImportController::class, 'show'])->whereNumber('importId')->name('imports.show');
    Route::put('/projects/{project}/import/{importId}', [TaskImportController::class, 'update'])->whereNumber('importId')->name('imports.update');
    Route::post('/projects/{project}/import/{importId}/confirm', [TaskImportController::class, 'confirm'])->whereNumber('importId')->name('imports.confirm');
});
