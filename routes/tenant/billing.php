<?php

use App\Http\Controllers\Billing\BillingController;
use App\Http\Controllers\Billing\ChapaController;
use Illuminate\Support\Facades\Route;

// The plan and payments are the owner's business alone.
Route::middleware('can:own,organization')->group(function () {
    Route::get('/settings/billing', [BillingController::class, 'show'])->name('billing.show');
    Route::post('/settings/billing/request', [BillingController::class, 'request'])->name('billing.request');
    Route::post('/settings/billing/chapa', [ChapaController::class, 'start'])->middleware('throttle:10,1')->name('billing.chapa.start');
    Route::get('/settings/billing/chapa/return', [ChapaController::class, 'return'])->name('billing.chapa.return');
    Route::get('/settings/billing/invoices/{invoice}', [BillingController::class, 'invoice'])->name('billing.invoice');
});
