<?php

namespace App\Support\Budget;

use App\Enums\ExpenseStatus;
use App\Enums\TaskStatus;
use App\Models\Project;
use Illuminate\Support\Facades\DB;

/**
 * The money figures of one project, all in santim.
 *
 *   budget     the current approved budget
 *   planned    estimated cost of every task
 *   actual     approved and paid expenses (corrections included): money really spent
 *   pending    expenses waiting for approval
 *   remaining  budget - actual
 *   forecast   actual + estimated cost of the tasks not yet done
 */
final class BudgetFigures
{
    /** @param  list<array{category_id: int, category: string, budget: int, actual: int, pending: int, remaining: int}>  $categories */
    private function __construct(
        public readonly int $budget,
        public readonly int $planned,
        public readonly int $actual,
        public readonly int $pending,
        public readonly int $openTasks,
        public readonly array $categories,
    ) {}

    public static function forProject(Project $project): self
    {
        $tasks = DB::table('tasks')->where('project_id', $project->getKey())
            ->selectRaw('coalesce(sum(estimated_cost_santim), 0) as planned')
            ->selectRaw('coalesce(sum(estimated_cost_santim) filter (where status <> ?), 0) as open', [TaskStatus::Done->value])
            ->first();

        $spent = DB::table('expenses')->where('project_id', $project->getKey())
            ->whereIn('status', [...ExpenseStatus::spentValues(), ExpenseStatus::Submitted->value])
            ->groupBy('budget_category_id')
            ->selectRaw('budget_category_id')
            ->selectRaw('coalesce(sum(amount_santim) filter (where status in (?, ?)), 0) as actual', ExpenseStatus::spentValues())
            ->selectRaw('coalesce(sum(amount_santim) filter (where status = ?), 0) as pending', [ExpenseStatus::Submitted->value])
            ->get()->keyBy('budget_category_id');

        $lines = DB::table('budget_lines')->where('project_id', $project->getKey())->pluck('amount_santim', 'budget_category_id');

        $names = DB::table('budget_categories')->where('organization_id', $project->organization_id)
            ->whereIn('id', $lines->keys()->merge($spent->keys())->unique()->all())
            ->orderBy('position')->orderBy('id')->pluck('name', 'id');

        $categories = [];

        foreach ($names as $id => $name) {
            $budget = (int) ($lines[$id] ?? 0);
            $actual = (int) ($spent[$id]->actual ?? 0);

            $categories[] = [
                'category_id' => (int) $id,
                'category' => $name,
                'budget' => $budget,
                'actual' => $actual,
                'pending' => (int) ($spent[$id]->pending ?? 0),
                'remaining' => $budget - $actual,
            ];
        }

        return new self(
            budget: (int) $project->budget_santim,
            planned: (int) $tasks->planned,
            actual: (int) $spent->sum('actual'),
            pending: (int) $spent->sum('pending'),
            openTasks: (int) $tasks->open,
            categories: $categories,
        );
    }

    public function remaining(): int
    {
        return $this->budget - $this->actual;
    }

    public function forecast(): int
    {
        return $this->actual + $this->openTasks;
    }

    /** Whole percent of the budget spent, rounded down; 100 or more means the budget is used up. */
    public function percentUsed(): int
    {
        if ($this->budget <= 0) {
            return $this->actual > 0 ? 100 : 0;
        }

        return intdiv(max(0, $this->actual) * 100, $this->budget);
    }

    public function isOverspent(): bool
    {
        return $this->actual > $this->budget;
    }
}
