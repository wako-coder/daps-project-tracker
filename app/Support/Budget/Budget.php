<?php

namespace App\Support\Budget;

use App\Models\BudgetCategory;
use App\Models\BudgetRevision;
use App\Models\Project;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The only way a project's budget changes.
 *
 * Rules it keeps:
 *  - a project's total (projects.budget_santim) always equals the sum of its budget lines;
 *  - every change is a new, numbered revision holding the lines as they stood;
 *    revision 1 is the baseline, and nothing in a revision is ever rewritten.
 */
final class Budget
{
    /** True while this class itself is writing a project's total (see Project::booted). */
    private static bool $writing = false;

    public static function isWriting(): bool
    {
        return self::$writing;
    }

    /**
     * Give the project's budget by category.
     *
     * @param  array<int, int>  $amounts  budget category id => amount in santim (0 or absent removes the line)
     */
    public static function revise(Project $project, array $amounts, ?string $reason = null, ?User $by = null): BudgetRevision
    {
        return DB::transaction(function () use ($project, $amounts, $reason, $by) {
            // Two revisions of one project wait for each other.
            $locked = Project::whereKey($project->getKey())->lockForUpdate()->firstOrFail();

            $amounts = array_filter(array_map('intval', $amounts), fn (int $amount) => $amount !== 0);

            if (min([0, ...$amounts]) < 0) {
                throw ValidationException::withMessages(['budget' => __('A budget amount cannot be negative.')]);
            }

            $categories = BudgetCategory::where('organization_id', $locked->organization_id)
                ->whereKey(array_keys($amounts))->orderBy('position')->orderBy('id')->get();

            if ($categories->count() !== count($amounts)) {
                throw ValidationException::withMessages(['budget' => __('Choose budget categories from this organization.')]);
            }

            $before = $locked->budgetLines()->pluck('amount_santim', 'budget_category_id')->all();

            $locked->budgetLines()->whereNotIn('budget_category_id', array_keys($amounts))->delete();

            foreach ($amounts as $categoryId => $amount) {
                $locked->budgetLines()->updateOrCreate(['budget_category_id' => $categoryId], ['amount_santim' => $amount]);
            }

            $total = array_sum($amounts);
            $version = (int) $locked->revisions()->max('version') + 1;

            self::$writing = true;
            try {
                $locked->forceFill(['budget_santim' => $total, 'budget_version' => $version])->saveQuietly();
            } finally {
                self::$writing = false;
            }

            $revision = $locked->revisions()->create([
                'version' => $version,
                'total_santim' => $total,
                'lines' => $categories->map(fn (BudgetCategory $category) => [
                    'category_id' => $category->getKey(),
                    'category' => $category->name,
                    'amount_santim' => $amounts[$category->getKey()],
                ])->values()->all(),
                'reason' => $reason,
                'created_by' => $by?->getKey(),
            ]);

            if ($version > 1) {
                $changes = [];

                foreach ($categories as $category) {
                    $id = $category->getKey();

                    if (($before[$id] ?? 0) !== $amounts[$id]) {
                        $changes[$category->name] = [$before[$id] ?? 0, $amounts[$id]];
                    }
                }

                foreach (array_diff_key($before, $amounts) as $id => $old) {
                    $changes[BudgetCategory::whereKey($id)->value('name') ?? "#{$id}"] = [$old, 0];
                }

                Audit::record($locked->organization_id, 'budget.revised', $locked, ['version' => $version, 'reason' => $reason, ...$changes], $locked->name, $locked->getKey());
            }

            $project->setRawAttributes($locked->getAttributes(), true);

            return $revision;
        });
    }

    /**
     * Set the budget as one total, as the project form does. The difference
     * is put on (or taken off) the "Other" category.
     */
    public static function setTotal(Project $project, int $total, ?string $reason = null, ?User $by = null): BudgetRevision
    {
        $other = BudgetCategory::where('organization_id', $project->organization_id)
            ->where('name', BudgetCategory::UNALLOCATED)->first()
            ?? BudgetCategory::forceCreate(['organization_id' => $project->organization_id, 'name' => BudgetCategory::UNALLOCATED, 'position' => 99]);

        $amounts = $project->budgetLines()->pluck('amount_santim', 'budget_category_id')->all();
        $amounts[$other->getKey()] = ($amounts[$other->getKey()] ?? 0) + ($total - array_sum($amounts));

        if ($amounts[$other->getKey()] < 0) {
            throw ValidationException::withMessages([
                'budget' => __('That total is less than what is already budgeted under the other categories. Revise the budget by category instead.'),
            ]);
        }

        return self::revise($project, $amounts, $reason, $by);
    }
}
