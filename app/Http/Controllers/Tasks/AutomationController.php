<?php

namespace App\Http\Controllers\Tasks;

use App\Http\Controllers\Controller;
use App\Models\Automation;
use App\Models\Organization;
use App\Models\Project;
use App\Support\Tasks\Automations;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** A project's automations. Everyone can see them; admins and owners set them up. */
class AutomationController extends Controller
{
    public function index(Organization $organization, Project $project): View
    {
        return view('automations.index', [
            'organization' => $organization,
            'project' => $project,
            'rules' => $project->automations()->get(),
            'triggers' => Automations::triggerOptions(),
            'options' => Automations::actionOptions($project),
        ]);
    }

    public function store(Request $request, Organization $organization, Project $project): RedirectResponse
    {
        $options = Automations::actionOptions($project);

        $data = $request->validate([
            'trigger' => ['required', Rule::in(Automations::TRIGGERS)],
            'action' => ['required', Rule::in(Automations::ACTIONS)],
        ]);

        // The form has one list of values per action; take the one for the chosen action.
        $value = (string) $request->input('value_'.$data['action']);

        if (! array_key_exists($value, $options[$data['action']])) {
            throw ValidationException::withMessages(['value_'.$data['action'] => __('Choose what the automation should do.')]);
        }

        if ($project->automations()->count() >= Automations::LIMIT) {
            throw ValidationException::withMessages(['trigger' => __('A project can have up to :limit automations.', ['limit' => Automations::LIMIT])]);
        }

        $rule = $project->automations()->make($data + ['action_value' => $value]);
        $rule->created_by = $request->user()->id;
        $rule->save();

        return redirect()->route('automations.index', [$organization, $project])->with('status', __('Automation added.'));
    }

    public function update(Request $request, Organization $organization, Project $project, Automation $automation): RedirectResponse
    {
        $automation->update(['active' => $request->boolean('active')]);

        return redirect()->route('automations.index', [$organization, $project])
            ->with('status', $automation->active ? __('Automation turned on.') : __('Automation turned off.'));
    }

    public function destroy(Organization $organization, Project $project, Automation $automation): RedirectResponse
    {
        $automation->delete();

        return redirect()->route('automations.index', [$organization, $project])->with('status', __('Automation deleted.'));
    }
}
