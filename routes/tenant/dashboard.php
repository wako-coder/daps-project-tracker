<?php

use App\Http\Controllers\Organizations\DashboardController;
use Illuminate\Support\Facades\Route;

/*
 * Dashboard module. Required inside the /orgs/{organization} group of
 * routes/web.php. Readable by every member, viewers included.
 */
Route::get('/dashboard', DashboardController::class)->name('dashboard.show');
