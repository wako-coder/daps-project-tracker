<?php

namespace App\Http\Controllers\Projects;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Support\LiveChanges;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Has this project or task changed? Asked every 20 seconds by its page. */
class LiveChangesController extends Controller
{
    public function project(Request $request, Organization $organization, Project $project): JsonResponse
    {
        return $this->answer($request, LiveChanges::forProject($project));
    }

    public function task(Request $request, Organization $organization, Project $project, Task $task): JsonResponse
    {
        return $this->answer($request, LiveChanges::forTask($task));
    }

    /** @param  array{stamp: string, by: ?string, by_id: ?int}  $changes */
    private function answer(Request $request, array $changes): JsonResponse
    {
        return response()->json([
            'stamp' => $changes['stamp'],
            'by' => $changes['by'],
            // The person's own change (from another tab) needs no notice.
            'mine' => $changes['by_id'] !== null && $changes['by_id'] === $request->user()->id,
        ])->header('Cache-Control', 'no-store');
    }
}
