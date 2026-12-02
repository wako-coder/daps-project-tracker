<?php

use App\Http\Controllers\Tasks\CustomFieldController;
use Illuminate\Support\Facades\Route;

Route::get('/projects/{project}/fields', [CustomFieldController::class, 'index'])->name('custom-fields.index');

Route::middleware('can:manage,organization')->group(function () {
    Route::post('/projects/{project}/fields', [CustomFieldController::class, 'store'])->name('custom-fields.store');
    Route::put('/projects/{project}/fields/{fieldId}', [CustomFieldController::class, 'update'])->whereNumber('fieldId')->name('custom-fields.update');
    Route::post('/projects/{project}/fields/{fieldId}/move', [CustomFieldController::class, 'move'])->whereNumber('fieldId')->name('custom-fields.move');
    Route::delete('/projects/{project}/fields/{fieldId}', [CustomFieldController::class, 'destroy'])->whereNumber('fieldId')->name('custom-fields.destroy');
});
