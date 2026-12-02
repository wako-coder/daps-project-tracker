<?php

namespace App\Support\Tasks;

use App\Models\CustomField;
use App\Models\Organization;
use App\Models\Project;
use App\Models\SavedFilter;
use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Validation\Rule;

/**
 * The query-string keys that filter a project's task list. This is a contract
 * shared with the task list: a saved filter stores exactly these and nothing else.
 */
final class TaskFilterQuery
{
    /** Keys with a fixed set of values. */
    public const ALLOWED = [
        'status' => ['todo', 'in_progress', 'done'],
        'priority' => ['low', 'medium', 'high'],
        'due' => ['overdue', 'today', 'week'],
        'sort' => ['number', 'due', 'priority', 'status'],
    ];

    public const KEYS = ['status', 'priority', 'assignee', 'label', 'milestone', 'due', 'sort', 'field'];

    private const ID = '/^[1-9][0-9]{0,17}$/';

    /** A custom field filter: "{field id}:{value}", e.g. "12:Floor 3" or "7:1" for a ticked checkbox. */
    public const FIELD = '/^([1-9][0-9]{0,17}):(.{1,100})$/su';

    /**
     * Only the contract keys whose values have the right shape; everything else is dropped.
     *
     * @param  array<array-key, mixed>  $input
     * @return array<string, int|string>
     */
    public static function clean(array $input): array
    {
        $query = [];

        foreach (self::KEYS as $key) {
            $value = $input[$key] ?? null;

            if (! is_string($value) && ! is_int($value)) {
                continue;
            }

            $value = (string) $value;

            if (isset(self::ALLOWED[$key])) {
                $valid = in_array($value, self::ALLOWED[$key], true);
            } elseif ($key === 'assignee' && in_array($value, ['me', 'none'], true)) {
                $valid = true;
            } elseif ($key === 'field') {
                $valid = preg_match(self::FIELD, $value) === 1;
            } else {
                $valid = preg_match(self::ID, $value) === 1;
                $value = $valid ? (int) $value : $value;
            }

            if ($valid) {
                $query[$key] = $value;
            }
        }

        return $query;
    }

    /**
     * Validation rules for saving a filter. Ids must belong to this organization / project.
     *
     * @return array<string, array<int, mixed>>
     */
    public static function rules(Organization $organization, Project $project): array
    {
        $rules = [];

        foreach (self::ALLOWED as $key => $values) {
            $rules[$key] = ['nullable', 'string', Rule::in($values)];
        }

        $rules['label'] = ['nullable', 'integer', 'min:1', Rule::exists('labels', 'id')->where('organization_id', $organization->getKey())];
        $rules['milestone'] = ['nullable', 'integer', 'min:1', Rule::exists('milestones', 'id')->where('project_id', $project->getKey())];
        $rules['assignee'] = ['nullable', function (string $attribute, mixed $value, Closure $fail) use ($organization) {
            if (in_array($value, ['me', 'none'], true)) {
                return;
            }

            if ((! is_string($value) && ! is_int($value)) || preg_match(self::ID, (string) $value) !== 1 || ! $organization->users()->whereKey((int) $value)->exists()) {
                $fail(__('The selected assignee is invalid.'));
            }
        }];

        $rules['field'] = ['nullable', function (string $attribute, mixed $value, Closure $fail) use ($project) {
            if (self::field($value, $project) === null) {
                $fail(__('Choose a field of this project to filter on.'));
            }
        }];

        return $rules;
    }

    /**
     * A custom field filter, if it names a select or checkbox field of the project
     * and one of its values.
     *
     * @return array{0: CustomField, 1: string}|null
     */
    public static function field(mixed $value, Project $project, ?SupportCollection $fields = null): ?array
    {
        if (! is_string($value) || preg_match(self::FIELD, $value, $match) !== 1) {
            return null;
        }

        $field = ($fields ?? CustomFields::for($project))->firstWhere('id', (int) $match[1]);

        $valid = match ($field?->type) {
            'select' => in_array($match[2], $field->options ?? [], true),
            'checkbox' => in_array($match[2], ['0', '1'], true),
            default => false,
        };

        return $valid ? [$field, $match[2]] : null;
    }

    /**
     * The filters a person may see for a project: their own and the shared ones.
     *
     * @return Collection<int, SavedFilter>
     */
    public static function savedFor(Organization $organization, Project $project, User $user): Collection
    {
        return $organization->savedFilters()
            ->where('scope', 'tasks')
            ->whereJsonContains('query', ['project_id' => $project->getKey()])
            ->where(fn (Builder $query) => $query->where('user_id', $user->getKey())->orWhere('is_shared', true))
            ->orderBy('name')
            ->orderBy('id')
            ->get();
    }
}
