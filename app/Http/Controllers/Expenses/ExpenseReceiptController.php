<?php

namespace App\Http\Controllers\Expenses;

use App\Http\Controllers\Collaboration\AttachmentController;
use App\Http\Controllers\Controller;
use App\Models\Expense;
use App\Models\Organization;
use App\Support\Collaboration\AttachmentStore;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Adding a receipt to an expense. Downloading and deleting one go through the
 * attachment routes (AttachmentController), which know a receipt from a task file.
 */
class ExpenseReceiptController extends Controller
{
    public function store(Request $request, Organization $organization, Expense $expense): RedirectResponse
    {
        // The person who entered the expense, while it can still be edited.
        Gate::authorize('update', $expense);

        $request->validate(['file' => ['required', ...AttachmentStore::rules()]]);

        DB::transaction(function () use ($request, $expense) {
            // Not if it was submitted a moment ago from another tab.
            abort_unless(Expense::whereKey($expense->getKey())->lockForUpdate()->firstOrFail()->status->isEditable(), 403);

            AttachmentStore::put($expense, $request->file('file'), $request->user());
        });

        return redirect()->to(route('expenses.show', [$organization, $expense]).'#receipts')->with('status', __('Receipt attached.'));
    }
}
