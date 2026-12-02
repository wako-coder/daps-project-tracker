<?php

namespace App\Http\Controllers\Tasks;

use App\Http\Controllers\Controller;
use App\Models\Label;
use App\Models\Organization;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * The organization's labels. Owner and admins only (see routes/tenant/tasks.php).
 * $label always belongs to $organization: the binding is scoped.
 */
class LabelController extends Controller
{
    public function index(Organization $organization): View
    {
        return view('labels.index', [
            'organization' => $organization,
            'labels' => $organization->labels()->paginate(25),
            'uses' => DB::table('label_task')->selectRaw('label_id, count(*) as total')->groupBy('label_id')->pluck('total', 'label_id'),
        ]);
    }

    public function store(Request $request, Organization $organization): RedirectResponse
    {
        $attributes = $this->validated($request, $organization);

        DB::transaction(function () use ($organization, $attributes) {
            $label = $organization->labels()->create($attributes);

            Audit::record($organization, 'label.created', $label, [], $label->name);
        });

        return redirect()->route('labels.index', $organization)->with('status', __('Label added.'));
    }

    public function update(Request $request, Organization $organization, Label $label): RedirectResponse
    {
        $attributes = $this->validated($request, $organization, $label);

        DB::transaction(function () use ($organization, $label, $attributes) {
            $label->fill($attributes);
            $changes = Audit::dirty($label);
            $label->save();

            if ($changes !== []) {
                Audit::record($organization, 'label.updated', $label, $changes, $label->name);
            }
        });

        return redirect()->route('labels.index', $organization)->with('status', __('Label updated.'));
    }

    public function destroy(Organization $organization, Label $label): RedirectResponse
    {
        DB::transaction(function () use ($organization, $label) {
            // The database removes the label from its tasks (label_task cascades).
            $label->delete();

            Audit::record($organization, 'label.deleted', $label, [], $label->name);
        });

        return redirect()->route('labels.index', $organization)->with('status', __('Label deleted.'));
    }

    /** @return array{name: string, color: string} */
    private function validated(Request $request, Organization $organization, ?Label $label = null): array
    {
        // Each row of the list is its own form, so a row's errors go in a bag of its own.
        $attributes = $request->validateWithBag($label ? 'label'.$label->getKey() : 'default', [
            'name' => [
                'required', 'string', 'max:50',
                Rule::unique('labels', 'name')->where('organization_id', $organization->getKey())->ignore($label),
            ],
            'color' => ['required', 'string', 'regex:/\A#[0-9a-fA-F]{6}\z/'],
        ], [
            'name.unique' => __('This organization already has a label with that name.'),
            'color.regex' => __('Choose a colour in the form #rrggbb.'),
        ]);

        return ['name' => $attributes['name'], 'color' => strtolower($attributes['color'])];
    }
}
