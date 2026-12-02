<?php

namespace App\Http\Controllers\Projects;

use App\Enums\TaskPriority;
use App\Http\Controllers\Controller;
use App\Models\IntakeForm;
use App\Models\Organization;
use App\Models\Project;
use App\Support\Tasks\CustomFields;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** A project's public forms. Managers only (see routes/tenant/intake.php). */
class IntakeFormController extends Controller
{
    public function index(Organization $organization, Project $project): View
    {
        return view('intake.index', [
            'organization' => $organization,
            'project' => $project,
            'forms' => IntakeForm::where('project_id', $project->id)->withCount('submissions')->latest('id')->get(),
            'fields' => CustomFields::for($project),
            'members' => $organization->users()->wherePivot('role', '!=', 'viewer')->orderBy('name')->get(['users.id', 'users.name']),
            'labels' => $organization->labels()->get(),
            'priorities' => TaskPriority::cases(),
        ]);
    }

    public function store(Request $request, Organization $organization, Project $project): RedirectResponse
    {
        $form = new IntakeForm($this->validated($request, $organization, $project) + ['active' => true]);
        $form->forceFill([
            'organization_id' => $organization->id,
            'project_id' => $project->id,
            'token' => Str::lower(Str::random(32)),
            'created_by' => $request->user()->id,
        ])->save();

        return back()->with('status', __('Form created. Share its link with the people who should use it.'));
    }

    public function update(Request $request, Organization $organization, Project $project, int $formId): RedirectResponse
    {
        $form = IntakeForm::where('project_id', $project->id)->findOrFail($formId);

        // The on/off switch sends only "active"; the edit form sends everything.
        $form->update($request->has('title')
            ? $this->validated($request, $organization, $project)
            : ['active' => $request->boolean('active')]);

        return back()->with('status', __('Form saved.'));
    }

    public function destroy(Organization $organization, Project $project, int $formId): RedirectResponse
    {
        IntakeForm::where('project_id', $project->id)->findOrFail($formId)->delete();

        return back()->with('status', __('Form deleted. The tasks it made stay.'));
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, Organization $organization, Project $project): array
    {
        $fieldIds = CustomFields::for($project)->modelKeys();

        $data = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'intro' => ['nullable', 'string', 'max:1000'],
            'confirmation' => ['nullable', 'string', 'max:500'],
            'priority' => ['required', Rule::enum(TaskPriority::class)],
            'default_assignee_id' => ['nullable', 'integer', Rule::exists('organization_user', 'user_id')->where('organization_id', $organization->id)->whereNot('role', 'viewer')],
            'default_label_id' => ['nullable', 'integer', Rule::exists('labels', 'id')->where('organization_id', $organization->id)],
            'field_ids' => ['nullable', 'array', 'max:25'],
            'field_ids.*' => ['integer', Rule::in($fieldIds)],
        ]);

        return ['field_ids' => array_values(array_map('intval', $data['field_ids'] ?? [])), 'ask_contact' => $request->boolean('ask_contact')] + $data;
    }
}
