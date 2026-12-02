<?php

namespace App\Reports;

use App\Enums\ProjectStatus;
use App\Models\Organization;
use App\Models\Project;
use Illuminate\Support\Collection;

/**
 * One row per project of an organization, with the same totals the project
 * pages show (Project::withCostTotals), and a totals row.
 */
final class PortfolioSummary
{
    /**
     * @param  Collection<int, array{code: string, name: string, status: string, manager: ?string, budget: int, spent: int, pending: int, remaining: int, percent: int}>  $rows
     * @param  array{budget: int, spent: int, pending: int, remaining: int, percent: int}  $totals
     */
    private function __construct(
        public readonly Organization $organization,
        public readonly bool $includeArchived,
        public readonly Collection $rows,
        public readonly array $totals,
        public readonly string $date,
    ) {}

    public static function build(Organization $organization, bool $includeArchived, string $date): self
    {
        $rows = $organization->projects()
            ->withCostTotals()
            ->with('manager')
            ->when(! $includeArchived, fn ($projects) => $projects->where('status', '!=', ProjectStatus::Archived->value))
            ->orderBy('name')->orderBy('id')
            ->get()
            ->map(fn (Project $project) => [
                'code' => (string) $project->code,
                'name' => (string) $project->name,
                'status' => $project->status->label(),
                'manager' => $project->manager?->name,
                'budget' => (int) $project->budget_santim,
                'spent' => $project->spent(),
                'pending' => $project->pending(),
                'remaining' => (int) $project->budget_santim - $project->spent(),
                'percent' => self::percent($project->spent(), (int) $project->budget_santim),
            ])
            ->toBase();

        $budget = (int) $rows->sum('budget');
        $spent = (int) $rows->sum('spent');

        return new self($organization, $includeArchived, $rows, [
            'budget' => $budget,
            'spent' => $spent,
            'pending' => (int) $rows->sum('pending'),
            'remaining' => $budget - $spent,
            'percent' => self::percent($spent, $budget),
        ], $date);
    }

    /** Whole percent of a budget spent, rounded down: the rule of BudgetFigures::percentUsed(). */
    public static function percent(int $spent, int $budget): int
    {
        if ($budget <= 0) {
            return $spent > 0 ? 100 : 0;
        }

        return intdiv(max(0, $spent) * 100, $budget);
    }

    public function title(): string
    {
        return __('Portfolio summary');
    }

    public function fileName(string $extension): string
    {
        return 'portfolio-summary-'.$this->date.'.'.$extension;
    }

    public function writeTo(string $path): void
    {
        $sheet = Sheet::create($path, 'xlsx')->name($this->title());

        $sheet->heading([__('Code'), __('Project'), __('Status'), __('Manager'), __('Budget'), __('Spent'), __('Waiting for approval'), __('Remaining'), __('Percent used')]);

        foreach ($this->rows as $row) {
            $sheet->row([$row['code'], $row['name'], $row['status'], $row['manager'], $sheet->money($row['budget']), $sheet->money($row['spent']), $sheet->money($row['pending']), $sheet->money($row['remaining']), $sheet->number($row['percent'])]);
        }

        $sheet->row([__('Total'), '', '', '', $sheet->money($this->totals['budget']), $sheet->money($this->totals['spent']), $sheet->money($this->totals['pending']), $sheet->money($this->totals['remaining']), $sheet->number($this->totals['percent'])], bold: true);
        $sheet->close();
    }
}
