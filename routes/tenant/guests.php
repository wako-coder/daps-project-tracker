<?php

use App\Http\Controllers\Projects\ProjectGuestController;
use Illuminate\Support\Facades\Route;

// Part of the plan feature "guests" (config/plans.php).
Route::middleware('plan:guests')->group(function () {
    Route::middleware('can:manage,organization')->group(function () {
        Route::get('/projects/{project}/guests', [ProjectGuestController::class, 'index'])->name('guests.index');
        Route::post('/projects/{project}/guests', [ProjectGuestController::class, 'store'])->middleware('throttle:invitations')->name('guests.store');
        Route::put('/projects/{project}/guests/{guestId}', [ProjectGuestController::class, 'update'])->whereNumber('guestId')->name('guests.update');
        Route::delete('/projects/{project}/guests/{guestId}', [ProjectGuestController::class, 'destroy'])->whereNumber('guestId')->name('guests.destroy');
        Route::delete('/projects/{project}/guest-invitations/{invitationId}', [ProjectGuestController::class, 'revoke'])->whereNumber('invitationId')->name('guests.revoke');
    });
});
