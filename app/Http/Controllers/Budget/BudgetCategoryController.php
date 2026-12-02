<?php

namespace App\Http\Controllers\Budget;

use App\Http\Controllers\Controller;
use App\Models\BudgetCategory;
use App\Models\BudgetLine;
use App\Models\Expense;
use App\Models\Organization;
use App\Support\Audit;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * The organization's budget categories. Owner and admins only (see
 * routes/tenant/budget.php). $budgetCategory always belongs to $organization:
 * the binding is scoped.
 *
 * There is deliberately no delete: expenses and old budget revisions refer to
 * categories. A category that is no longer wanted is archived instead.
 */
class BudgetCategoryController extends Controller
{
    public function index(Organization $organization): View
    {
        $categories = $organization->budgetCategories()->get();

        return view('budget-categories.index', [
            'organization' => $organization,
            'active' => $categories->reject->isArchived()->values(),
            'archived' => $categories->filter->isArchived()->values(),
            'lineCounts' => BudgetLine::query()->toBase()->selectRaw('budget_category_id, count(*) as total')->groupBy('budget_category_id')->pluck('total', 'budget_category_id'),
            'expenseCounts' => Expense::query()->toBase()->selectRaw('budget_category_id, count(*) as total')->groupBy('budget_category_id')->pluck('total', 'budget_category_id'),
        ]);
    }

    public function store(Request $request, Organization $organization): RedirectResponse
    {
        DB::transaction(function () use ($request, $organization) {
            $this->lock($organization);

            $attributes = $request->validate(['name' => $this->nameRules($organization)]);

            $category = $organization->budgetCategories()->create([
                'name' => $attributes['name'],
                'position' => (int) $organization->budgetCategories()->max('position') + 1,
            ]);

            Audit::record($organization, 'budget_category.created', $category, [], $category->name);
        });

        return redirect()->route('budget-categories.index', $organization)->with('status', __('Budget category added.'));
    }

    /** Rename (when a name is sent) and move one place up or down (when "move" is sent). */
    public function update(Request $request, Organization $organization, BudgetCategory $budgetCategory): RedirectResponse
    {
        $bag = $this->bag($budgetCategory);

        DB::transaction(function () use ($request, $organization, $budgetCategory, $bag) {
            $this->lock($organization);

            $input = $request->validateWithBag($bag, [
                'name' => ['sometimes', ...$this->nameRules($organization, $budgetCategory)],
                'move' => ['nullable', Rule::in(['up', 'down'])],
            ]);

            $changes = [];

            if (isset($input['name']) && $input['name'] !== $budgetCategory->name) {
                if ($budgetCategory->isUnallocated()) {
                    throw ValidationException::withMessages([
                        'name' => __('The ":name" category cannot be renamed: budgets given as one total are kept there.', ['name' => BudgetCategory::UNALLOCATED]),
                    ])->errorBag($bag);
                }

                $changes['name'] = [$budgetCategory->name, $input['name']];
                $budgetCategory->update(['name' => $input['name']]);
            }

            if (($input['move'] ?? null) !== null) {
                $from = $budgetCategory->position;
                $to = $this->move($organization, $budgetCategory, $input['move']);

                if ($to !== $from) {
                    $changes['position'] = [$from, $to];
                }
            }

            if ($changes !== []) {
                Audit::record($organization, 'budget_category.updated', $budgetCategory, $changes, $budgetCategory->name);
            }
        });

        return redirect()->route('budget-categories.index', $organization)->with('status', __('Budget category updated.'));
    }

    public function archive(Organization $organization, BudgetCategory $budgetCategory): RedirectResponse
    {
        if ($budgetCategory->isUnallocated()) {
            throw ValidationException::withMessages([
                'name' => __('The ":name" category cannot be archived: budgets given as one total are kept there.', ['name' => BudgetCategory::UNALLOCATED]),
            ])->errorBag($this->bag($budgetCategory));
        }

        if (! $budgetCategory->isArchived()) {
            DB::transaction(function () use ($organization, $budgetCategory) {
                $budgetCategory->update(['archived_at' => now()]);

                Audit::record($organization, 'budget_category.archived', $budgetCategory, [], $budgetCategory->name);
            });
        }

        return redirect()->route('budget-categories.index', $organization)->with('status', __('Budget category archived. It stays on existing budgets and expenses.'));
    }

    public function unarchive(Organization $organization, BudgetCategory $budgetCategory): RedirectResponse
    {
        if ($budgetCategory->isArchived()) {
            DB::transaction(function () use ($organization, $budgetCategory) {
                $budgetCategory->update(['archived_at' => null]);

                Audit::record($organization, 'budget_category.unarchived', $budgetCategory, [], $budgetCategory->name);
            });
        }

        return redirect()->route('budget-categories.index', $organization)->with('status', __('Budget category restored.'));
    }

    /** Each row of the list is its own form, so a row's errors go in a bag of its own. */
    private function bag(BudgetCategory $category): string
    {
        return 'category'.$category->getKey();
    }

    /** Two changes to one organization's list wait for each other (names stay unique, positions stay in order). */
    private function lock(Organization $organization): void
    {
        Organization::whereKey($organization->getKey())->lockForUpdate()->first();
    }

    /** @return list<mixed> */
    private function nameRules(Organization $organization, ?BudgetCategory $category = null): array
    {
        return [
            'required', 'string', 'max:80',
            // "labour" and "Labour" are the same category to a reader.
            function (string $attribute, mixed $value, Closure $fail) use ($organization, $category) {
                if (! is_string($value)) {
                    return;
                }

                $taken = $organization->budgetCategories()
                    ->whereRaw('lower(name) = lower(?)', [$value])
                    ->when($category, fn ($query) => $query->whereKeyNot($category->getKey()))
                    ->exists();

                if ($taken) {
                    $fail(__('This organization already has a budget category with that name.'));
                }
            },
        ];
    }

    /**
     * Swap the category with its neighbour in the list it is shown in (the
     * active ones, or the archived ones) and renumber. Returns its new position.
     */
    private function move(Organization $organization, BudgetCategory $category, string $direction): int
    {
        $all = $organization->budgetCategories()->get()->all();
        $index = (int) array_search($category->getKey(), array_map(fn (BudgetCategory $other) => $other->getKey(), $all), true);
        $step = $direction === 'up' ? -1 : 1;

        for ($neighbour = $index + $step; isset($all[$neighbour]); $neighbour += $step) {
            if ($all[$neighbour]->isArchived() === $category->isArchived()) {
                [$all[$index], $all[$neighbour]] = [$all[$neighbour], $all[$index]];
                break;
            }
        }

        foreach ($all as $position => $other) {
            if ($other->position !== $position) {
                $other->update(['position' => $position]);
            }
        }

        return (int) $category->fresh()->position;
    }
}
