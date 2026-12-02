<?php

namespace App\Policies;

use App\Models\Expense;
use App\Models\User;

/**
 * What depends on the expense itself. The role part (a writer enters expenses,
 * a manager decides them) is checked by the route middleware
 * can:write,organization and can:manage,organization.
 */
class ExpensePolicy
{
    /**
     * Edit, delete, submit, and add or remove receipts: only the person who
     * entered the expense, and only while it is a draft or rejected.
     */
    public function update(User $user, Expense $expense): bool
    {
        return (int) $expense->created_by === (int) $user->getKey()
            && $expense->status->isEditable()
            && ! $expense->isCorrection();
    }
}
