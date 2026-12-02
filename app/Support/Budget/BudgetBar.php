<?php

namespace App\Support\Budget;

/**
 * The numbers behind a budget bar: spent and waiting-for-approval money as two
 * segments of the budget. Together the segments never exceed the bar's width.
 */
final class BudgetBar
{
    /** Whole percent of the budget spent, rounded down and NOT capped (130 means 30% over). */
    public readonly int $percent;

    /** Whole percent of the budget waiting for approval, rounded down, not capped. */
    public readonly int $pendingPercent;

    /** Width of the spent segment, 0 to 100. */
    public readonly int $spentWidth;

    /** Width of the pending segment; spentWidth + pendingWidth is at most 100. */
    public readonly int $pendingWidth;

    /** More money spent than the budget holds. */
    public readonly bool $overspent;

    public function __construct(public readonly int $budget, public readonly int $spent, public readonly int $pending)
    {
        $this->percent = self::percentOf($spent, $budget);
        $this->pendingPercent = self::percentOf($pending, $budget);
        $this->spentWidth = min(100, $this->percent);
        $this->pendingWidth = min(100 - $this->spentWidth, $this->pendingPercent);
        $this->overspent = $spent > $budget;
    }

    /** Same rule as BudgetFigures::percentUsed(): with no budget, any amount counts as all of it. */
    public static function percentOf(int $amount, int $budget): int
    {
        if ($amount <= 0) {
            return 0;
        }

        return $budget <= 0 ? 100 : intdiv($amount * 100, $budget);
    }
}
