<?php

use App\Http\Controllers\Time\TimeController;
use Illuminate\Support\Facades\Route;

Route::get('/projects/{project}/time', [TimeController::class, 'project'])->name('time.project');
Route::get('/my-time', [TimeController::class, 'mine'])->name('time.mine');

Route::middleware('can:write,organization')->group(function () {
    Route::post('/projects/{project}/time', [TimeController::class, 'store'])->name('time.store');
    Route::delete('/projects/{project}/time/{entryId}', [TimeController::class, 'destroy'])->whereNumber('entryId')->name('time.destroy');
});

Route::middleware('can:manage,organization')->group(function () {
    Route::put('/members/{user}/rate', [TimeController::class, 'updateRate'])->name('members.rate');
});
