<?php

namespace App\Http\Requests\Projects;

use App\Enums\ProjectStatus;
use App\Models\Project;
use App\Support\Money;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Creating and editing a project.
 *
 * The rule for the optional fields (code, status, start_date, end_date,
 * manager_id, client_name): a field is changed only when the request carries
 * it. A request that leaves a field out keeps the stored value; a field that
 * is sent empty is cleared. Two exceptions, because their columns cannot be
 * empty: an empty code keeps the current code (or, on create, lets the model
 * make one from the name), and an empty status keeps the current status.
 */
class ProjectRequest extends FormRequest
{
    /** The optional fields, in the order they are saved. */
    private const OPTIONAL = ['code', 'status', 'start_date', 'end_date', 'manager_id', 'client_name'];

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('code'))) {
            $this->merge(['code' => Str::upper(trim($this->input('code')))]);
        }
    }

    public function rules(): array
    {
        // The tenant comes from the URL, never from the form.
        $organizationId = $this->route('organization')->getKey();
        $project = $this->route('project');

        return [
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'budget' => ['required', 'string', 'regex:'.Money::PATTERN],
            'code' => [
                'nullable', 'string', 'regex:/^[A-Z0-9]{2,10}$/',
                Rule::unique('projects', 'code')->where('organization_id', $organizationId)->ignore($project instanceof Project ? $project->getKey() : null),
            ],
            'status' => ['nullable', Rule::enum(ProjectStatus::class)],
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d'],
            // Must be a member of THIS organization.
            'manager_id' => ['nullable', 'integer', Rule::exists('organization_user', 'user_id')->where('organization_id', $organizationId)],
            'client_name' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'budget.regex' => __('Enter the budget in Birr, for example 250000 or 250000.50.'),
            'code.regex' => __('The code must be 2 to 10 letters or digits, for example BOLE.'),
            'code.unique' => __('Another project in this organization already uses this code.'),
            'manager_id.exists' => __('Choose a manager who is a member of this organization.'),
        ];
    }

    /**
     * The end date is compared with the start date the project will have after
     * saving, so sending only one of the two is checked against the stored other.
     */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->hasAny(['start_date', 'end_date'])) {
                return;
            }

            $project = $this->route('project');
            $stored = fn (string $field) => $project instanceof Project ? $project->{$field}?->toDateString() : null;

            $start = $this->has('start_date') ? $this->input('start_date') : $stored('start_date');
            $end = $this->has('end_date') ? $this->input('end_date') : $stored('end_date');

            if ($start && $end && Carbon::parse($end)->lt(Carbon::parse($start))) {
                $validator->errors()->add('end_date', __('The end date cannot be before the start date.'));
            }
        }];
    }

    /** The validated input as model attributes, with the budget in santim. */
    public function attributesForModel(): array
    {
        $attributes = [
            'name' => $this->validated('name'),
            'description' => $this->validated('description'),
            'budget_santim' => Money::toSantim($this->validated('budget')),
        ];

        // See the class comment: only fields the request carries are touched.
        foreach (self::OPTIONAL as $field) {
            if (! $this->has($field)) {
                continue;
            }

            $value = $this->validated($field);

            if ($value === null && in_array($field, ['code', 'status'], true)) {
                continue;
            }

            $attributes[$field] = $field === 'manager_id' && $value !== null ? (int) $value : $value;
        }

        return $attributes;
    }
}
