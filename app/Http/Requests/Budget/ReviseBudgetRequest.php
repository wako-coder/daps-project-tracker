<?php

namespace App\Http\Requests\Budget;

use App\Models\BudgetCategory;
use App\Models\Organization;
use App\Models\Project;
use App\Support\Money;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * A new budget by category: one amount per category, named amounts[<category id>],
 * and the reason for the change.
 */
class ReviseBudgetRequest extends FormRequest
{
    /**
     * The categories a budget may be given under: the active ones, plus any
     * archived one the project already has a line for (so it is not silently
     * dropped). Always from the organization in the URL.
     *
     * @return Collection<int, BudgetCategory>
     */
    public static function categoriesFor(Organization $organization, Project $project): Collection
    {
        $withLine = $project->budgetLines()->pluck('budget_category_id')->all();

        return $organization->budgetCategories()
            ->where(fn ($query) => $query->whereNull('archived_at')->orWhereIn('id', $withLine))
            ->get();
    }

    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'max:500'],
            'amounts' => ['required', 'array'],
            // Empty means zero. The pattern has no sign, so a negative amount is refused here.
            'amounts.*' => ['nullable', 'string', 'regex:'.Money::PATTERN],
        ];
    }

    public function messages(): array
    {
        return [
            'reason.required' => __('Say why the budget is changing.'),
            'amounts.required' => __('Enter the budget by category.'),
            'amounts.array' => __('Enter the budget by category.'),
            'amounts.*.string' => __('Enter each amount in Birr, for example 250000 or 250000.50. An amount cannot be negative.'),
            'amounts.*.regex' => __('Enter each amount in Birr, for example 250000 or 250000.50. An amount cannot be negative.'),
        ];
    }

    /** Every category id in the field names must be one this project's budget may use. */
    public function after(): array
    {
        return [function (Validator $validator) {
            $amounts = $this->input('amounts');

            if (! is_array($amounts)) {
                return;
            }

            $offered = self::categoriesFor($this->route('organization'), $this->route('project'))->modelKeys();
            $archived = $this->route('organization')->budgetCategories()->whereNotNull('archived_at')->pluck('id')->all();

            foreach (array_keys($amounts) as $id) {
                if (in_array($id, $offered, true)) {
                    continue;
                }

                $validator->errors()->add('amounts', in_array($id, $archived, true)
                    ? __('An archived category cannot be given a budget. Restore it first.')
                    : __('Choose budget categories from this organization.'));

                return;
            }
        }];
    }

    /**
     * The whole budget after this change, as budget category id => santim.
     * A category the form did not send keeps its current amount.
     *
     * @param  array<int, int>  $current
     * @return array<int, int>
     */
    public function amounts(array $current): array
    {
        $amounts = $current;

        foreach ($this->validated('amounts') as $id => $birr) {
            $amounts[(int) $id] = $birr === null ? 0 : Money::toSantim($birr);
        }

        return $amounts;
    }
}
