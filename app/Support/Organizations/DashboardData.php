<?php

namespace App\Support\Organizations;

use App\Enums\ExpenseStatus;
use App\Enums\ProjectStatus;
use App\Enums\TaskStatus;
use App\Models\Expense;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Support\Budget\BudgetBar;
use App\Support\Budget\BudgetFigures;
use App\Support\Tasks\TaskList;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Everything the organization dashboard shows, read with a fixed number of
 * queries however many projects there are. Archived projects never count:
 * not their budgets, not their expenses, not their tasks.
 */
final class DashboardData
{
    public const TOP_PROJECTS = 10;

    public const LIST_LIMIT = 10;

    public const OLDEST_WAITING = 5;

    public const MONTHS = 6;

    public function __construct(private readonly Organization $organization, private readonly User $user) {}

    /** Limits a Project query to the projects that count. */
    public static function open(Builder $projects): Builder
    {
        return $projects->where('status', '!=', ProjectStatus::Archived->value)->whereNull('archived_at');
    }

    /**
     * Every non-archived project with its money totals, in ONE query, ordered
     * by percent of budget used (highest first).
     *
     * @return Collection<int, Project>
     */
    public function projects(): Collection
    {
        return self::open($this->organization->projects()->getQuery())
            ->withCostTotals()
            ->withSum(['tasks as open_santim' => fn (Builder $tasks) => $tasks->where('status', '!=', TaskStatus::Done->value)], 'estimated_cost_santim')
            ->get()
            ->sort(fn (Project $a, Project $b) => [self::percentUsed($b), $b->spent(), $a->name, $a->id] <=> [self::percentUsed($a), $a->spent(), $b->name, $b->id])
            ->values();
    }

    /** Percent of the budget spent, not capped; the same rule as BudgetFigures::percentUsed(). */
    public static function percentUsed(Project $project): int
    {
        return BudgetBar::percentOf($project->spent(), (int) $project->budget_santim);
    }

    /** Spent plus the estimates of the tasks not yet done; the same rule as BudgetFigures::forecast(). */
    public static function forecast(Project $project): int
    {
        return $project->spent() + (int) $project->open_santim;
    }

    /**
     * @param  Collection<int, Project>  $projects
     * @return array{budget: int, spent: int, pending: int, remaining: int, active: int, projects: int}
     */
    public function totals(Collection $projects): array
    {
        $budget = (int) $projects->sum('budget_santim');
        $spent = (int) $projects->sum(fn (Project $project) => $project->spent());

        return [
            'budget' => $budget,
            'spent' => $spent,
            'pending' => (int) $projects->sum(fn (Project $project) => $project->pending()),
            'remaining' => $budget - $spent,
            'active' => $projects->where('status', ProjectStatus::Active)->count(),
            'projects' => $projects->count(),
        ];
    }

    /** Expenses of this organization in projects that count. */
    private function expenses(): Builder
    {
        return Expense::query()
            ->where('expenses.organization_id', $this->organization->getKey())
            ->whereHas('project', fn (Builder $project) => self::open($project));
    }

    /**
     * For managers: what is waiting for their decision.
     *
     * @return array{count: int, total: int, oldest: Collection<int, Expense>}
     */
    public function waitingForApproval(): array
    {
        $summary = $this->expenses()->where('status', ExpenseStatus::Submitted->value)
            ->toBase()
            ->selectRaw('count(*) as count, coalesce(sum(amount_santim), 0) as total')
            ->first();

        return [
            'count' => (int) $summary->count,
            'total' => (int) $summary->total,
            'oldest' => $summary->count > 0
                ? $this->expenses()->where('status', ExpenseStatus::Submitted->value)
                    ->with(['project', 'submitter'])
                    ->orderByRaw('submitted_at ASC NULLS LAST')->orderBy('id')
                    ->limit(self::OLDEST_WAITING)->get()
                : new Collection,
        ];
    }

    /**
     * For everyone else: their own expenses that are waiting or were rejected.
     *
     * @return Collection<int, Expense>
     */
    public function myExpenses(): Collection
    {
        return $this->expenses()
            ->where('created_by', $this->user->getKey())
            ->whereIn('status', [ExpenseStatus::Submitted->value, ExpenseStatus::Rejected->value])
            ->with('project')
            ->orderByDesc('updated_at')->orderByDesc('id')
            ->limit(self::LIST_LIMIT)->get();
    }

    /**
     * The signed-in user's open tasks that are overdue or due within 7 days.
     *
     * @return Collection<int, Task>
     */
    public function myTasks(): Collection
    {
        return Task::query()
            ->where('tasks.organization_id', $this->organization->getKey())
            ->where('assignee_id', $this->user->getKey())
            ->where('status', '!=', TaskStatus::Done->value)
            ->whereDate('due_date', '<=', TaskList::today()->addDays(7)->toDateString())
            ->whereHas('project', fn (Builder $project) => self::open($project))
            ->with('project')
            ->orderBy('due_date')->orderBy('id')
            ->limit(self::LIST_LIMIT)->get();
    }

    /**
     * Approved and paid expenses per calendar month of spent_on, for the last
     * six months including this one. spent_on is a plain date, so the only
     * time-zone question is which month "this month" is: the organization's.
     *
     * @return list<array{month: string, label: string, amount: int}>
     */
    public function spendingByMonth(): array
    {
        $first = Carbon::now($this->organization->timezone ?: config('app.timezone'))->startOfMonth()->subMonthsNoOverflow(self::MONTHS - 1);

        $sums = $this->expenses()->spent()
            ->where('spent_on', '>=', $first->toDateString())
            ->where('spent_on', '<', $first->copy()->addMonthsNoOverflow(self::MONTHS)->toDateString())
            ->toBase()
            ->selectRaw("to_char(spent_on, 'YYYY-MM') as month, sum(amount_santim) as amount")
            ->groupByRaw("to_char(spent_on, 'YYYY-MM')")
            ->pluck('amount', 'month');

        $months = [];

        for ($i = 0; $i < self::MONTHS; $i++) {
            $month = $first->copy()->addMonthsNoOverflow($i);

            $months[] = [
                'month' => $month->format('Y-m'),
                'label' => $month->translatedFormat('M Y'),
                'amount' => (int) ($sums[$month->format('Y-m')] ?? 0),
            ];
        }

        return $months;
    }
}
