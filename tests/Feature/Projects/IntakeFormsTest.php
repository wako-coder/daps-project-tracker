<?php

namespace Tests\Feature\Projects;

use App\Enums\Role;
use App\Models\CustomField;
use App\Models\CustomFieldValue;
use App\Models\IntakeForm;
use App\Models\IntakeSubmission;
use App\Models\Label;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** Public forms that create a task in a project. */
class IntakeFormsTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private User $owner;

    private User $engineer;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        $this->organization = Organization::factory()->create(['name' => 'Gondar Builders']);
        $this->owner = $this->addMember($this->organization, User::factory()->create(), Role::Owner);
        $this->engineer = $this->addMember($this->organization, User::factory()->create(['name' => 'Site Engineer']));
        $this->project = Project::factory()->for($this->organization)->create();
    }

    private function url(string $suffix = ''): string
    {
        return "/orgs/{$this->organization->id}/projects/{$this->project->id}/forms{$suffix}";
    }

    private function makeForm(array $extra = []): IntakeForm
    {
        $this->actingAs($this->owner)->post($this->url(), $extra + ['title' => 'Report a defect', 'priority' => 'high', 'ask_contact' => 1])->assertSessionHasNoErrors();
        auth()->logout();

        return IntakeForm::latest('id')->firstOrFail();
    }

    public function test_anyone_with_the_link_sends_a_report_and_it_becomes_a_task(): void
    {
        $label = Label::factory()->for($this->organization)->create(['name' => 'Defect']);
        $floor = CustomField::forceCreate(['organization_id' => $this->organization->id, 'project_id' => $this->project->id, 'name' => 'Floor', 'type' => 'select', 'options' => ['G', 'G+1'], 'required' => true]);
        $this->project->automations()->forceCreate(['organization_id' => $this->organization->id, 'trigger' => 'task_created', 'action' => 'status', 'action_value' => 'in_progress']);
        $form = $this->makeForm(['intro' => 'Tell us what is wrong.', 'confirmation' => 'We will look at it today.', 'default_assignee_id' => $this->engineer->id, 'default_label_id' => $label->id, 'field_ids' => [$floor->id]]);

        $this->get("/f/{$form->token}")->assertOk()->assertSee('Report a defect')->assertSee('Gondar Builders')->assertSee('Tell us what is wrong.')->assertSee('Floor');

        $this->post("/f/{$form->token}", ['title' => 'Crack in the wall', 'description' => '<script>alert(1)</script> near the stairs', 'name' => 'Hanna', 'email' => 'hanna@client.et', 'custom' => [$floor->id => 'G+1']])
            ->assertRedirect("/f/{$form->token}");
        $this->get("/f/{$form->token}")->assertSee('We will look at it today.');

        $task = Task::firstOrFail();
        $this->assertSame(['Crack in the wall', 'high', $this->engineer->id, null], [$task->title, $task->priority->value, $task->assignee_id, $task->created_by]);
        $this->assertSame('in_progress', $task->fresh()->status->value, 'the project automation ran');
        $this->assertStringContainsString('Sent through the form "Report a defect" by Hanna <hanna@client.et>', $task->description);
        $this->assertSame(['Defect'], $task->labels()->pluck('name')->all());
        $this->assertSame('G+1', CustomFieldValue::where('task_id', $task->id)->value('value'));
        $this->assertSame(['Hanna', $task->id], [IntakeSubmission::firstOrFail()->submitter_name, IntakeSubmission::firstOrFail()->task_id]);

        // What the public typed is shown as text, never run.
        $this->actingAs($this->owner)->get("/orgs/{$this->organization->id}/projects/{$this->project->id}/tasks/{$task->id}")
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)->assertDontSee('<script>alert(1)</script>', false);
    }

    public function test_the_form_checks_what_is_sent_and_quietly_drops_bots(): void
    {
        $floor = CustomField::forceCreate(['organization_id' => $this->organization->id, 'project_id' => $this->project->id, 'name' => 'Floor', 'type' => 'select', 'options' => ['G'], 'required' => true]);
        $form = $this->makeForm(['field_ids' => [$floor->id]]);

        $this->post("/f/{$form->token}", ['title' => '', 'name' => '', 'email' => 'not-an-email', 'custom' => [$floor->id => 'Roof']])
            ->assertSessionHasErrors(['title', 'name', 'email', 'custom.'.$floor->id]);

        // The hidden field is filled in: looks accepted, makes nothing.
        $this->post("/f/{$form->token}", ['title' => 'Buy pills', 'name' => 'Bot', 'website' => 'http://spam.example', 'custom' => [$floor->id => 'G']])->assertRedirect();
        $this->assertSame(0, Task::count());
    }

    public function test_a_form_that_is_off_deleted_or_of_an_archived_project_is_not_found(): void
    {
        $form = $this->makeForm();
        $send = ['title' => 'Hello', 'name' => 'Hanna'];

        $this->actingAs($this->owner)->put($this->url("/{$form->id}"), ['active' => 0])->assertRedirect();
        auth()->logout();
        $this->get("/f/{$form->token}")->assertNotFound();
        $this->post("/f/{$form->token}", $send)->assertNotFound();

        $form->update(['active' => true]);
        $this->project->forceFill(['archived_at' => now(), 'status' => 'archived'])->save();
        $this->post("/f/{$form->token}", $send)->assertNotFound();

        $this->get('/f/'.str_repeat('z', 32))->assertNotFound();
        $this->assertSame(0, Task::count());
    }

    public function test_only_managers_set_up_forms_and_their_settings_are_checked(): void
    {
        $this->actingAs($this->engineer)->get($this->url())->assertForbidden();
        $this->post($this->url(), ['title' => 'Mine', 'priority' => 'low'])->assertForbidden();

        $outsider = User::factory()->create();
        $foreignLabel = Label::factory()->create();
        $this->actingAs($this->owner)->post($this->url(), ['title' => 'X', 'priority' => 'low', 'default_assignee_id' => $outsider->id])->assertSessionHasErrors('default_assignee_id');
        $this->post($this->url(), ['title' => 'X', 'priority' => 'low', 'default_label_id' => $foreignLabel->id])->assertSessionHasErrors('default_label_id');
        $this->post($this->url(), ['title' => 'X', 'priority' => 'low', 'field_ids' => [999999]])->assertSessionHasErrors('field_ids.0');
        $this->assertSame(0, IntakeForm::count());

        $form = $this->makeForm();
        $this->actingAs($this->owner)->get($this->url())->assertOk()->assertSee("/f/{$form->token}");
        $this->delete($this->url("/{$form->id}"))->assertRedirect();
        $this->assertSame(0, IntakeForm::count());
    }
}
