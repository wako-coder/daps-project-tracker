<?php

namespace App\Http\Controllers\Expenses;

use App\Actions\Expenses\ExpenseWorkflow;
use App\Http\Controllers\Controller;
use App\Models\Expense;
use App\Models\Organization;
use App\Support\Money;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * The buttons that move an expense along: submit, approve, reject, mark as
 * paid, correct. Each one only calls ExpenseWorkflow, which holds the rules.
 *
 * The routes let writers submit and managers do the rest. A rule the workflow
 * refuses (your own expense, no receipt, a status that changed since the page
 * was opened) comes back to the page as an error beside that expense.
 */
class ExpenseDecisionController extends Controller
{
    /** What a correction may be: an amount with an optional minus sign. */
    private const SIGNED_AMOUNT = '/^-?\d{1,12}(\.\d{1,2})?$/';

    public function submit(Request $request, Organization $organization, Expense $expense): RedirectResponse
    {
        // Only the person who entered it. Whether it can be submitted now is the workflow's question.
        abort_unless((int) $expense->created_by === (int) $request->user()->getKey(), 403);

        return $this->attempt($organization, $expense, __('Expense submitted for approval.'), fn () => ExpenseWorkflow::submit($expense, $request->user()));
    }

    public function approve(Request $request, Organization $organization, Expense $expense): RedirectResponse
    {
        return $this->attempt($organization, $expense, __('Expense approved.'), fn () => ExpenseWorkflow::approve($expense, $request->user()));
    }

    public function reject(Request $request, Organization $organization, Expense $expense): RedirectResponse
    {
        return $this->attempt($organization, $expense, __('Expense rejected.'), function () use ($request, $expense) {
            $data = $request->validate(
                ['rejection_reason' => ['required', 'string', 'max:500']],
                ['rejection_reason.required' => __('Say why the expense is rejected.')],
            );

            ExpenseWorkflow::reject($expense, $request->user(), $data['rejection_reason']);
        });
    }

    public function pay(Request $request, Organization $organization, Expense $expense): RedirectResponse
    {
        return $this->attempt($organization, $expense, __('Expense marked as paid.'), fn () => ExpenseWorkflow::markPaid($expense, $request->user()));
    }

    public function correct(Request $request, Organization $organization, Expense $expense): RedirectResponse
    {
        return $this->attempt($organization, $expense, __('Correction added.'), function () use ($request, $expense) {
            $data = $request->validate([
                'amount' => ['required', 'string', 'regex:'.self::SIGNED_AMOUNT],
                'reason' => ['required', 'string', 'max:2000'],
            ], [
                'amount.regex' => __('Enter the correction in birr, such as 250.00 or -250.00.'),
                'reason.required' => __('Give the reason for the correction.'),
            ]);

            $negative = str_starts_with($data['amount'], '-');
            $santim = Money::toSantim(ltrim($data['amount'], '-'));

            ExpenseWorkflow::correct($expense, $request->user(), $negative ? -$santim : $santim, $data['reason']);
        });
    }

    /**
     * Run one action and go back to where the button was pressed (the expense
     * page or a list). A refusal goes back the same way with its message, and
     * with the expense's id so a list can show it in the right row.
     */
    private function attempt(Organization $organization, Expense $expense, string $done, Closure $action): RedirectResponse
    {
        $back = redirect()->back(fallback: route('expenses.show', [$organization, $expense]));

        try {
            $action();
        } catch (ValidationException $e) {
            return $back->withErrors($e->errors())->withInput()->with('expense_error_id', $expense->getKey());
        }

        return $back->with('status', $done);
    }
}
