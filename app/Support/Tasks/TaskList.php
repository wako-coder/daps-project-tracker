<?php

namespace App\Support\Tasks;

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Models\Label;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * The data behind the task list on a project page (tasks/partials/list.blade.php):
 * which tasks to show for the filters in the query string, and the options
 * the filter controls offer.
 *
 * The query string is a contract shared with saved filters:
 *   status=todo|in_progress|done   priority=low|medium|high
 *   assignee=<user id>|me|none     label=<label id>   milestone=<milestone id>
 *   due=overdue|today|week         sort=number|due|priority|status
 * A value that is unknown, or an id that is not of this organization or
 * project, is ignored: the list then shows everything, never an error.
 */
final class TaskList
{
    public const DUE = ['overdue', 'today', 'week'];

    public const SORTS = ['number', 'due', 'priority', 'status'];

    /** @return array<string, mixed> view data */
    public static function forProject(Request $request, Project $project): array
    {
        $organization = $project->organization;
        $options = self::formOptions($organization, $project);
        $filters = self::filters($request, $options, $project);

        $tasks = self::sorted(self::filtered($project->tasks()->getQuery(), $filters, $request->user()?->getKey()), $filters['sort'])
            ->with(['assignee', 'parent'])
            ->paginate(25)->withQueryString();

        // Every row prints its reference, which needs the project's code.
        $tasks->each(function (Task $task) use ($project) {
            $task->setRelation('project', $project);
            $task->parent?->setRelation('project', $project);
        });
        self::loadLabels($tasks->getCollection());

        $listFields = $options['customFields']->where('show_in_list', true)->values();

        return [
            'tasks' => $tasks,
            'listFields' => $listFields,
            'listValues' => $listFields->isEmpty() ? [] : CustomFields::valuesOf($tasks->getCollection()),
            ...$options,
            'filters' => $filters,
            'filtered' => array_filter(array_diff_key($filters, ['sort' => 0])) !== [],
            'priority' => $filters['priority'],
        ];
    }

    /**
     * What the task forms and the filter offer to choose from.
     *
     * @return array<string, mixed>
     */
    public static function formOptions(Organization $organization, Project $project, ?Task $task = null): array
    {
        return [
            'statuses' => TaskStatus::cases(),
            'priorities' => TaskPriority::cases(),
            'members' => $organization->users()->orderBy('name')->get(['users.id', 'users.name']),
            'labels' => $organization->labels()->get(),
            'milestones' => $project->milestones()->get(),
            'customFields' => CustomFields::for($project),
            // Only for the edit page: tasks this one may become a subtask of.
            'parents' => $task === null ? collect() : $project->tasks()
                ->whereNull('parent_id')
                ->whereKeyNot($task->getKey())
                ->orderBy('number')
                ->get(['id', 'number', 'title', 'project_id'])
                ->each->setRelation('project', $project),
        ];
    }

    /**
     * Put each task's labels on it with one query. Task::labels() cannot be
     * eager loaded with with('labels'): it needs the task's organization.
     *
     * @param  Collection<int, Task>  $tasks
     */
    public static function loadLabels(Collection $tasks): void
    {
        $labels = $tasks->isEmpty() ? collect() : Label::query()
            ->join('label_task', 'label_task.label_id', '=', 'labels.id')
            ->whereIn('label_task.task_id', $tasks->modelKeys())
            ->orderBy('labels.name')
            ->get(['labels.*', 'label_task.task_id'])
            ->groupBy('task_id');

        $tasks->each(fn (Task $task) => $task->setRelation('labels', $labels->get($task->getKey(), new Collection)->values()));
    }

    /** Today in the signed-in user's time zone: due dates are calendar days, not moments. */
    public static function today(): CarbonImmutable
    {
        return CarbonImmutable::now(auth()->user()?->timezone ?: config('app.timezone'))->startOfDay();
    }

    /** Past its due date and not done, by the user's own calendar. */
    public static function isOverdue(Task $task): bool
    {
        return $task->due_date !== null
            && $task->status !== TaskStatus::Done
            && $task->due_date->toDateString() < self::today()->toDateString();
    }

    /**
     * The filters in the query string, each null when absent or not valid here.
     *
     * @param  array<string, mixed>  $options  from formOptions()
     * @return array{status: ?TaskStatus, priority: ?TaskPriority, assignee: ?string, label: ?int, milestone: ?int, due: ?string, sort: string, field: ?array}
     */
    private static function filters(Request $request, array $options, ?Project $project = null): array
    {
        // ?status[]=x arrives as an array; treat anything but a plain string as absent.
        $value = fn (string $key): string => is_string($request->query($key)) ? $request->query($key) : '';
        $id = fn (string $key): int => ctype_digit($value($key)) && strlen($value($key)) <= 18 ? (int) $value($key) : 0;

        $assignee = match (true) {
            in_array($value('assignee'), ['me', 'none'], true) => $value('assignee'),
            $options['members']->contains('id', $id('assignee')) => (string) $id('assignee'),
            default => null,
        };

        return [
            'status' => TaskStatus::tryFrom($value('status')),
            'priority' => TaskPriority::tryFrom($value('priority')),
            'assignee' => $assignee,
            'label' => $options['labels']->contains('id', $id('label')) ? $id('label') : null,
            'milestone' => $options['milestones']->contains('id', $id('milestone')) ? $id('milestone') : null,
            'due' => in_array($value('due'), self::DUE, true) ? $value('due') : null,
            'sort' => in_array($value('sort'), self::SORTS, true) ? $value('sort') : 'number',
            'field' => $project ? TaskFilterQuery::field($value('field'), $project, $options['customFields']) : null,
        ];
    }

    /** @param  array<string, mixed>  $filters */
    private static function filtered(Builder $tasks, array $filters, ?int $userId): Builder
    {
        $today = self::today()->toDateString();

        return $tasks
            ->when($filters['status'], fn (Builder $query, TaskStatus $status) => $query->where('status', $status))
            ->when($filters['priority'], fn (Builder $query, TaskPriority $priority) => $query->where('priority', $priority))
            ->when($filters['assignee'], fn (Builder $query, string $assignee) => match ($assignee) {
                'none' => $query->whereNull('assignee_id'),
                'me' => $query->where('assignee_id', $userId),
                default => $query->where('assignee_id', (int) $assignee),
            })
            ->when($filters['label'], fn (Builder $query, int $label) => $query->whereIn('id', DB::table('label_task')->select('task_id')->where('label_id', $label)))
            ->when($filters['milestone'], fn (Builder $query, int $milestone) => $query->where('milestone_id', $milestone))
            ->when($filters['field'] ?? null, function (Builder $query, array $field) {
                [$customField, $value] = $field;
                $having = DB::table('custom_field_values')->select('task_id')->where('custom_field_id', $customField->id);

                // An unticked checkbox has no stored value.
                return $customField->type === 'checkbox' && $value === '0'
                    ? $query->whereNotIn('id', $having->where('value', '1'))
                    : $query->whereIn('id', $having->where('value', $value));
            })
            ->when($filters['due'], fn (Builder $query, string $due) => match ($due) {
                'overdue' => $query->where('due_date', '<', $today)->where('status', '!=', TaskStatus::Done),
                'today' => $query->whereDate('due_date', $today),
                'week' => $query->whereBetween('due_date', [$today, self::today()->addDays(7)->toDateString()]),
            });
    }

    private static function sorted(Builder $tasks, string $sort): Builder
    {
        $tasks = match ($sort) {
            'due' => $tasks->orderByRaw('due_date ASC NULLS LAST'),
            'priority' => $tasks->orderByRaw("CASE priority WHEN 'high' THEN 0 WHEN 'medium' THEN 1 ELSE 2 END"),
            'status' => $tasks->orderByRaw("CASE status WHEN 'todo' THEN 0 WHEN 'in_progress' THEN 1 ELSE 2 END"),
            default => $tasks,
        };

        return $tasks->orderBy('number')->orderBy('id');
    }
}
