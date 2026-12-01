<?php

namespace App\Support;

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Models\Project;
use Illuminate\Http\Request;

/**
 * The data behind the task list on a project page (tasks/partials/list.blade.php):
 * which tasks to show for the filters in the query string, and the options
 * the filter controls offer.
 */
final class TaskList
{
    /** @return array<string, mixed> view data */
    public static function forProject(Request $request, Project $project): array
    {
        // An unknown ?priority= value shows every task rather than an error.
        $priority = TaskPriority::tryFrom((string) $request->query('priority'));

        return [
            'tasks' => $project->tasks()
                ->when($priority, fn ($query) => $query->where('priority', $priority))
                ->orderBy('id')
                ->paginate(25)->withQueryString(),
            'statuses' => TaskStatus::cases(),
            'priorities' => TaskPriority::cases(),
            'priority' => $priority,
        ];
    }
}
