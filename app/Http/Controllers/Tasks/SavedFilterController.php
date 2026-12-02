<?php

namespace App\Http\Controllers\Tasks;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Models\Project;
use App\Models\SavedFilter;
use App\Support\Audit;
use App\Support\Tasks\TaskFilterQuery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Saved task-list filters. Writers only (see routes/tenant/search.php).
 * $project and $savedFilter are resolved through $organization.
 */
class SavedFilterController extends Controller
{
    public function store(Request $request, Organization $organization, Project $project): RedirectResponse
    {
        $validated = $request->validateWithBag('savedFilter', [
            'name' => ['required', 'string', 'max:80'],
            'is_shared' => ['nullable', 'boolean'],
            ...TaskFilterQuery::rules($organization, $project),
        ]);

        $filters = TaskFilterQuery::clean($validated);

        if ($filters === []) {
            throw ValidationException::withMessages(['filter' => __('Choose at least one filter before saving it.')])->errorBag('savedFilter');
        }

        // Only the owner and admins may share a filter with everyone.
        $shared = $request->boolean('is_shared') && (bool) $request->user()->roleIn($organization)?->canManage();

        DB::transaction(function () use ($request, $organization, $project, $validated, $filters, $shared) {
            $filter = $organization->savedFilters()->make([
                'name' => $validated['name'],
                'scope' => 'tasks',
                'query' => ['project_id' => $project->getKey()] + $filters,
                'is_shared' => $shared,
            ]);
            $filter->user_id = $request->user()->getKey();
            $filter->save();

            if ($shared) {
                Audit::record($organization, 'saved_filter.shared', $filter, ['query' => $filters], $filter->name, $project->getKey());
            }
        });

        return redirect()
            ->route('projects.show', [$organization, $project] + $filters)
            ->with('status', __('Filter saved.'));
    }

    public function destroy(Request $request, Organization $organization, SavedFilter $savedFilter): RedirectResponse
    {
        $mine = $savedFilter->user_id === $request->user()->getKey();
        $manager = (bool) $request->user()->roleIn($organization)?->canManage();

        // Someone else's private filter does not exist as far as this person can tell.
        abort_unless($mine || $savedFilter->is_shared, 404);
        abort_unless($mine || $manager, 403);

        $projectId = Arr::get($savedFilter->query, 'project_id');

        DB::transaction(function () use ($organization, $savedFilter, $projectId) {
            if ($savedFilter->is_shared) {
                Audit::record($organization, 'saved_filter.deleted', $savedFilter, [], $savedFilter->name, is_int($projectId) ? $projectId : null);
            }

            $savedFilter->delete();
        });

        $project = is_int($projectId) ? $organization->projects()->find($projectId) : null;

        return ($project ? redirect()->route('projects.show', [$organization, $project]) : redirect()->route('organizations.show', $organization))
            ->with('status', __('Filter deleted.'));
    }
}
