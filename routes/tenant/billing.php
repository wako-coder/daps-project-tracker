<?php

use App\Http\Controllers\Billing\BillingController;
use Illuminate\Support\Facades\Route;

// The plan and payments are the owner's business alone.
Route::middleware('can:own,organization')->group(function () {
    Route::get('/settings/billing', [BillingController::class, 'show'])->name('billing.show');
    Route::post('/settings/billing/request', [BillingController::class, 'request'])->name('billing.request');
    Route::get('/settings/billing/invoices/{invoice}', [BillingController::class, 'invoice'])->name('billing.invoice');
});
