<?php

namespace App\Support\Tasks;

use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use Illuminate\Support\Facades\Route;

/** Where a task is shown: its own page, or the project page until that exists. */
final class TaskPage
{
    public static function url(Organization $organization, Project $project, Task $task, string $fragment = ''): string
    {
        $url = Route::has('tasks.show')
            ? route('tasks.show', [$organization, $project, $task])
            : route('projects.show', [$organization, $project]);

        return $fragment === '' ? $url : $url.'#'.$fragment;
    }
}
