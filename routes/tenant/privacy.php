<?php

use App\Http\Controllers\Organizations\DataExportController;
use Illuminate\Support\Facades\Route;

// The owner can take a copy of everything the organization has entered.
Route::get('/settings/export', DataExportController::class)->middleware('can:own,organization')->name('organizations.export');
