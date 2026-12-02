<?php

namespace App\Enums;

enum ExpenseStatus: string
{
    case Draft = 'draft';
    case Submitted = 'submitted';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Paid = 'paid';

    public function label(): string
    {
        return match ($this) {
            self::Draft => __('Draft'),
            self::Submitted => __('Waiting for approval'),
            self::Approved => __('Approved'),
            self::Rejected => __('Rejected'),
            self::Paid => __('Paid'),
        };
    }

    /** Approved and paid expenses are money really spent: they count against the budget. */
    public function countsAsSpent(): bool
    {
        return in_array($this, [self::Approved, self::Paid], true);
    }

    /** While a draft or rejected, the person who entered it can still change it. */
    public function isEditable(): bool
    {
        return in_array($this, [self::Draft, self::Rejected], true);
    }

    /** @return list<string> */
    public static function spentValues(): array
    {
        return [self::Approved->value, self::Paid->value];
    }
}
