<?php

use App\Http\Controllers\Account\NotificationController;
use Illuminate\Support\Facades\Route;

/*
 * The signed-in user's notifications. Not inside an organization: they belong
 * to the person and cover every organization they are in. Required from
 * routes/web.php inside the `auth` group.
 */
Route::middleware('throttle:writes')->group(function () {
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('/notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
    Route::put('/notifications/preferences', [NotificationController::class, 'updatePreferences'])->name('notifications.preferences.update');
    Route::get('/notifications/{notification}/open', [NotificationController::class, 'open'])->whereUuid('notification')->name('notifications.open');
});
