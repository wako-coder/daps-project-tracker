<?php

use App\Http\Controllers\Account\AccountController;
use Illuminate\Support\Facades\Route;

Route::delete('/profile', [AccountController::class, 'destroy'])->name('account.destroy');
