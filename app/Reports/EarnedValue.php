<?php

namespace App\Reports;

use App\Enums\TaskStatus;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Support\Budget\BudgetFigures;
use App\Support\Money;
use Illuminate\Support\Collection;

/**
 * Earned value of one project, by the fixed method:
 *
 *  - a task's weight is its estimated cost;
 *  - its progress is 0% while to do, 50% while in progress, 100% when done;
 *  - planned value (PV) is the estimated cost of the tasks due on or before
 *    the "as of" date (tasks with no due date are left out of PV and listed);
 *  - earned value (EV) is the sum of estimated cost x progress;
 *  - actual cost (AC) is what BudgetFigures calls actual: approved and paid expenses.
 *
 * Everything is whole santim. Progress is counted in halves (0, 1 or 2), so
 * earned value is kept DOUBLED ($earnedHalves) and stays an exact integer;
 * halving and rounding happen only when a figure is shown.
 */
final class EarnedValue
{
    /**
     * @param  Collection<int, array{task: Task, estimate: int, halves: int, scheduled: bool, planned: bool}>  $tasks
     */
    private function __construct(
        public readonly Organization $organization,
        public readonly Project $project,
        public readonly string $asOf,
        public readonly int $budgetAtCompletion,
        public readonly int $plannedValue,
        public readonly int $earnedHalves,
        public readonly int $actualCost,
        public readonly Collection $tasks,
        public readonly string $date,
    ) {}

    /**
     * @param  string  $asOf  Y-m-d
     * @param  string  $date  the date of the report (Y-m-d)
     */
    public static function build(Organization $organization, Project $project, string $asOf, string $date): self
    {
        $tasks = $project->tasks()->orderBy('number')->get()->map(function (Task $task) use ($project, $asOf) {
            $task->setRelation('project', $project);
            $due = $task->due_date?->toDateString();

            return [
                'task' => $task,
                'estimate' => (int) $task->estimated_cost_santim,
                'halves' => self::halves($task->status),
                'scheduled' => $due !== null,
                'planned' => $due !== null && $due <= $asOf,
            ];
        })->toBase();

        return new self(
            organization: $organization,
            project: $project,
            asOf: $asOf,
            budgetAtCompletion: (int) $tasks->sum('estimate'),
            plannedValue: (int) $tasks->where('planned', true)->sum('estimate'),
            earnedHalves: (int) $tasks->sum(fn (array $row) => $row['estimate'] * $row['halves']),
            actualCost: BudgetFigures::forProject($project)->actual,
            tasks: $tasks,
            date: $date,
        );
    }

    /** Progress in halves: to do 0, in progress 1 (50%), done 2 (100%). */
    public static function halves(TaskStatus $status): int
    {
        return match ($status) {
            TaskStatus::Todo => 0,
            TaskStatus::InProgress => 1,
            TaskStatus::Done => 2,
        };
    }

    /** Half of a doubled amount, rounded to the nearest santim (a half goes away from zero). For display. */
    public static function half(int $doubled): int
    {
        return ($doubled < 0 ? -1 : 1) * intdiv(abs($doubled) + 1, 2);
    }

    public function earnedValue(): int
    {
        return self::half($this->earnedHalves);
    }

    /** EV - AC. */
    public function costVariance(): int
    {
        return self::half($this->earnedHalves - 2 * $this->actualCost);
    }

    /** EV - PV. */
    public function scheduleVariance(): int
    {
        return self::half($this->earnedHalves - 2 * $this->plannedValue);
    }

    /** EV / AC to two decimals; null (shown as "n/a") when nothing has been spent. */
    public function cpi(): ?string
    {
        return self::ratio($this->earnedHalves, 2 * $this->actualCost);
    }

    /** EV / PV to two decimals; null (shown as "n/a") when nothing was due yet. */
    public function spi(): ?string
    {
        return self::ratio($this->earnedHalves, 2 * $this->plannedValue);
    }

    /** $numerator / $denominator rounded to two decimals with whole-number arithmetic; null when dividing by zero. */
    public static function ratio(int $numerator, int $denominator): ?string
    {
        if ($denominator === 0) {
            return null;
        }

        $negative = ($numerator < 0) !== ($denominator < 0);
        $hundredths = intdiv(2 * abs($numerator) * 100 + abs($denominator), 2 * abs($denominator));

        return sprintf('%s%d.%02d', $negative && $hundredths > 0 ? '-' : '', intdiv($hundredths, 100), $hundredths % 100);
    }

    /** @return Collection<int, array{task: Task, estimate: int, halves: int, scheduled: bool, planned: bool}> */
    public function notScheduled(): Collection
    {
        return $this->tasks->where('scheduled', false)->values();
    }

    /**
     * The figures in the order they are shown, each with what it means in plain words.
     *
     * @return list<array{name: string, value: string, negative: bool, meaning: string}>
     */
    public function figures(): array
    {
        $money = fn (int $santim) => Money::format($santim);
        $index = fn (?string $ratio) => $ratio ?? __('n/a');

        return [
            ['name' => __('Planned value (PV)'), 'value' => $money($this->plannedValue), 'negative' => false, 'meaning' => __('The estimated cost of the tasks due on or before the as-of date.')],
            ['name' => __('Earned value (EV)'), 'value' => $money($this->earnedValue()), 'negative' => false, 'meaning' => __('The estimated cost of the work done so far: all of a done task, half of a task in progress.')],
            ['name' => __('Actual cost (AC)'), 'value' => $money($this->actualCost), 'negative' => false, 'meaning' => __('The approved and paid expenses of the project.')],
            ['name' => __('Cost variance (EV - AC)'), 'value' => $money($this->costVariance()), 'negative' => $this->costVariance() < 0, 'meaning' => __('Below zero means the work done has cost more than planned.')],
            ['name' => __('Schedule variance (EV - PV)'), 'value' => $money($this->scheduleVariance()), 'negative' => $this->scheduleVariance() < 0, 'meaning' => __('Below zero means less work is done than was due by the as-of date.')],
            ['name' => __('Cost performance index (CPI = EV ÷ AC)'), 'value' => $index($this->cpi()), 'negative' => $this->cpi() !== null && $this->cpi() < '1.00', 'meaning' => __('CPI below 1.00 means the work done has cost more than planned.')],
            ['name' => __('Schedule performance index (SPI = EV ÷ PV)'), 'value' => $index($this->spi()), 'negative' => $this->spi() !== null && $this->spi() < '1.00', 'meaning' => __('SPI below 1.00 means the project is behind its plan.')],
        ];
    }

    public function title(): string
    {
        return __('Earned value report');
    }

    public function fileName(string $extension): string
    {
        return 'earned-value-'.FileName::part($this->project->code).'-'.$this->asOf.'.'.$extension;
    }
}
