<?php

namespace Tests\Feature\Tasks;

use App\Enums\Role;
use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Models\AuditEvent;
use App\Models\Automation;
use App\Models\Label;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Notifications\ActivityNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** A project's "when this happens to a task, do that" rules. */
class AutomationsTest extends TestCase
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
        $this->member = $this->addMember($this->organization, User::factory()->create(['name' => 'Almaz Bekele']));
        $this->project = Project::factory()->for($this->organization)->create();
    }

    private function url(string $suffix = ''): string
    {
        return "/orgs/{$this->organization->id}/projects/{$this->project->id}/automations{$suffix}";
    }

    public function test_an_owner_adds_a_rule_and_it_assigns_new_tasks_and_tells_the_assignee(): void
    {
        Notification::fake();
        $label = Label::factory()->for($this->organization)->create(['name' => 'site']);

        $this->actingAs($this->owner)->post($this->url(), ['trigger' => 'task_created', 'action' => 'assign', 'value_assign' => $this->member->id])
            ->assertRedirect($this->url())->assertSessionHasNoErrors();
        $this->post($this->url(), ['trigger' => 'task_created', 'action' => 'label', 'value_label' => $label->id])->assertSessionHasNoErrors();

        $this->get($this->url())->assertOk()->assertSee('When a task is created, assign it to Almaz Bekele');

        $this->post("/orgs/{$this->organization->id}/projects/{$this->project->id}/tasks", [
            'title' => 'Pour the foundation', 'status' => 'todo', 'priority' => 'medium', 'estimated_cost' => '0', 'labels' => [],
        ])->assertSessionHasNoErrors();

        $task = Task::where('title', 'Pour the foundation')->firstOrFail();
        $this->assertSame($this->member->id, $task->assignee_id);
        $this->assertSame(['site'], $task->labels()->pluck('name')->all());
        Notification::assertSentTo($this->member, ActivityNotification::class);

        $credited = AuditEvent::where('subject_id', $task->id)->where('action', 'task.updated')->firstOrFail();
        $this->assertSame('When a task is created, assign it to Almaz Bekele', $credited->changes['via_automation']);
        $this->get("/orgs/{$this->organization->id}/projects/{$this->project->id}/tasks/{$task->id}")
            ->assertSee('made by the automation &quot;When a task is created, assign it to Almaz Bekele&quot;', false)
            ->assertDontSee('via_automation');
        $this->assertSame(1, Automation::orderBy('id')->first()->runs);

        // The last run is shown in the reader's time zone (Addis Ababa is UTC+3).
        $this->owner->forceFill(['timezone' => 'Africa/Addis_Ababa'])->save();
        Automation::query()->update(['last_run_at' => '2026-12-02 07:01:00']);
        $this->actingAs($this->owner->fresh())->get($this->url())->assertSee('2 Dec 2026 10:01');
    }

    public function test_status_and_priority_rules_run_and_do_not_set_off_each_other(): void
    {
        $this->project->automations()->forceCreate(['organization_id' => $this->organization->id, 'trigger' => 'status_done', 'action' => 'priority', 'action_value' => 'low']);
        $this->project->automations()->forceCreate(['organization_id' => $this->organization->id, 'trigger' => 'priority_high', 'action' => 'status', 'action_value' => 'in_progress']);
        // Would loop if rule changes set off rules: done -> in progress -> ...
        $this->project->automations()->forceCreate(['organization_id' => $this->organization->id, 'trigger' => 'status_in_progress', 'action' => 'status', 'action_value' => 'done']);

        $this->actingAs($this->member);
        $task = Task::factory()->for($this->project)->create(['status' => 'todo', 'priority' => 'medium']);

        $task->update(['priority' => TaskPriority::High]);
        $this->assertSame(TaskStatus::InProgress, $task->fresh()->status, 'high priority moves it to in progress, and stops there');

        $task->refresh()->update(['status' => TaskStatus::Done]);
        $this->assertSame(TaskPriority::Low, $task->fresh()->priority);
        $this->assertNotNull($task->fresh()->completed_at);
    }

    public function test_a_rule_that_is_off_does_nothing_and_a_removed_assignee_is_skipped(): void
    {
        $this->actingAs($this->owner);
        $rule = $this->project->automations()->forceCreate(['organization_id' => $this->organization->id, 'trigger' => 'task_created', 'action' => 'priority', 'action_value' => 'high']);

        $this->put($this->url("/{$rule->id}"), ['active' => 0])->assertRedirect();
        $this->assertSame(TaskPriority::Medium, Task::factory()->for($this->project)->create(['priority' => 'medium'])->fresh()->priority);

        $rule->update(['active' => true, 'action' => 'assign', 'action_value' => (string) User::factory()->create()->id]);
        $this->assertNull(Task::factory()->for($this->project)->create(['assignee_id' => null])->fresh()->assignee_id, 'not a member, so not assigned');
    }

    public function test_only_admins_and_owners_change_rules_and_values_are_checked(): void
    {
        $this->actingAs($this->member)->get($this->url())->assertOk()->assertSee('Admins and owners set up automations.');
        $this->post($this->url(), ['trigger' => 'task_created', 'action' => 'priority', 'value_priority' => 'high'])->assertForbidden();

        $outsider = User::factory()->create();
        $foreignLabel = Label::factory()->create();
        $this->actingAs($this->owner);
        $this->post($this->url(), ['trigger' => 'task_created', 'action' => 'assign', 'value_assign' => $outsider->id])->assertSessionHasErrors('value_assign');
        $this->post($this->url(), ['trigger' => 'task_created', 'action' => 'label', 'value_label' => $foreignLabel->id])->assertSessionHasErrors('value_label');
        $this->post($this->url(), ['trigger' => 'whenever', 'action' => 'priority', 'value_priority' => 'high'])->assertSessionHasErrors('trigger');

        $this->assertSame(0, Automation::count());
    }
}
