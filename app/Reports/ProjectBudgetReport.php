<?php

namespace App\Reports;

use App\Models\Expense;
use App\Models\Organization;
use App\Models\Project;
use App\Support\Budget\BudgetFigures;
use Illuminate\Support\Collection;

/**
 * One project's budget report: the figures, the budget by category against
 * the baseline, and every expense that counts as spent. The screen, the PDF
 * and the Excel file are all made from one of these, so they show the same numbers.
 */
final class ProjectBudgetReport
{
    /**
     * @param  list<array{category: string, baseline: int, budget: int, actual: int, pending: int, remaining: int}>  $categories
     * @param  Collection<int, Expense>  $expenses  approved and paid expenses, corrections as rows of their own
     */
    private function __construct(
        public readonly Organization $organization,
        public readonly Project $project,
        public readonly BudgetFigures $figures,
        public readonly array $categories,
        public readonly int $baselineTotal,
        public readonly Collection $expenses,
        public readonly int $expensesTotal,
        public readonly string $date,
    ) {}

    /** @param  string  $date  the date of the report (Y-m-d), as the reader's calendar has it */
    public static function build(Organization $organization, Project $project, string $date): self
    {
        $project->loadMissing('manager');
        $figures = BudgetFigures::forProject($project);

        // The baseline is the budget as first approved: revision 1, which is never rewritten.
        $first = $project->revisions()->where('version', 1)->first();
        $baseline = collect($first?->lines ?? [])->keyBy('category_id');

        $categories = [];

        foreach ($figures->categories as $row) {
            $categories[] = [
                'category' => $row['category'],
                'baseline' => (int) ($baseline[$row['category_id']]['amount_santim'] ?? 0),
                'budget' => $row['budget'],
                'actual' => $row['actual'],
                'pending' => $row['pending'],
                'remaining' => $row['remaining'],
            ];
        }

        // A category budgeted at first and since taken out, with nothing spent on it.
        foreach ($baseline->except(array_column($figures->categories, 'category_id')) as $line) {
            $categories[] = ['category' => (string) $line['category'], 'baseline' => (int) $line['amount_santim'], 'budget' => 0, 'actual' => 0, 'pending' => 0, 'remaining' => 0];
        }

        $expenses = $project->expenses()->spent()
            ->with(['category', 'decider'])
            ->orderBy('spent_on')->orderBy('id')
            ->get();

        return new self(
            organization: $organization,
            project: $project,
            figures: $figures,
            categories: $categories,
            baselineTotal: (int) ($first?->total_santim ?? array_sum(array_column($categories, 'baseline'))),
            expenses: $expenses,
            expensesTotal: (int) $expenses->sum('amount_santim'),
            date: $date,
        );
    }

    public function title(): string
    {
        return __('Project budget report');
    }

    /** The budget revision in force: 1 is the baseline. */
    public function revision(): int
    {
        return (int) $this->project->budget_version;
    }

    /** e.g. "budget-report-BOR-2026-12-04.pdf" */
    public function fileName(string $extension): string
    {
        return 'budget-report-'.FileName::part($this->project->code).'-'.$this->date.'.'.$extension;
    }

    /** What an expense row says in its description column: a correction names the entry it adjusts. */
    public static function describe(Expense $expense): string
    {
        return $expense->isCorrection()
            ? trim(__('Correction of expense #:id', ['id' => $expense->corrects_id]).': '.$expense->description, ': ')
            : (string) $expense->description;
    }

    public function writeTo(string $path): void
    {
        $project = $this->project;
        $figures = $this->figures;
        $sheet = Sheet::create($path, 'xlsx')->name(__('Summary'));

        $sheet->heading([$this->title()])
            ->row([__('Organization'), $this->organization->name])
            ->row([__('Project'), $project->name])
            ->row([__('Code'), $project->code])
            ->row([__('Status'), $project->status->label()])
            ->row([__('Start date'), $project->start_date])
            ->row([__('End date'), $project->end_date])
            ->row([__('Manager'), $project->manager?->name])
            ->row([__('Client'), $project->client_name])
            ->row([__('Date of report'), $this->date])
            ->row([__('Budget revision'), $sheet->number($this->revision())])
            ->row([])
            ->row([__('Budget'), $sheet->money($figures->budget)])
            ->row([__('Spent'), $sheet->money($figures->actual)])
            ->row([__('Waiting for approval'), $sheet->money($figures->pending)])
            ->row([__('Remaining'), $sheet->money($figures->remaining())])
            ->row([__('Planned'), $sheet->money($figures->planned)])
            ->row([__('Forecast'), $sheet->money($figures->forecast())])
            ->row([__('Percent used'), $sheet->number($figures->percentUsed())]);

        $sheet->sheet(__('By category'))
            ->heading([__('Category'), __('Baseline'), __('Current budget'), __('Spent'), __('Waiting for approval'), __('Remaining')]);

        foreach ($this->categories as $row) {
            $sheet->row([$row['category'], $sheet->money($row['baseline']), $sheet->money($row['budget']), $sheet->money($row['actual']), $sheet->money($row['pending']), $sheet->money($row['remaining'])]);
        }

        $sheet->row([__('Total'), $sheet->money($this->baselineTotal), $sheet->money($figures->budget), $sheet->money($figures->actual), $sheet->money($figures->pending), $sheet->money($figures->remaining())], bold: true);

        $sheet->sheet(__('Expenses'))
            ->heading([__('Date'), __('Category'), __('Vendor'), __('Reference'), __('Description'), __('Approved by'), __('Amount')]);

        foreach ($this->expenses as $expense) {
            $sheet->row([$expense->spent_on, $expense->category?->name, $expense->vendor, $expense->reference_no, self::describe($expense), $expense->decider?->name, $sheet->money($expense->amount_santim)]);
        }

        $sheet->row([__('Total spent'), '', '', '', '', '', $sheet->money($this->expensesTotal)], bold: true);
        $sheet->close();
    }
}
