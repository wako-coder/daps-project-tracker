<?php

namespace App\Http\Controllers\Projects;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Models\Project;
use App\Models\ProjectTemplate;
use App\Support\Projects\Templates;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** The organization's project templates: saved from a project, used when creating one. */
class ProjectTemplateController extends Controller
{
    public function index(Organization $organization): View
    {
        return view('projects.templates', [
            'organization' => $organization,
            'templates' => ProjectTemplate::with('organization')->orderBy('name')->get(),
            'builtIn' => collect(config('templates', []))->map(fn (array $t) => [
                'name' => Templates::text($t['name']),
                'description' => Templates::text($t['description'] ?? null),
                'tasks' => count($t['payload']['tasks'] ?? []),
            ]),
        ]);
    }

    public function store(Request $request, Organization $organization, Project $project): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:500'],
        ]);

        $template = new ProjectTemplate($data + ['payload' => Templates::capture($project)]);
        $template->created_by = $request->user()->id;
        $template->save();

        return redirect()->route('templates.index', $organization)
            ->with('status', __('Saved as the template ":name".', ['name' => $template->name]));
    }

    public function destroy(Organization $organization, int $templateId): RedirectResponse
    {
        ProjectTemplate::findOrFail($templateId)->delete();

        return redirect()->route('templates.index', $organization)->with('status', __('Template deleted. Projects made from it stay as they are.'));
    }
}
