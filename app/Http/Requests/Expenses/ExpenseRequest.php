<?php

namespace App\Http\Requests\Expenses;

use App\Support\Collaboration\AttachmentStore;
use App\Support\Money;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The form for entering or editing an expense. The category and the task come
 * from the form as ids, so both are checked against the organization and the
 * project in the URL.
 */
class ExpenseRequest extends FormRequest
{
    public function rules(): array
    {
        $organization = $this->route('organization');

        // Adding: the project is in the URL. Editing: it is the expense's own.
        $projectId = $this->route('project')?->getKey() ?? $this->route('expense')->project_id;

        return [
            'amount' => [
                'bail', 'required', 'string', 'regex:'.Money::PATTERN,
                function (string $attribute, mixed $value, Closure $fail) {
                    if (Money::toSantim((string) $value) <= 0) {
                        $fail(__('The amount must be more than zero.'));
                    }
                },
            ],
            // "Today" is the user's own day, not the server's.
            'spent_on' => ['bail', 'required', 'date_format:Y-m-d', 'before_or_equal:'.now($this->user()->timezone)->toDateString()],
            'budget_category_id' => [
                'bail', 'required', 'integer',
                Rule::exists('budget_categories', 'id')->where('organization_id', $organization->getKey())->whereNull('archived_at'),
            ],
            'task_id' => ['bail', 'nullable', 'integer', Rule::exists('tasks', 'id')->where('project_id', $projectId)],
            'vendor' => ['nullable', 'string', 'max:255'],
            'reference_no' => ['nullable', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:2000'],
            'receipt' => ['nullable', ...AttachmentStore::rules()],
            'action' => ['nullable', Rule::in(['draft', 'submit'])],
        ];
    }

    public function messages(): array
    {
        return [
            'amount.regex' => __('Enter the amount in birr, such as 1500 or 1500.50.'),
            'spent_on.before_or_equal' => __('The date spent cannot be in the future.'),
            'budget_category_id.exists' => __('Choose one of this organization\'s budget categories.'),
            'task_id.exists' => __('Choose a task of this project.'),
        ];
    }

    /** "Save and submit" was pressed rather than "Save draft". */
    public function wantsSubmit(): bool
    {
        return $this->input('action') === 'submit';
    }

    /**
     * The validated input as model attributes.
     *
     * @return array<string, mixed>
     */
    public function attributesForModel(): array
    {
        $data = $this->validated();

        return [
            'amount_santim' => Money::toSantim($data['amount']),
            'spent_on' => $data['spent_on'],
            'budget_category_id' => (int) $data['budget_category_id'],
            'task_id' => isset($data['task_id']) ? (int) $data['task_id'] : null,
            'vendor' => $data['vendor'] ?? null,
            'reference_no' => $data['reference_no'] ?? null,
            'description' => $data['description'] ?? null,
        ];
    }
}
