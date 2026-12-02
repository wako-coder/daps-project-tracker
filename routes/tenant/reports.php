<?php

use App\Http\Controllers\Reports\ReportController;
use App\Http\Controllers\Reports\ReportExportController;
use Illuminate\Support\Facades\Route;

// Reports. Required inside the /orgs/{organization} group. Reports are
// read-only, so every member may view and export them, viewers included.
// {reportExport} resolves through the organization.

Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');

// Asking for a background export makes a file, so it is a POST, but it changes nothing in the organization's data.
Route::post('/reports/exports', [ReportExportController::class, 'store'])->middleware('throttle:20,1')->name('reports.exports.store');
Route::get('/reports/exports/{reportExport}', [ReportExportController::class, 'download'])->name('reports.exports.download');

// ?format=pdf|xlsx downloads the file instead of showing the report.
Route::get('/reports/{type}', [ReportController::class, 'show'])
    ->whereIn('type', array_keys(ReportController::FORMATS))
    ->name('reports.show');
