<?php

namespace App\Http\Requests\Tasks;

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Support\Money;
use App\Support\Tasks\CustomFields;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/**
 * Only the title, cost, status and priority are required. Every id that comes
 * from the form (assignee, milestone, labels, parent) is checked against the
 * organization and project in the URL, never trusted on its own.
 */
class TaskRequest extends FormRequest
{
    /** Optional fields: left as they are when a form does not send them. */
    private const OPTIONAL = ['description', 'assignee_id', 'start_date', 'due_date', 'milestone_id'];

    private ?Collection $customFields = null;

    /** The project's custom fields, when the form showed them (the quick-add form does not). */
    public function customFields(): Collection
    {
        if (! $this->boolean('custom_shown')) {
            return collect();
        }

        return $this->customFields ??= CustomFields::for($this->route('project'));
    }

    /** @return array<int|string, mixed> field id => value */
    public function customValues(): array
    {
        return (array) ($this->validated('custom') ?? []);
    }

    public function attributes(): array
    {
        return CustomFields::attributeNames($this->customFields());
    }

    public function rules(): array
    {
        $organization = $this->route('organization');
        $project = $this->route('project');
        $task = $this->route('task');

        return [
            'title' => ['required', 'string', 'max:255'],
            'estimated_cost' => ['required', 'string', 'regex:'.Money::PATTERN],
            'status' => ['required', Rule::enum(TaskStatus::class)],
            'priority' => ['required', Rule::enum(TaskPriority::class)],
            'description' => ['nullable', 'string', 'max:5000'],
            'estimate' => ['nullable', 'string', 'regex:'.TimeEntry::HOURS_PATTERN],
            'assignee_id' => ['bail', 'nullable', 'integer', Rule::exists('organization_user', 'user_id')->where('organization_id', $organization->getKey())],
            'start_date' => ['nullable', 'date'],
            'due_date' => ['nullable', 'date', ...($this->filled('start_date') ? ['after_or_equal:start_date'] : [])],
            'milestone_id' => ['bail', 'nullable', 'integer', Rule::exists('milestones', 'id')->where('project_id', $project->getKey())],
            'labels' => ['nullable', 'array', 'max:50'],
            'labels.*' => ['bail', 'integer', 'distinct', Rule::exists('labels', 'id')->where('organization_id', $organization->getKey())],
            'parent_id' => [
                'bail',
                'nullable',
                'integer',
                // A task of this project that is not itself a subtask.
                Rule::exists('tasks', 'id')->where('project_id', $project->getKey())->whereNull('parent_id'),
                function (string $attribute, mixed $value, Closure $fail) use ($task) {
                    if (! $task instanceof Task) {
                        return;
                    }

                    if ((int) $value === $task->getKey()) {
                        $fail(__('A task cannot be its own subtask.'));
                    } elseif ($task->subtasks()->exists()) {
                        $fail(__('A task that has subtasks cannot become a subtask.'));
                    }
                },
            ],
            ...CustomFields::rules($this->customFields()),
        ];
    }

    public function messages(): array
    {
        return [
            'estimate.regex' => __('Enter the time as hours, such as 6, 1.5 or 1:30.'),
            'estimated_cost.regex' => __('Enter the cost in Birr, for example 1500 or 1500.50.'),
            'due_date.after_or_equal' => __('The due date cannot be before the start date.'),
            'assignee_id.*' => __('Choose a member of this organization as assignee.'),
            'milestone_id.*' => __('Choose a milestone of this project.'),
            'labels.*.*' => __('Choose labels of this organization.'),
            'parent_id.exists' => __('Choose a parent task of this project that is not itself a subtask.'),
            'parent_id.integer' => __('Choose a parent task of this project that is not itself a subtask.'),
        ];
    }

    /** The validated input as model attributes, with the cost in santim. */
    public function attributesForModel(): array
    {
        $attributes = [
            'title' => $this->validated('title'),
            'estimated_cost_santim' => Money::toSantim($this->validated('estimated_cost')),
            'status' => $this->validated('status'),
            'priority' => $this->validated('priority'),
        ];

        if ($this->has('estimate')) {
            $estimate = $this->validated('estimate');
            $attributes['estimate_minutes'] = filled($estimate) ? (TimeEntry::minutesFrom($estimate) ?: null) : null;
        }

        foreach (self::OPTIONAL as $field) {
            if ($this->has($field)) {
                $attributes[$field] = $this->validated($field);
            }
        }

        return $attributes;
    }

    /** Whether the form had the parent field at all (the quick-add form does not). */
    public function sendsParent(): bool
    {
        return $this->has('parent_id');
    }

    public function parentId(): ?int
    {
        $parent = $this->validated('parent_id');

        return $parent === null ? null : (int) $parent;
    }

    /**
     * The label ids to keep on the task, or null when the form did not show
     * labels. Unticked checkboxes send nothing, so the full form adds a
     * hidden "labels_shown" field to say "no labels" apart from "not asked".
     *
     * @return list<int>|null
     */
    public function labelIds(): ?array
    {
        if (! $this->has('labels') && ! $this->boolean('labels_shown')) {
            return null;
        }

        return array_map('intval', $this->validated('labels') ?? []);
    }
}
