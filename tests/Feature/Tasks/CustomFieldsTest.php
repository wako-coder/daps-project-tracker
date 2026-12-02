<?php

namespace Tests\Feature\Tasks;

use App\Enums\Role;
use App\Models\ApiToken;
use App\Models\AuditEvent;
use App\Models\CustomField;
use App\Models\CustomFieldValue;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Support\Tasks\CustomFields;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Task fields a team defines for itself. */
class CustomFieldsTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private User $owner;

    private User $member;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();

        $this->organization = Organization::factory()->create();
        $this->owner = $this->addMember($this->organization, User::factory()->create(), Role::Owner);
        $this->member = $this->addMember($this->organization, User::factory()->create());
        $this->project = Project::factory()->for($this->organization)->create(['code' => 'FHE']);
    }

    private function projectUrl(string $suffix = ''): string
    {
        return "/orgs/{$this->organization->id}/projects/{$this->project->id}{$suffix}";
    }

    /** @return array<string, CustomField> */
    private function makeFields(): array
    {
        $this->actingAs($this->owner);
        $this->post($this->projectUrl('/fields'), ['name' => 'Contractor', 'type' => 'text', 'show_in_list' => 1])->assertSessionHasNoErrors();
        $this->post($this->projectUrl('/fields'), ['name' => 'Floor', 'type' => 'select', 'options' => "Ground\nFirst\nSecond", 'required' => 1, 'show_in_list' => 1])->assertSessionHasNoErrors();
        $this->post($this->projectUrl('/fields'), ['name' => 'Area m2', 'type' => 'number'])->assertSessionHasNoErrors();
        $this->post($this->projectUrl('/fields'), ['name' => 'Inspected on', 'type' => 'date'])->assertSessionHasNoErrors();
        $this->post($this->projectUrl('/fields'), ['name' => 'Permit', 'type' => 'checkbox', 'every_project' => 1])->assertSessionHasNoErrors();

        return CustomField::all()->keyBy('name')->all();
    }

    private function taskInput(array $custom, array $extra = []): array
    {
        return ['title' => 'Pour slab', 'estimated_cost' => '0', 'status' => 'todo', 'priority' => 'medium', 'labels_shown' => 1, 'custom_shown' => 1, 'custom' => $custom] + $extra;
    }

    public function test_fields_are_filled_in_on_the_task_form_and_shown_on_the_task_and_in_the_list(): void
    {
        $f = $this->makeFields();
        $this->assertNull($f['Permit']->project_id, 'a field for every project');

        $this->actingAs($this->member)->post($this->projectUrl('/tasks'), $this->taskInput([
            $f['Contractor']->id => 'Abay Construction', $f['Floor']->id => 'First', $f['Area m2']->id => '120.50',
            $f['Inspected on']->id => '2027-01-04', $f['Permit']->id => '1',
        ]))->assertSessionHasNoErrors();

        $task = Task::where('title', 'Pour slab')->firstOrFail();
        $this->assertSame([$f['Contractor']->id => 'Abay Construction', $f['Floor']->id => 'First', $f['Area m2']->id => '120.5', $f['Inspected on']->id => '2027-01-04', $f['Permit']->id => '1'],
            collect(CustomFields::values($task))->sortKeys()->all());

        $this->get($this->projectUrl("/tasks/{$task->id}"))->assertOk()
            ->assertSeeInOrder(['Contractor', 'Abay Construction', 'Floor', 'First', 'Area m2', '120.5', 'Inspected on', '4 Jan 2027', 'Permit', 'Yes']);

        // The list shows the fields marked for it, and filters on a choice.
        Task::factory()->for($this->project)->create(['title' => 'Other task']);
        $this->get($this->projectUrl())->assertOk()->assertSeeInOrder(['Contractor', 'Floor'])->assertSee('Abay Construction');
        $this->get($this->projectUrl('?field='.$f['Floor']->id.':First'))->assertSee('Pour slab')->assertDontSee('Other task');
        $this->get($this->projectUrl('?field='.$f['Permit']->id.':0'))->assertSee('Other task')->assertDontSee('Pour slab');

        // Clearing a value removes it, and every change is in the task's history.
        $this->put($this->projectUrl("/tasks/{$task->id}"), $this->taskInput([$f['Floor']->id => 'Second', $f['Permit']->id => '0']))->assertSessionHasNoErrors();
        $this->assertSame('Second', CustomFieldValue::where('task_id', $task->id)->where('custom_field_id', $f['Floor']->id)->value('value'));
        $this->assertFalse(CustomFieldValue::where('task_id', $task->id)->where('custom_field_id', $f['Contractor']->id)->exists());
        $event = AuditEvent::where('subject_id', $task->id)->where('action', 'task.updated')->latest('id')->firstOrFail();
        $this->assertSame(['First', 'Second'], $event->changes['Floor']);
        $this->assertSame(['Yes', null], $event->changes['Permit']);
    }

    public function test_values_are_checked_by_type_and_required_fields_must_be_filled(): void
    {
        $f = $this->makeFields();
        $this->actingAs($this->member);

        $this->post($this->projectUrl('/tasks'), $this->taskInput([$f['Floor']->id => 'Roof', $f['Area m2']->id => 'big', $f['Inspected on']->id => '04/01/2027']))
            ->assertSessionHasErrors(['custom.'.$f['Floor']->id, 'custom.'.$f['Area m2']->id, 'custom.'.$f['Inspected on']->id]);
        $this->post($this->projectUrl('/tasks'), $this->taskInput([]))->assertSessionHasErrors('custom.'.$f['Floor']->id);
        $this->assertSame(0, Task::count());

        // The quick-add form does not show the fields, so it is not held up by them.
        $this->post($this->projectUrl('/tasks'), ['title' => 'Quick', 'estimated_cost' => '0', 'status' => 'todo', 'priority' => 'medium'])->assertSessionHasNoErrors();
        $this->assertSame(1, Task::count());
    }

    public function test_managers_set_up_fields_and_a_choice_in_use_cannot_be_taken_away(): void
    {
        $f = $this->makeFields();
        $task = Task::factory()->for($this->project)->create();
        CustomFieldValue::create(['task_id' => $task->id, 'custom_field_id' => $f['Floor']->id, 'value' => 'First']);

        $this->put($this->projectUrl('/fields/'.$f['Floor']->id), ['name' => 'Level', 'options' => "Ground\nSecond"])->assertSessionHasErrors('options');
        $this->put($this->projectUrl('/fields/'.$f['Floor']->id), ['name' => 'Level', 'options' => "Ground\nFirst\nSecond\nRoof"])->assertSessionHasNoErrors();
        $this->assertSame(['Ground', 'First', 'Second', 'Roof'], $f['Floor']->fresh()->options);
        $this->assertSame('Level', $f['Floor']->fresh()->name);

        $this->post($this->projectUrl('/fields'), ['name' => 'level', 'type' => 'text'])->assertSessionHasErrors('name');
        $this->post($this->projectUrl('/fields'), ['name' => 'Rooms', 'type' => 'select', 'options' => ''])->assertSessionHasErrors('options');

        $this->post($this->projectUrl('/fields/'.$f['Permit']->id.'/move'), ['direction' => 'up'])->assertRedirect();
        $this->assertSame(['Contractor', 'Level', 'Area m2', 'Permit', 'Inspected on'], CustomFields::for($this->project)->pluck('name')->all());

        $this->delete($this->projectUrl('/fields/'.$f['Floor']->id))->assertRedirect();
        $this->assertSame(0, CustomFieldValue::count());

        $this->actingAs($this->member)->get($this->projectUrl('/fields'))->assertOk()->assertSee('Admins and owners set up task fields.');
        $this->post($this->projectUrl('/fields'), ['name' => 'Sneaky', 'type' => 'text'])->assertForbidden();
    }

    public function test_a_project_field_is_not_on_other_projects_and_ids_of_other_projects_are_refused(): void
    {
        $f = $this->makeFields();
        $other = Project::factory()->for($this->organization)->create();

        $this->get("/orgs/{$this->organization->id}/projects/{$other->id}/fields")->assertOk()->assertSee('<strong>Permit</strong>', false)->assertDontSee('<strong>Contractor</strong>', false);
        $this->delete("/orgs/{$this->organization->id}/projects/{$other->id}/fields/".$f['Contractor']->id)->assertNotFound();
        $this->assertNotNull($f['Contractor']->fresh());
    }

    public function test_the_api_reads_and_writes_fields_by_name(): void
    {
        $f = $this->makeFields();
        $this->onPlan($this->organization, 'business');
        $plain = 'pt_'.Str::random(48);
        ApiToken::forceCreate(['organization_id' => $this->organization->id, 'name' => 'ERP', 'prefix' => substr($plain, 0, 10), 'token_hash' => hash('sha256', $plain), 'ability' => 'write']);
        $headers = ['Authorization' => "Bearer {$plain}", 'Accept' => 'application/json'];

        $created = $this->postJson("/api/v1/projects/{$this->project->id}/tasks", ['title' => 'From ERP', 'estimated_cost_santim' => 0, 'fields' => ['floor' => 'Ground', 'Area m2' => 30, 'Permit' => true]], $headers)
            ->assertCreated()->json('data');
        $this->assertSame(['Contractor' => null, 'Floor' => 'Ground', 'Area m2' => 30, 'Inspected on' => null, 'Permit' => true], $created['fields']);

        $this->postJson("/api/v1/projects/{$this->project->id}/tasks", ['title' => 'No floor', 'estimated_cost_santim' => 0], $headers)->assertUnprocessable();
        $this->patchJson("/api/v1/projects/{$this->project->id}/tasks/{$created['id']}", ['fields' => ['Colour' => 'red']], $headers)->assertUnprocessable();
        $this->patchJson("/api/v1/projects/{$this->project->id}/tasks/{$created['id']}", ['fields' => ['Contractor' => 'Abay']], $headers)
            ->assertOk()->assertJsonPath('data.fields.Contractor', 'Abay')->assertJsonPath('data.fields.Floor', 'Ground');

        $this->getJson("/api/v1/projects/{$this->project->id}/tasks", $headers)->assertOk()->assertJsonPath('data.0.fields.Contractor', 'Abay');
    }
}
