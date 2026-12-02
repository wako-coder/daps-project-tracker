<?php

namespace App\Http\Controllers\Budget;

use App\Http\Controllers\Controller;
use App\Http\Requests\Budget\ReviseBudgetRequest;
use App\Models\Organization;
use App\Models\Project;
use App\Support\Budget\Budget;
use App\Support\Budget\BudgetFigures;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * A project's budget by category and its revision history. Reading is open to
 * every member; revising is for the owner and admins (see routes/tenant/budget.php).
 * The figures come from BudgetFigures and every change goes through Budget::revise.
 */
class BudgetController extends Controller
{
    public function show(Organization $organization, Project $project): View
    {
        $figures = BudgetFigures::forProject($project);

        $rows = array_map(fn (array $row) => $row + [
            'percent' => self::percent($row['actual'], $row['budget']),
            'over' => $row['actual'] > $row['budget'],
        ], $figures->categories);

        return view('budget.show', [
            'organization' => $organization,
            'project' => $project,
            'figures' => $figures,
            'rows' => $rows,
            // Added up from the rows, so the table can be checked against the figures above it.
            'totals' => [
                'budget' => array_sum(array_column($rows, 'budget')),
                'actual' => array_sum(array_column($rows, 'actual')),
                'pending' => array_sum(array_column($rows, 'pending')),
                'remaining' => array_sum(array_column($rows, 'remaining')),
            ],
            'revision' => $project->revisions()->with('author')->first(),
        ]);
    }

    public function edit(Organization $organization, Project $project): View
    {
        return view('budget.edit', [
            'organization' => $organization,
            'project' => $project,
            'categories' => ReviseBudgetRequest::categoriesFor($organization, $project),
            'current' => $this->currentAmounts($project),
        ]);
    }

    public function revise(ReviseBudgetRequest $request, Organization $organization, Project $project): RedirectResponse
    {
        $current = $this->currentAmounts($project);
        $amounts = array_filter($request->amounts($current));

        ksort($current);
        ksort($amounts);

        if ($amounts === $current) {
            return redirect()->route('budget.show', [$organization, $project])
                ->with('status', __('Nothing changed, so the budget was not revised.'));
        }

        // Refuses a negative amount or a foreign category with a validation error of its own.
        $revision = Budget::revise($project, $amounts, $request->validated('reason'), $request->user());

        return redirect()->route('budget.show', [$organization, $project])
            ->with('status', __('Budget revised. This is revision :version.', ['version' => $revision->version]));
    }

    public function history(Organization $organization, Project $project): View
    {
        $revisions = $project->revisions()->with('author')->paginate(25);

        // Each revision is compared with the one before it, which may be on the next page.
        $earlier = $project->revisions()
            ->whereIn('version', $revisions->getCollection()->map(fn ($revision) => $revision->version - 1)->all())
            ->get()->keyBy('version');

        $current = $project->revisions()->first();
        $baseline = $project->revisions()->where('version', 1)->first();

        return view('budget.history', [
            'organization' => $organization,
            'project' => $project,
            'revisions' => $revisions,
            'earlier' => $earlier,
            'current' => $current,
            'baseline' => $baseline,
            'comparison' => $current && $baseline && ! $current->is($baseline) ? $current->differencesFrom($baseline, onlyChanged: false) : [],
        ]);
    }

    /**
     * The project's budget lines as budget category id => santim, without empty lines.
     *
     * @return array<int, int>
     */
    private function currentAmounts(Project $project): array
    {
        return array_filter(array_map('intval', $project->budgetLines()->pluck('amount_santim', 'budget_category_id')->all()));
    }

    /** Whole percent of a category's budget spent, rounded down. */
    private static function percent(int $actual, int $budget): int
    {
        if ($budget <= 0) {
            return $actual > 0 ? 100 : 0;
        }

        return intdiv(max(0, $actual) * 100, $budget);
    }
}
