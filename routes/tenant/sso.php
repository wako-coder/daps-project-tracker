<?php

use App\Http\Controllers\Organizations\SsoSettingsController;
use Illuminate\Support\Facades\Route;

// Part of the plan feature "sso" (config/plans.php). The owner only: it decides how everyone signs in.
Route::middleware(['plan:sso', 'can:own,organization'])->group(function () {
    Route::get('/settings/sso', [SsoSettingsController::class, 'show'])->name('sso.settings');
    Route::put('/settings/sso', [SsoSettingsController::class, 'save'])->name('sso.save');
    Route::post('/settings/sso/domains', [SsoSettingsController::class, 'addDomain'])->name('sso.domains.store');
    Route::post('/settings/sso/domains/{domainId}/verify', [SsoSettingsController::class, 'verifyDomain'])->whereNumber('domainId')->name('sso.domains.verify');
    Route::delete('/settings/sso/domains/{domainId}', [SsoSettingsController::class, 'removeDomain'])->whereNumber('domainId')->name('sso.domains.destroy');
});
