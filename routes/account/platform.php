<?php

use App\Http\Controllers\Platform\PlatformController;
use Illuminate\Support\Facades\Route;

/*
 * The service's own staff pages. Not inside an organization: staff are not
 * members of the organizations they look after. `platform` (EnsurePlatformAdmin)
 * answers 404 to everyone else.
 */
Route::prefix('/admin')->middleware(['verified', 'platform', 'throttle:writes'])->group(function () {
    Route::get('/', [PlatformController::class, 'organizations'])->name('platform.organizations');
    Route::get('/payments', [PlatformController::class, 'payments'])->name('platform.payments');
    Route::post('/payments/{paymentId}/confirm', [PlatformController::class, 'confirmPayment'])->whereNumber('paymentId')->name('platform.payments.confirm');
    Route::post('/organizations/{organization}/suspend', [PlatformController::class, 'suspend'])->withTrashed()->name('platform.organizations.suspend');
    Route::post('/organizations/{organization}/restore', [PlatformController::class, 'restore'])->withTrashed()->name('platform.organizations.restore');
});
