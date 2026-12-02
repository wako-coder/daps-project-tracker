<?php

use App\Http\Controllers\Account\ConnectionsController;
use Illuminate\Support\Facades\Route;

// The signed-in person's Telegram link and calendar feed (shown on the profile page).
Route::post('/profile/telegram', [ConnectionsController::class, 'connectTelegram'])->name('profile.telegram.connect');
Route::delete('/profile/telegram', [ConnectionsController::class, 'disconnectTelegram'])->name('profile.telegram.disconnect');
Route::post('/profile/calendar', [ConnectionsController::class, 'resetCalendar'])->name('profile.calendar.reset');
Route::delete('/profile/calendar', [ConnectionsController::class, 'stopCalendar'])->name('profile.calendar.stop');
