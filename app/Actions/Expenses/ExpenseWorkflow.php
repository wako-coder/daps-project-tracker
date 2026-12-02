<?php

namespace App\Actions\Expenses;

use App\Enums\ExpenseStatus;
use App\Models\Expense;
use App\Models\Organization;
use App\Models\Project;
use App\Models\User;
use App\Support\Audit;
use App\Support\Budget\BudgetAlerts;
use App\Support\Notifications\Notifier;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Every change of an expense's status.
 *
 *   draft --submit--> submitted --approve--> approved --mark paid--> paid
 *                        |
 *                        +--reject (with a reason)--> rejected --edit, submit again--> submitted
 *
 * Rules:
 *  - only approved and paid expenses count as money spent;
 *  - an approved expense is never edited: a mistake is put right with a
 *    correction, a separate entry that adds to or takes from it;
 *  - nobody approves their own expense, unless they are the only person who
 *    can approve at all, and then the audit log says so.
 *
 * Callers check that the user may do the thing in this organization (a writer
 * for submit, a manager for the rest); these methods check the expense itself.
 */
final class ExpenseWorkflow
{
    public static function submit(Expense $expense, User $by): Expense
    {
        return self::change($expense, function (Expense $expense, Project $project) use ($by) {
            self::mustBe($expense, [ExpenseStatus::Draft, ExpenseStatus::Rejected], __('Only a draft or a rejected expense can be submitted.'));

            $limit = (int) Organization::whereKey($expense->organization_id)->value('receipt_required_above_santim');

            if ($expense->amount_santim > $limit && ! $expense->attachments()->exists()) {
                throw ValidationException::withMessages(['receipt' => __('Attach a receipt: this expense is above the amount that needs one.')]);
            }

            $expense->forceFill([
                'status' => ExpenseStatus::Submitted, 'submitted_by' => $by->getKey(), 'submitted_at' => now(),
                'decided_by' => null, 'decided_at' => null, 'rejection_reason' => null,
            ])->save();

            Audit::record($expense->organization_id, 'expense.submitted', $expense, ['amount_santim' => $expense->amount_santim], self::label($expense), $project->getKey());
            Notifier::expenseSubmitted($expense, $by);
        });
    }

    public static function approve(Expense $expense, User $by): Expense
    {
        return self::change($expense, function (Expense $expense, Project $project) use ($by) {
            self::mustBe($expense, [ExpenseStatus::Submitted], __('Only an expense waiting for approval can be approved.'));

            $own = (int) $expense->submitted_by === (int) $by->getKey();
            $onlyApprover = $own && Organization::findOrFail($expense->organization_id)->managerCount() === 1;

            if ($own && ! $onlyApprover) {
                throw ValidationException::withMessages(['expense' => __('You cannot approve your own expense. Ask another admin.')]);
            }

            $expense->forceFill(['status' => ExpenseStatus::Approved, 'decided_by' => $by->getKey(), 'decided_at' => now()])->save();

            Audit::record($expense->organization_id, 'expense.approved', $expense, array_filter([
                'amount_santim' => $expense->amount_santim,
                'self_approved' => $onlyApprover ?: null,
            ]), self::label($expense), $project->getKey());

            Notifier::expenseDecided($expense, $by);
            BudgetAlerts::check($project);
        });
    }

    public static function reject(Expense $expense, User $by, string $reason): Expense
    {
        return self::change($expense, function (Expense $expense, Project $project) use ($by, $reason) {
            self::mustBe($expense, [ExpenseStatus::Submitted], __('Only an expense waiting for approval can be rejected.'));

            if (trim($reason) === '') {
                throw ValidationException::withMessages(['rejection_reason' => __('Say why the expense is rejected.')]);
            }

            $expense->forceFill([
                'status' => ExpenseStatus::Rejected, 'decided_by' => $by->getKey(), 'decided_at' => now(),
                'rejection_reason' => mb_substr(trim($reason), 0, 500),
            ])->save();

            Audit::record($expense->organization_id, 'expense.rejected', $expense, ['reason' => $expense->rejection_reason], self::label($expense), $project->getKey());
            Notifier::expenseDecided($expense, $by);
        });
    }

    public static function markPaid(Expense $expense, User $by): Expense
    {
        return self::change($expense, function (Expense $expense, Project $project) {
            self::mustBe($expense, [ExpenseStatus::Approved], __('Only an approved expense can be marked as paid.'));

            if ($expense->isCorrection()) {
                throw ValidationException::withMessages(['expense' => __('A correction is not paid on its own.')]);
            }

            $expense->forceFill(['status' => ExpenseStatus::Paid, 'paid_at' => now()])->save();

            Audit::record($expense->organization_id, 'expense.paid', $expense, [], self::label($expense), $project->getKey());
        });
    }

    /**
     * Put right an approved or paid expense by adding a correction of
     * $amountSantim (negative to reduce it). The expense and its corrections
     * together may not go below zero. Returns the correction.
     */
    public static function correct(Expense $expense, User $by, int $amountSantim, string $reason): Expense
    {
        $correction = null;

        self::change($expense, function (Expense $expense, Project $project) use ($by, $amountSantim, $reason, &$correction) {
            self::mustBe($expense, [ExpenseStatus::Approved, ExpenseStatus::Paid], __('Only an approved or paid expense can be corrected.'));

            if ($expense->isCorrection()) {
                throw ValidationException::withMessages(['expense' => __('Correct the original expense, not a correction.')]);
            }

            if ($amountSantim === 0 || trim($reason) === '') {
                throw ValidationException::withMessages(['amount' => __('Give the amount of the correction and the reason for it.')]);
            }

            if ($expense->amount_santim + (int) $expense->corrections()->sum('amount_santim') + $amountSantim < 0) {
                throw ValidationException::withMessages(['amount' => __('A correction cannot take away more than the expense itself.')]);
            }

            $correction = new Expense([
                'task_id' => $expense->task_id, 'budget_category_id' => $expense->budget_category_id,
                'amount_santim' => $amountSantim, 'spent_on' => today(), 'vendor' => $expense->vendor,
                'reference_no' => $expense->reference_no, 'description' => mb_substr(trim($reason), 0, 2000),
            ]);
            $correction->forceFill([
                'organization_id' => $expense->organization_id, 'project_id' => $expense->project_id,
                'corrects_id' => $expense->getKey(), 'status' => ExpenseStatus::Approved, 'created_by' => $by->getKey(),
                'submitted_by' => $by->getKey(), 'submitted_at' => now(), 'decided_by' => $by->getKey(), 'decided_at' => now(),
            ])->save();

            Audit::record($expense->organization_id, 'expense.corrected', $expense, ['amount_santim' => $amountSantim, 'reason' => $correction->description], self::label($expense), $project->getKey());
            BudgetAlerts::check($project);
        });

        return $correction;
    }

    /**
     * Run one status change with the project and the expense both locked, so
     * two people acting on the same expense (or two approvals pushing one
     * project over its budget) are handled one after the other.
     */
    private static function change(Expense $expense, Closure $work): Expense
    {
        return DB::transaction(function () use ($expense, $work) {
            $project = Project::whereKey($expense->project_id)->lockForUpdate()->firstOrFail();
            $locked = Expense::whereKey($expense->getKey())->lockForUpdate()->firstOrFail();

            $work($locked, $project);

            $expense->setRawAttributes($locked->getAttributes(), true);

            return $expense;
        });
    }

    /** @param  list<ExpenseStatus>  $allowed */
    private static function mustBe(Expense $expense, array $allowed, string $message): void
    {
        if (! in_array($expense->status, $allowed, true)) {
            throw ValidationException::withMessages(['expense' => $message]);
        }
    }

    private static function label(Expense $expense): string
    {
        return trim(($expense->vendor ?? '').' #'.$expense->getKey());
    }
}
