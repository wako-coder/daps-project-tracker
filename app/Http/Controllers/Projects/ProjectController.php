<?php

namespace App\Http\Controllers\Projects;

use App\Enums\ProjectStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Projects\ProjectRequest;
use App\Models\Organization;
use App\Models\Project;
use App\Support\Billing\PlanLimits;
use App\Support\Projects\Templates;
use App\Support\Tasks\TaskList;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * $project always belongs to $organization: the route group uses scoped
 * bindings, so it is looked up through $organization->projects().
 */
class ProjectController extends Controller
{
    public function index(Request $request, Organization $organization): View
    {
        // Unknown filter values are ignored rather than rejected.
        $status = is_string($request->query('status')) ? ProjectStatus::tryFrom($request->query('status')) : null;
        $search = is_string($request->query('q')) ? trim(mb_substr($request->query('q'), 0, 100)) : '';

        $projects = $organization->projects()
            ->withCostTotals()
            ->withCount('tasks')
            ->with('manager')
            // With no status chosen, archived projects stay out of the way.
            ->when($status, fn (Builder $query) => $query->where('status', $status->value), fn (Builder $query) => $query->where('status', '!=', ProjectStatus::Archived->value))
            ->when($search !== '', function (Builder $query) use ($search) {
                $like = '%'.addcslashes($search, '\\%_').'%';

                $query->where(fn (Builder $either) => $either->where('name', 'ilike', $like)->orWhere('code', 'ilike', $like));
            })
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(25)
            ->withQueryString();

        return view('projects.index', [
            'organization' => $organization,
            'projects' => $projects,
            'statuses' => ProjectStatus::cases(),
            'status' => $status,
            'search' => $search,
        ]);
    }

    public function show(Request $request, Organization $organization, Project $project): View
    {
        return view('projects.show', [
            'organization' => $organization,
            // The budget figures always cover the whole project; filters only narrow the task list.
            'project' => $organization->projects()->withCostTotals()->findOrFail($project->getKey()),
            ...TaskList::forProject($request, $project),
        ]);
    }

    /** The project's set-up: details, task fields, automations, sharing, archive and delete. */
    public function settings(Organization $organization, Project $project): View
    {
        return view('projects.settings', ['organization' => $organization, 'project' => $project]);
    }

    public function create(Organization $organization): View
    {
        return $this->form($organization, new Project);
    }

    public function store(ProjectRequest $request, Organization $organization): RedirectResponse
    {
        PlanLimits::for($organization)->ensureCanAddProject();

        $templates = PlanLimits::for($organization)->allows('templates') ? Templates::choices() : collect();
        $request->validate(['template' => ['nullable', Rule::in($templates->keys()->all())]], ['template.in' => __('Choose one of the templates.')]);
        $template = $request->filled('template') ? $templates[$request->input('template')] : null;

        $project = $organization->projects()->make($request->attributesForModel());

        DB::transaction(function () use ($project, $template, $request) {
            $this->save($project);

            if ($template !== null) {
                Templates::apply($project, $template['payload'], $template['name'], $request->user());
            }
        });

        return redirect()
            ->route('projects.show', [$organization, $project])
            ->with('status', __('Project created.'));
    }

    public function edit(Organization $organization, Project $project): View
    {
        return $this->form($organization, $project);
    }

    public function update(ProjectRequest $request, Organization $organization, Project $project): RedirectResponse
    {
        $this->save($project->fill($request->attributesForModel()));

        return redirect()
            ->route('projects.show', [$organization, $project])
            ->with('status', __('Project updated.'));
    }

    public function destroy(Organization $organization, Project $project): RedirectResponse
    {
        $project->delete();

        return redirect()
            ->route('organizations.show', $organization)
            ->with('status', __('Project deleted.'));
    }

    public function archive(Organization $organization, Project $project): RedirectResponse
    {
        $project->status = ProjectStatus::Archived;
        $this->save($project);

        return redirect()
            ->route('projects.show', [$organization, $project])
            ->with('status', __('Project archived.'));
    }

    public function unarchive(Organization $organization, Project $project): RedirectResponse
    {
        // Only an archived project is reopened; any other status is left as it is.
        if ($project->isArchived()) {
            PlanLimits::for($organization)->ensureCanAddProject();

            $project->status = ProjectStatus::Active;
            $this->save($project);
        }

        return redirect()
            ->route('projects.show', [$organization, $project])
            ->with('status', __('Project restored.'));
    }

    private function form(Organization $organization, Project $project): View
    {
        return view('projects.form', [
            'organization' => $organization,
            'project' => $project,
            'statuses' => ProjectStatus::cases(),
            'members' => $organization->users()->orderBy('name')->get(),
            // Only a new project starts from a template.
            'templates' => $project->exists || ! PlanLimits::for($organization)->allows('templates') ? collect() : Templates::choices(),
        ]);
    }

    /**
     * Saves the project with archived_at kept in step with its status, whether
     * the status came from the archive buttons or from the form. The audit
     * entry is written by the model in the same transaction.
     */
    private function save(Project $project): void
    {
        if (! $project->isArchived()) {
            $project->archived_at = null;
        } elseif ($project->archived_at === null) {
            $project->archived_at = now();
        }

        DB::transaction(fn () => $project->save());
    }
}
