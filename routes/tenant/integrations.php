<?php

use App\Http\Controllers\Integrations\IntegrationController;
use Illuminate\Support\Facades\Route;

// Access tokens and webhooks reach the organization's data from outside: managers only.
Route::middleware('can:manage,organization')->prefix('/settings/integrations')->group(function () {
    Route::get('/', [IntegrationController::class, 'show'])->name('integrations.show');
    Route::post('/tokens', [IntegrationController::class, 'storeToken'])->name('integrations.tokens.store');
    Route::delete('/tokens/{tokenId}', [IntegrationController::class, 'revokeToken'])->whereNumber('tokenId')->name('integrations.tokens.revoke');
    Route::post('/webhooks', [IntegrationController::class, 'storeWebhook'])->name('integrations.webhooks.store');
    Route::post('/webhooks/{endpointId}/toggle', [IntegrationController::class, 'toggleWebhook'])->whereNumber('endpointId')->name('integrations.webhooks.toggle');
    Route::post('/webhooks/{endpointId}/ping', [IntegrationController::class, 'pingWebhook'])->whereNumber('endpointId')->name('integrations.webhooks.ping');
    Route::delete('/webhooks/{endpointId}', [IntegrationController::class, 'destroyWebhook'])->whereNumber('endpointId')->name('integrations.webhooks.destroy');
});
