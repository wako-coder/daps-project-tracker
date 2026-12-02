<?php

namespace App\Http\Controllers\Projects;

use App\Http\Controllers\Controller;
use App\Models\Milestone;
use App\Models\Organization;
use App\Models\Project;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Owner and admins only (see routes/tenant/projects.php). $milestone always
 * belongs to $project, and $project to $organization: scoped bindings look
 * each one up through its parent.
 */
class MilestoneController extends Controller
{
    public function store(Request $request, Organization $organization, Project $project): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'due_date' => ['nullable', 'date_format:Y-m-d'],
        ]);

        DB::transaction(function () use ($organization, $project, $data) {
            $milestone = $project->milestones()->create([
                'name' => $data['name'],
                'due_date' => $data['due_date'] ?? null,
                // New milestones go to the end of the list.
                'position' => (int) $project->milestones()->max('position') + 1,
            ]);

            Audit::record($organization, 'milestone.created', $milestone, [], $milestone->name, $project->getKey());
        });

        return $this->back($organization, $project, __('Milestone added.'));
    }

    /**
     * Only the fields the request carries are changed, so the done/not-done
     * toggle can send `completed` alone.
     */
    public function update(Request $request, Organization $organization, Project $project, Milestone $milestone): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'due_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'completed' => ['sometimes', 'boolean'],
        ]);

        DB::transaction(function () use ($organization, $project, $milestone, $data) {
            $milestone->fill(array_intersect_key($data, array_flip(['name', 'due_date'])));
            $changes = Audit::dirty($milestone);

            if (array_key_exists('completed', $data) && (bool) $data['completed'] !== ($milestone->completed_at !== null)) {
                $changes['completed'] = [$milestone->completed_at !== null, (bool) $data['completed']];
                $milestone->completed_at = $data['completed'] ? now() : null;
            }

            if ($changes !== []) {
                $milestone->save();
                Audit::record($organization, 'milestone.updated', $milestone, $changes, $milestone->name, $project->getKey());
            }
        });

        return $this->back($organization, $project, __('Milestone updated.'));
    }

    public function destroy(Organization $organization, Project $project, Milestone $milestone): RedirectResponse
    {
        DB::transaction(function () use ($organization, $project, $milestone) {
            // Its tasks stay: the foreign key clears their milestone_id.
            $milestone->delete();

            Audit::record($organization, 'milestone.deleted', $milestone, [], $milestone->name, $project->getKey());
        });

        return $this->back($organization, $project, __('Milestone deleted.'));
    }

    private function back(Organization $organization, Project $project, string $status): RedirectResponse
    {
        return redirect()
            ->to(route('projects.show', [$organization, $project]).'#milestones')
            ->with('status', $status);
    }
}
