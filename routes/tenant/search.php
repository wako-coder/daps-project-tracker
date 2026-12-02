<?php

use App\Http\Controllers\Tasks\SavedFilterController;
use App\Http\Controllers\Tasks\SearchController;
use Illuminate\Support\Facades\Route;

// Required inside the /orgs/{organization} group of routes/web.php.

// Every member, viewers included.
Route::get('/search', SearchController::class)->name('search.index');

// Everyone except viewers. {savedFilter} resolves through $organization->savedFilters().
Route::middleware('can:write,organization')->group(function () {
    Route::post('/projects/{project}/saved-filters', [SavedFilterController::class, 'store'])->name('saved-filters.store');
    Route::delete('/saved-filters/{savedFilter}', [SavedFilterController::class, 'destroy'])->name('saved-filters.destroy');
});
