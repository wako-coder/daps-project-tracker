<?php

namespace Tests\Feature\Tasks;

use App\Enums\Role;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Support\Tasks\Workload;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Who has how much work in the coming weeks. */
class WorkloadTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private User $owner;

    private User $almaz;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2027-01-06 09:00:00'); // a Wednesday
        $this->organization = Organization::factory()->create();
        $this->owner = $this->addMember($this->organization, User::factory()->create(['name' => 'Abebe Owner']), Role::Owner);
        $this->almaz = $this->addMember($this->organization, User::factory()->create(['name' => 'Almaz Bekele']));
        $this->addMember($this->organization, User::factory()->create(['name' => 'Vera Viewer']), Role::Viewer);
        $this->project = Project::factory()->for($this->organization)->create();
    }

    private function task(array $attributes): Task
    {
        return Task::factory()->for($this->project)->create($attributes + ['assignee_id' => $this->almaz->id, 'status' => 'todo']);
    }

    public function test_hours_are_added_up_by_week_against_capacity(): void
    {
        $this->organization->users()->updateExistingPivot($this->almaz->id, ['weekly_capacity_minutes' => 10 * 60]);
        $this->task(['due_date' => '2027-01-01', 'estimate_minutes' => 4 * 60]);   // overdue: counts this week
        $this->task(['due_date' => '2027-01-08', 'estimate_minutes' => 5 * 60]);   // this week
        $this->task(['due_date' => '2027-01-10', 'estimate_minutes' => null]);     // this week, no estimate: 1 h
        $this->task(['due_date' => '2027-01-13', 'estimate_minutes' => 8 * 60]);   // next week
        $this->task(['due_date' => '2027-01-14', 'estimate_minutes' => 9 * 60, 'status' => 'done']); // done: not counted
        $this->task(['due_date' => '2027-03-01', 'estimate_minutes' => 60]);       // beyond six weeks

        $rows = Workload::for($this->organization, CarbonImmutable::parse('2027-01-06'))['rows']->keyBy('member.name');

        $this->assertSame(['Abebe Owner', 'Almaz Bekele'], $rows->keys()->all(), 'viewers do not take tasks');
        $cells = $rows['Almaz Bekele']['cells'];
        $this->assertSame('2027-01-04', $cells[0]['week']->toDateString());
        $this->assertSame([3, 10 * 60, 'full'], [$cells[0]['tasks'], $cells[0]['minutes'], $cells[0]['level']], 'exactly at capacity is full, not over');
        $this->assertSame('over', Workload::level(10 * 60 + 1, 10 * 60));
        $this->assertSame('ok', Workload::level(7 * 60, 10 * 60));
        $this->assertSame([1, 8 * 60, 'full'], [$cells[1]['tasks'], $cells[1]['minutes'], $cells[1]['level']]);
        $this->assertSame(0, $cells[2]['tasks']);
        $this->assertSame(0, array_sum(array_column($rows['Abebe Owner']['cells'], 'tasks')));
    }

    public function test_a_manager_opens_a_week_and_moves_a_task_to_someone_else(): void
    {
        $task = $this->task(['title' => 'Order cement', 'due_date' => '2027-01-13', 'estimate_minutes' => 120]);

        // Time logged this week is shown beside the capacity.
        $this->project->timeEntries()->forceCreate(['organization_id' => $this->organization->id, 'user_id' => $this->almaz->id, 'spent_on' => '2027-01-05', 'minutes' => 150]);

        $this->actingAs($this->owner)->get("/orgs/{$this->organization->id}/workload")->assertOk()
            ->assertSee('2:30 h logged this week')
            ->assertSeeInOrder(['Almaz Bekele', '2:00', '1 task']);

        $this->get("/orgs/{$this->organization->id}/workload?member={$this->almaz->id}&week=2027-01-11")->assertOk()->assertSee('Order cement');

        $this->put("/orgs/{$this->organization->id}/workload/reassign", ['task_id' => $task->id, 'assignee_id' => $this->owner->id])->assertRedirect();
        $this->assertSame($this->owner->id, $task->fresh()->assignee_id);

        $viewer = $this->organization->users()->where('name', 'Vera Viewer')->first();
        $this->put("/orgs/{$this->organization->id}/workload/reassign", ['task_id' => $task->id, 'assignee_id' => $viewer->id])->assertSessionHasErrors('assignee_id');

        $this->put("/orgs/{$this->organization->id}/workload/capacity/{$this->almaz->id}", ['hours' => '37.5'])->assertRedirect();
        $this->assertSame(2250, (int) $this->organization->users()->whereKey($this->almaz->id)->first()->pivot->weekly_capacity_minutes);
    }

    public function test_members_see_the_workload_but_cannot_move_tasks_and_estimates_come_from_the_task_form(): void
    {
        $task = $this->task(['due_date' => '2027-01-13']);

        $this->actingAs($this->almaz)->get("/orgs/{$this->organization->id}/workload")->assertOk()->assertDontSee('Change hours');
        $this->put("/orgs/{$this->organization->id}/workload/reassign", ['task_id' => $task->id, 'assignee_id' => $this->owner->id])->assertForbidden();

        $this->put("/orgs/{$this->organization->id}/projects/{$this->project->id}/tasks/{$task->id}", [
            'title' => $task->title, 'estimated_cost' => '0', 'status' => 'todo', 'priority' => 'medium', 'estimate' => '1:30',
        ])->assertSessionHasNoErrors();
        $this->assertSame(90, $task->fresh()->estimate_minutes);

        $this->put("/orgs/{$this->organization->id}/projects/{$this->project->id}/tasks/{$task->id}", [
            'title' => $task->title, 'estimated_cost' => '0', 'status' => 'todo', 'priority' => 'medium', 'estimate' => 'a lot',
        ])->assertSessionHasErrors('estimate');
    }
}
