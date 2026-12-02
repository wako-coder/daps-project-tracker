<?php

use App\Http\Controllers\Projects\DocumentController;
use Illuminate\Support\Facades\Route;

// Part of the plan feature "documents" (config/plans.php).
Route::middleware('plan:documents')->group(function () {
    Route::get('/projects/{project}/docs', [DocumentController::class, 'index'])->name('documents.index');

    Route::middleware('can:write,organization')->group(function () {
        Route::get('/projects/{project}/docs/new', [DocumentController::class, 'create'])->name('documents.create');
        Route::post('/projects/{project}/docs', [DocumentController::class, 'store'])->name('documents.store');
        Route::get('/projects/{project}/docs/{documentId}/edit', [DocumentController::class, 'edit'])->whereNumber('documentId')->name('documents.edit');
        Route::put('/projects/{project}/docs/{documentId}', [DocumentController::class, 'update'])->whereNumber('documentId')->name('documents.update');
        Route::delete('/projects/{project}/docs/{documentId}', [DocumentController::class, 'destroy'])->whereNumber('documentId')->name('documents.destroy');
        Route::post('/projects/{project}/docs/{documentId}/history/{version}', [DocumentController::class, 'restore'])->whereNumber(['documentId', 'version'])->name('documents.restore');
    });

    Route::get('/projects/{project}/docs/{documentId}', [DocumentController::class, 'show'])->whereNumber('documentId')->name('documents.show');
    Route::get('/projects/{project}/docs/{documentId}/history', [DocumentController::class, 'history'])->whereNumber('documentId')->name('documents.history');
    Route::get('/projects/{project}/docs/{documentId}/history/{version}', [DocumentController::class, 'revision'])->whereNumber(['documentId', 'version'])->name('documents.revision');
});
