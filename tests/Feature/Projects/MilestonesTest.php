<?php

namespace Tests\Feature\Projects;

use App\Enums\Role;
use App\Models\AuditEvent;
use App\Models\Milestone;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MilestonesTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private Project $project;

    private User $admin;

    private User $member;

    private User $viewer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->organization = Organization::factory()->create();
        $this->admin = $this->addMember($this->organization, User::factory()->create(), Role::Admin);
        $this->member = $this->addMember($this->organization, User::factory()->create(), Role::Member);
        $this->viewer = $this->addMember($this->organization, User::factory()->create(), Role::Viewer);
        $this->project = Project::factory()->for($this->organization)->create(['name' => 'Bole Office']);
    }

    private function url(string $path = '', ?Project $project = null): string
    {
        $project ??= $this->project;

        return "/orgs/{$project->organization_id}/projects/{$project->id}{$path}";
    }

    private function milestone(array $attributes = [], ?Project $project = null): Milestone
    {
        return Milestone::factory()->for($project ?? $this->project)->create($attributes);
    }

    /** @return list<string> */
    private function milestoneActions(): array
    {
        return AuditEvent::where('organization_id', $this->organization->id)->where('action', 'like', 'milestone.%')->orderBy('id')->pluck('action')->all();
    }

    public function test_a_manager_can_add_a_milestone(): void
    {
        $this->actingAs($this->admin)
            ->post($this->url('/milestones'), ['name' => 'Foundation', 'due_date' => '2027-02-01'])
            ->assertRedirect($this->url().'#milestones')
            ->assertSessionHas('status', 'Milestone added.');

        $this->post($this->url('/milestones'), ['name' => 'Roof'])->assertSessionHasNoErrors();

        [$first, $second] = $this->project->milestones()->get()->all();
        $this->assertSame('Foundation', $first->name);
        $this->assertSame('2027-02-01', $first->due_date->toDateString());
        $this->assertNull($first->completed_at);
        $this->assertSame($this->organization->id, $first->organization_id);
        $this->assertSame('Roof', $second->name);
        $this->assertNull($second->due_date);
        $this->assertGreaterThan($first->position, $second->position);

        $event = AuditEvent::where('action', 'milestone.created')->orderBy('id')->first();
        $this->assertSame($this->organization->id, $event->organization_id);
        $this->assertSame($this->project->id, $event->project_id);
        $this->assertSame($this->admin->id, $event->actor_id);
        $this->assertSame('milestone', $event->subject_type);
        $this->assertSame($first->id, $event->subject_id);
        $this->assertSame('Foundation', $event->subject_label);
    }

    public function test_a_milestone_needs_a_name_and_a_real_date(): void
    {
        $this->actingAs($this->admin);

        $this->post($this->url('/milestones'), ['name' => ''])->assertSessionHasErrors('name');
        $this->post($this->url('/milestones'), ['name' => str_repeat('a', 256)])->assertSessionHasErrors('name');
        $this->post($this->url('/milestones'), ['name' => 'Roof', 'due_date' => 'soon'])->assertSessionHasErrors('due_date');

        $milestone = $this->milestone(['name' => 'Foundation']);
        $this->put($this->url("/milestones/{$milestone->id}"), ['name' => ''])->assertSessionHasErrors('name');
        $this->put($this->url("/milestones/{$milestone->id}"), ['completed' => 'maybe'])->assertSessionHasErrors('completed');

        $this->assertSame(1, Milestone::count());
        $this->assertSame('Foundation', $milestone->fresh()->name);
        $this->assertSame([], $this->milestoneActions());
    }

    public function test_a_manager_can_rename_and_reschedule_a_milestone(): void
    {
        $milestone = $this->milestone(['name' => 'Foundation', 'due_date' => '2027-02-01']);

        $this->actingAs($this->admin)
            ->put($this->url("/milestones/{$milestone->id}"), ['name' => 'Foundations', 'due_date' => '2027-02-15'])
            ->assertRedirect($this->url().'#milestones')
            ->assertSessionHas('status', 'Milestone updated.');

        $milestone->refresh();
        $this->assertSame('Foundations', $milestone->name);
        $this->assertSame('2027-02-15', $milestone->due_date->toDateString());
        $this->assertNull($milestone->completed_at);

        $event = AuditEvent::where('action', 'milestone.updated')->sole();
        $this->assertSame($this->project->id, $event->project_id);
        $this->assertSame(['Foundation', 'Foundations'], $event->changes['name']);
        $this->assertArrayHasKey('due_date', $event->changes);

        // An empty due date clears it; a request that changes nothing records nothing.
        $this->put($this->url("/milestones/{$milestone->id}"), ['name' => 'Foundations', 'due_date' => ''])->assertSessionHasNoErrors();
        $this->assertNull($milestone->fresh()->due_date);

        $this->put($this->url("/milestones/{$milestone->id}"), ['name' => 'Foundations', 'due_date' => ''])->assertSessionHasNoErrors();
        $this->assertSame(['milestone.updated', 'milestone.updated'], $this->milestoneActions());
    }

    public function test_a_manager_can_mark_a_milestone_done_and_not_done(): void
    {
        $milestone = $this->milestone(['name' => 'Foundation', 'due_date' => '2027-02-01']);

        $this->actingAs($this->admin)
            ->put($this->url("/milestones/{$milestone->id}"), ['completed' => '1'])
            ->assertSessionHasNoErrors();

        $milestone->refresh();
        $this->assertNotNull($milestone->completed_at);
        // The toggle sends nothing else, so nothing else changes.
        $this->assertSame('Foundation', $milestone->name);
        $this->assertSame('2027-02-01', $milestone->due_date->toDateString());

        $this->assertSame([false, true], AuditEvent::where('action', 'milestone.updated')->sole()->changes['completed']);

        $this->put($this->url("/milestones/{$milestone->id}"), ['completed' => '0'])->assertSessionHasNoErrors();
        $this->assertNull($milestone->fresh()->completed_at);
        $this->assertSame(['milestone.updated', 'milestone.updated'], $this->milestoneActions());
    }

    public function test_a_manager_can_delete_a_milestone_and_its_tasks_are_kept(): void
    {
        $milestone = $this->milestone(['name' => 'Foundation']);
        $task = Task::factory()->for($this->project)->create(['milestone_id' => $milestone->id]);

        $this->actingAs($this->admin)
            ->delete($this->url("/milestones/{$milestone->id}"))
            ->assertRedirect($this->url().'#milestones')
            ->assertSessionHas('status', 'Milestone deleted.');

        $this->assertModelMissing($milestone);
        $this->assertModelExists($task);
        $this->assertNull($task->fresh()->milestone_id);

        $event = AuditEvent::where('action', 'milestone.deleted')->sole();
        $this->assertSame($this->project->id, $event->project_id);
        $this->assertSame('Foundation', $event->subject_label);
        $this->assertSame($this->admin->id, $event->actor_id);
    }

    public function test_members_and_viewers_can_see_milestones_but_not_change_them(): void
    {
        $milestone = $this->milestone(['name' => 'Foundation']);

        foreach ([$this->member, $this->viewer] as $user) {
            $this->actingAs($user);

            $this->get($this->url())->assertOk()->assertSee('Foundation')->assertDontSee('Add milestone')->assertDontSee('Mark as done');

            $this->post($this->url('/milestones'), ['name' => 'Sneaky'])->assertForbidden();
            $this->put($this->url("/milestones/{$milestone->id}"), ['name' => 'Sneaky', 'completed' => '1'])->assertForbidden();
            $this->delete($this->url("/milestones/{$milestone->id}"))->assertForbidden();
        }

        $this->assertSame(1, Milestone::count());
        $this->assertSame('Foundation', $milestone->fresh()->name);
        $this->assertNull($milestone->fresh()->completed_at);
        $this->assertSame([], $this->milestoneActions());
    }

    public function test_the_overview_lists_milestones_with_progress_and_marks_overdue_ones(): void
    {
        $late = $this->milestone(['name' => 'Foundation', 'due_date' => now()->subDays(3)->toDateString()]);
        $this->milestone(['name' => 'Roof', 'due_date' => now()->addDays(30)->toDateString()]);
        $this->milestone(['name' => 'Permits', 'due_date' => now()->subDays(10)->toDateString(), 'completed_at' => now()]);

        Task::factory()->for($this->project)->count(2)->create(['milestone_id' => $late->id, 'status' => 'done']);
        Task::factory()->for($this->project)->create(['milestone_id' => $late->id, 'status' => 'todo']);
        Task::factory()->for($this->project)->create(['status' => 'done']);

        $response = $this->actingAs($this->admin)->get($this->url())->assertOk();

        $response->assertSeeInOrder(['Foundation', 'Overdue', '2 of 3 tasks done', 'Roof', '0 of 0 tasks done', 'Permits', 'Done']);
        // Once in the milestone list (the task list's filter also offers an "Overdue" choice).
        $this->assertSame(1, substr_count($response->getContent(), '<span class="badge priority-high">Overdue<'));
        $response->assertSee('Mark as done')->assertSee('Mark as not done')->assertSee('Add milestone');
    }

    public function test_a_milestone_of_another_project_is_not_found(): void
    {
        $otherProject = Project::factory()->for($this->organization)->create();
        $elsewhere = $this->milestone(['name' => 'Elsewhere'], $otherProject);

        $this->actingAs($this->admin);

        $this->put($this->url("/milestones/{$elsewhere->id}"), ['name' => 'Hijacked', 'completed' => '1'])->assertNotFound();
        $this->delete($this->url("/milestones/{$elsewhere->id}"))->assertNotFound();

        $this->assertSame('Elsewhere', $elsewhere->fresh()->name);
        $this->assertNull($elsewhere->fresh()->completed_at);
    }

    public function test_a_milestone_of_another_organization_is_not_found(): void
    {
        $foreignProject = Project::factory()->create();
        $foreign = $this->milestone(['name' => 'Foreign'], $foreignProject);

        $this->actingAs($this->admin);

        // Under my own project's URL.
        $this->put($this->url("/milestones/{$foreign->id}"), ['name' => 'Hijacked'])->assertNotFound();
        $this->delete($this->url("/milestones/{$foreign->id}"))->assertNotFound();

        // Under its real URL: I am not a member there.
        $this->post($this->url('/milestones', $foreignProject), ['name' => 'Planted'])->assertNotFound();
        $this->put($this->url("/milestones/{$foreign->id}", $foreignProject), ['name' => 'Hijacked'])->assertNotFound();
        $this->delete($this->url("/milestones/{$foreign->id}", $foreignProject))->assertNotFound();

        // Their project id under my organization.
        $this->post("/orgs/{$this->organization->id}/projects/{$foreignProject->id}/milestones", ['name' => 'Planted'])->assertNotFound();

        $this->assertSame('Foreign', $foreign->fresh()->name);
        $this->assertSame(1, Milestone::count());
    }

    public function test_the_project_of_a_new_milestone_cannot_be_chosen_through_the_form(): void
    {
        $otherProject = Project::factory()->create();

        $this->actingAs($this->admin)
            ->post($this->url('/milestones'), ['name' => 'Planted', 'project_id' => $otherProject->id, 'organization_id' => $otherProject->organization_id])
            ->assertSessionHasNoErrors();

        $milestone = Milestone::sole();
        $this->assertSame($this->project->id, $milestone->project_id);
        $this->assertSame($this->organization->id, $milestone->organization_id);
    }
}
