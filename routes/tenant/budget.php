<?php

use App\Http\Controllers\Budget\BudgetCategoryController;
use App\Http\Controllers\Budget\BudgetController;
use Illuminate\Support\Facades\Route;

// Budget categories and a project's budget by category. Required inside the
// /orgs/{organization} group: {project} and {budgetCategory} resolve through
// the organization.

// The owner and admins: the categories, and revising a budget.
Route::middleware('can:manage,organization')->group(function () {
    Route::get('/settings/budget-categories', [BudgetCategoryController::class, 'index'])->name('budget-categories.index');
    Route::post('/settings/budget-categories', [BudgetCategoryController::class, 'store'])->name('budget-categories.store');
    Route::put('/settings/budget-categories/{budgetCategory}', [BudgetCategoryController::class, 'update'])->name('budget-categories.update');
    Route::post('/settings/budget-categories/{budgetCategory}/archive', [BudgetCategoryController::class, 'archive'])->name('budget-categories.archive');
    Route::post('/settings/budget-categories/{budgetCategory}/unarchive', [BudgetCategoryController::class, 'unarchive'])->name('budget-categories.unarchive');

    Route::get('/projects/{project}/budget/edit', [BudgetController::class, 'edit'])->name('budget.edit');
    Route::post('/projects/{project}/budget', [BudgetController::class, 'revise'])->name('budget.revise');
});

// Every member, viewers included: read.
Route::get('/projects/{project}/budget', [BudgetController::class, 'show'])->name('budget.show');
Route::get('/projects/{project}/budget/history', [BudgetController::class, 'history'])->name('budget.history');
