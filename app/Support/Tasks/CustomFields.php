<?php

namespace App\Support\Tasks;

use App\Models\CustomField;
use App\Models\CustomFieldValue;
use App\Models\Project;
use App\Models\Task;
use App\Support\Audit;
use App\Support\Dates;
use Closure;
use Illuminate\Support\Collection;

/**
 * Custom task fields: which a project has, how their values are checked,
 * saved and shown. The task form, the task page, the list, the API and the
 * import all go through here, so the rules are the same everywhere.
 *
 * Values are stored as text: a number as entered (e.g. "12.5"), a date as
 * Y-m-d, a select value as one of its options, a ticked checkbox as "1".
 * An empty value is not stored.
 */
class CustomFields
{
    /** Most fields a project's tasks can have, counting the organization's. */
    public const LIMIT = 25;

    /** Most choices a select field can have. */
    public const OPTION_LIMIT = 20;

    /** @return Collection<int, CustomField> */
    public static function for(Project $project): Collection
    {
        return CustomField::forProject($project)->get();
    }

    /** @return array<string, string> type => description */
    public static function typeOptions(): array
    {
        return [
            'text' => __('Text'),
            'number' => __('Number'),
            'date' => __('Date'),
            'select' => __('Choice from a list'),
            'checkbox' => __('Yes or no'),
        ];
    }

    /**
     * Validation rules for the values, keyed "custom.{field id}".
     *
     * @param  Collection<int, CustomField>  $fields
     * @return array<string, array<int, mixed>>
     */
    public static function rules(Collection $fields, string $prefix = 'custom'): array
    {
        $rules = [$prefix => ['nullable', 'array']];

        foreach ($fields as $field) {
            $rules["{$prefix}.{$field->id}"] = [
                $field->required && $field->type !== 'checkbox' ? 'required' : 'nullable',
                ...self::typeRules($field),
            ];
        }

        return $rules;
    }

    /** The check of one value, without "required". @return array<int, mixed> */
    public static function typeRules(CustomField $field): array
    {
        return match ($field->type) {
            'number' => ['numeric', 'between:-999999999999,999999999999'],
            'date' => ['date_format:Y-m-d'],
            'select' => [function (string $attribute, mixed $value, Closure $fail) use ($field) {
                if (! in_array((string) $value, $field->options ?? [], true)) {
                    $fail(__('Choose one of the options of :field.', ['field' => $field->name]));
                }
            }],
            'checkbox' => ['in:0,1'],
            default => ['string', 'max:500'],
        };
    }

    /** @param  Collection<int, CustomField>  $fields  @return array<string, string> */
    public static function attributeNames(Collection $fields, string $prefix = 'custom'): array
    {
        return $fields->mapWithKeys(fn (CustomField $field) => ["{$prefix}.{$field->id}" => $field->name])->all();
    }

    /** A value as stored, or null for "no value". */
    public static function normalize(CustomField $field, mixed $value): ?string
    {
        $value = is_string($value) ? trim($value) : $value;

        if ($value === null || $value === '' || ($field->type === 'checkbox' && ! filter_var($value, FILTER_VALIDATE_BOOLEAN))) {
            return null;
        }

        return match ($field->type) {
            'checkbox' => '1',
            // "12.50" and "12.5" are the same number; keep it as typed otherwise.
            'number' => str_contains((string) $value, '.') ? rtrim(rtrim((string) $value, '0'), '.') : (string) (0 + $value),
            default => (string) $value,
        };
    }

    /**
     * Save a task's values and note the changes in the audit log.
     *
     * @param  array<int|string, mixed>  $input  field id => value, already validated
     * @param  Collection<int, CustomField>  $fields  the fields the form showed
     */
    public static function save(Task $task, array $input, Collection $fields): void
    {
        $current = self::values($task);
        $changes = [];

        foreach ($fields as $field) {
            $old = $current[$field->id] ?? null;
            $new = self::normalize($field, $input[$field->id] ?? null);

            if ($old === $new) {
                continue;
            }

            if ($new === null) {
                CustomFieldValue::where('task_id', $task->getKey())->where('custom_field_id', $field->id)->delete();
            } else {
                CustomFieldValue::updateOrCreate(['task_id' => $task->getKey(), 'custom_field_id' => $field->id], ['value' => $new]);
            }

            $changes[$field->name] = [self::display($field, $old), self::display($field, $new)];
        }

        if ($changes !== []) {
            Audit::record($task->organization_id, 'task.updated', $task, $changes, $task->auditLabel(), $task->project_id);
        }
    }

    /** @return array<int, string> field id => stored value */
    public static function values(Task $task): array
    {
        return CustomFieldValue::where('task_id', $task->getKey())->pluck('value', 'custom_field_id')->all();
    }

    /**
     * Values of many tasks at once, for lists.
     *
     * @param  iterable<Task>  $tasks
     * @return array<int, array<int, string>> task id => (field id => value)
     */
    public static function valuesOf(iterable $tasks): array
    {
        $ids = collect($tasks)->map(fn (Task $task) => $task->getKey())->all();

        $values = [];
        foreach (CustomFieldValue::whereIn('task_id', $ids)->get(['task_id', 'custom_field_id', 'value']) as $row) {
            $values[$row->task_id][$row->custom_field_id] = $row->value;
        }

        return $values;
    }

    /** A stored value as people read it. */
    public static function display(CustomField $field, ?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        return match ($field->type) {
            'checkbox' => __('Yes'),
            'date' => Dates::format($value),
            default => $value,
        };
    }

    /**
     * A task's values by field name, for the API and exports.
     *
     * @param  Collection<int, CustomField>  $fields
     * @param  array<int, string>  $values
     * @return array<string, string|float|bool|null>
     */
    public static function byName(Collection $fields, array $values): array
    {
        return $fields->mapWithKeys(function (CustomField $field) use ($values) {
            $value = $values[$field->id] ?? null;

            return [$field->name => match (true) {
                $field->type === 'checkbox' => $value === '1',
                $field->type === 'number' && $value !== null => 0 + $value,
                default => $value,
            }];
        })->all();
    }
}
