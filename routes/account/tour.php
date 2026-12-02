<?php

use App\Http\Controllers\Account\TourController;
use Illuminate\Support\Facades\Route;

Route::post('/tour/done', [TourController::class, 'done'])->name('tour.done');
Route::post('/tour/restart', [TourController::class, 'restart'])->name('tour.restart');
