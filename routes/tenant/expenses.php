<?php

use App\Http\Controllers\Expenses\ExpenseController;
use App\Http\Controllers\Expenses\ExpenseDecisionController;
use App\Http\Controllers\Expenses\ExpenseReceiptController;
use Illuminate\Support\Facades\Route;

/*
 * The expenses module. Required inside the /orgs/{organization} group of
 * routes/web.php. {expense} resolves through $organization->expenses(), or
 * through $project->expenses() where the URL also has a {project}, so an
 * expense of another organization or project is a 404.
 */

// Every member, viewers included: read.
Route::get('/expenses', [ExpenseController::class, 'index'])->name('expenses.index');
Route::get('/expenses/{expense}', [ExpenseController::class, 'show'])->name('expenses.show');
Route::get('/projects/{project}/expenses', [ExpenseController::class, 'project'])->name('expenses.project');

// Everyone except viewers: enter expenses. Editing, deleting, receipts and
// submitting are for the person who entered the expense (ExpensePolicy).
Route::middleware('can:write,organization')->group(function () {
    Route::get('/projects/{project}/expenses/create', [ExpenseController::class, 'create'])->name('expenses.create');
    Route::post('/projects/{project}/expenses', [ExpenseController::class, 'store'])->name('expenses.store');
    Route::get('/projects/{project}/expenses/{expense}/edit', [ExpenseController::class, 'edit'])->name('expenses.edit');
    Route::put('/expenses/{expense}', [ExpenseController::class, 'update'])->name('expenses.update');
    Route::delete('/expenses/{expense}', [ExpenseController::class, 'destroy'])->name('expenses.destroy');

    Route::post('/expenses/{expense}/receipts', [ExpenseReceiptController::class, 'store'])->middleware('throttle:20,1')->name('expenses.receipts.store');
    Route::post('/expenses/{expense}/submit', [ExpenseDecisionController::class, 'submit'])->name('expenses.submit');
});

// The owner and admins: decide. The rules themselves are in ExpenseWorkflow.
Route::middleware('can:manage,organization')->group(function () {
    Route::post('/expenses/{expense}/approve', [ExpenseDecisionController::class, 'approve'])->name('expenses.approve');
    Route::post('/expenses/{expense}/reject', [ExpenseDecisionController::class, 'reject'])->name('expenses.reject');
    Route::post('/expenses/{expense}/pay', [ExpenseDecisionController::class, 'pay'])->name('expenses.pay');
    Route::post('/expenses/{expense}/corrections', [ExpenseDecisionController::class, 'correct'])->name('expenses.correct');
});
