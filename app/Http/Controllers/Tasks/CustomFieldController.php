<?php

namespace App\Http\Controllers\Tasks;

use App\Http\Controllers\Controller;
use App\Models\CustomField;
use App\Models\CustomFieldValue;
use App\Models\Organization;
use App\Models\Project;
use App\Support\Tasks\CustomFields;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * The task fields of a project: its own, and the organization's (on every
 * project). Everyone can see them; admins and owners set them up. A field's
 * type and reach are fixed once made, so stored values always fit.
 */
class CustomFieldController extends Controller
{
    public function index(Organization $organization, Project $project): View
    {
        $fields = CustomFields::for($project);

        return view('custom-fields.index', [
            'organization' => $organization,
            'project' => $project,
            'fields' => $fields,
            'types' => CustomFields::typeOptions(),
            'usage' => CustomFieldValue::whereIn('custom_field_id', $fields->modelKeys())
                ->selectRaw('custom_field_id, count(*) as tasks')->groupBy('custom_field_id')->pluck('tasks', 'custom_field_id'),
        ]);
    }

    public function store(Request $request, Organization $organization, Project $project): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'type' => ['required', Rule::in(CustomField::TYPES)],
            'options' => ['nullable', 'required_if:type,select', 'string', 'max:2000'],
            'every_project' => ['boolean'],
        ], ['options.required_if' => __('List the choices, one per line.')]);

        $existing = CustomFields::for($project);

        if ($existing->count() >= CustomFields::LIMIT) {
            throw ValidationException::withMessages(['name' => __('A project can have up to :limit fields.', ['limit' => CustomFields::LIMIT])]);
        }

        $this->ensureNewName($data['name'], $existing);

        $field = new CustomField([
            'name' => $data['name'],
            'type' => $data['type'],
            'options' => $data['type'] === 'select' ? $this->options($data['options']) : null,
            'required' => $data['type'] !== 'checkbox' && $request->boolean('required'),
            'show_in_list' => $request->boolean('show_in_list'),
            'position' => (int) $existing->max('position') + 1,
        ]);
        $field->organization_id = $organization->id;
        $field->project_id = $request->boolean('every_project') ? null : $project->id;
        $field->save();

        return redirect()->route('custom-fields.index', [$organization, $project])->with('status', __('Field added.'));
    }

    public function update(Request $request, Organization $organization, Project $project, int $fieldId): RedirectResponse
    {
        $field = $this->find($project, $fieldId);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'options' => [$field->type === 'select' ? 'required' : 'nullable', 'string', 'max:2000'],
        ]);

        $this->ensureNewName($data['name'], CustomFields::for($project)->except($field->id));

        $changes = [
            'name' => $data['name'],
            'required' => $field->type !== 'checkbox' && $request->boolean('required'),
            'show_in_list' => $request->boolean('show_in_list'),
        ];

        if ($field->type === 'select') {
            $options = $this->options($data['options']);

            // A choice some tasks have cannot be taken away; those tasks would lose it unseen.
            $inUse = CustomFieldValue::where('custom_field_id', $field->id)->whereNotIn('value', $options)->distinct()->pluck('value');
            if ($inUse->isNotEmpty()) {
                throw ValidationException::withMessages(['options' => __('Some tasks have :choices. Change those tasks first, or keep the choice.', ['choices' => $inUse->implode(', ')])]);
            }

            $changes['options'] = $options;
        }

        $field->update($changes);

        return redirect()->route('custom-fields.index', [$organization, $project])->with('status', __('Field saved.'));
    }

    /** Move a field one place up or down. */
    public function move(Request $request, Organization $organization, Project $project, int $fieldId): RedirectResponse
    {
        $field = $this->find($project, $fieldId);
        $fields = CustomFields::for($project)->values();
        $index = $fields->search(fn (CustomField $f) => $f->is($field));
        $other = $fields->get($request->input('direction') === 'up' ? $index - 1 : $index + 1);

        if ($other !== null) {
            DB::transaction(function () use ($fields, $field, $other) {
                // Renumber all, then swap, so equal positions never leave the order undecided.
                $fields->each(fn (CustomField $f, int $i) => $f->position === $i ? null : $f->forceFill(['position' => $i])->saveQuietly());
                [$a, $b] = [$field->position, $other->position];
                $field->forceFill(['position' => $b])->saveQuietly();
                $other->forceFill(['position' => $a])->saveQuietly();
            });
        }

        return redirect()->route('custom-fields.index', [$organization, $project]);
    }

    public function destroy(Organization $organization, Project $project, int $fieldId): RedirectResponse
    {
        $this->find($project, $fieldId)->delete();

        return redirect()->route('custom-fields.index', [$organization, $project])->with('status', __('Field deleted, with its values.'));
    }

    /** A field this project's tasks have; 404 otherwise. */
    private function find(Project $project, int $fieldId): CustomField
    {
        return CustomField::forProject($project)->whereKey($fieldId)->firstOrFail();
    }

    /** @return list<string> */
    private function options(?string $text): array
    {
        $options = collect(preg_split('/\R/', (string) $text))->map(fn ($o) => trim($o))->filter(fn ($o) => $o !== '')->unique()->values();

        if ($options->isEmpty() || $options->count() > CustomFields::OPTION_LIMIT || $options->contains(fn ($o) => mb_strlen($o) > 100)) {
            throw ValidationException::withMessages(['options' => __('List between 1 and :limit choices, one per line, each up to 100 characters.', ['limit' => CustomFields::OPTION_LIMIT])]);
        }

        return $options->all();
    }

    private function ensureNewName(string $name, $fields): void
    {
        if ($fields->contains(fn (CustomField $f) => mb_strtolower($f->name) === mb_strtolower(trim($name)))) {
            throw ValidationException::withMessages(['name' => __('This project already has a field with that name.')]);
        }
    }
}
