<?php

namespace Tests\Feature\Projects;

use App\Enums\Role;
use App\Models\Goal;
use App\Models\GoalUpdate;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Support\Projects\Portfolio;
use App\Support\Tasks\Schedule;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Goals with check-ins, and the health of every project on one page. */
class GoalsAndPortfolioTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private User $owner;

    private User $almaz;

    private Project $hotel;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2027-03-01 09:00:00');
        $this->organization = $this->onPlan(Organization::factory()->create(), 'business');
        $this->owner = $this->addMember($this->organization, User::factory()->create(), Role::Owner);
        $this->almaz = $this->addMember($this->organization, User::factory()->create(['name' => 'Almaz Bekele']));
        $this->hotel = Project::factory()->for($this->organization)->create(['name' => 'Fasil Hotel', 'budget_santim' => 0]);
    }

    private function goalInput(array $extra = []): array
    {
        return $extra + ['title' => 'Finish the hotel', 'period_start' => '2027-01-01', 'period_end' => '2027-12-31', 'measure' => 'projects', 'owner_id' => $this->almaz->id, 'project_ids' => [$this->hotel->id]];
    }

    public function test_a_goal_measured_by_projects_follows_their_tasks(): void
    {
        Task::factory()->for($this->hotel)->count(3)->create(['status' => 'done']);
        Task::factory()->for($this->hotel)->create(['status' => 'todo']);

        $this->actingAs($this->owner)->post("/orgs/{$this->organization->id}/goals", $this->goalInput())->assertSessionHasNoErrors();
        $goal = Goal::firstOrFail();

        $this->assertSame(75, $goal->progress());
        $this->get("/orgs/{$this->organization->id}/goals")->assertOk()->assertSee('Finish the hotel')->assertSee('75%')->assertSee('On track');
        $this->get("/orgs/{$this->organization->id}/goals/{$goal->id}")->assertOk()->assertSee('Fasil Hotel')->assertSee('3 of 4 tasks');
    }

    public function test_the_owner_of_a_number_goal_checks_in_and_others_cannot(): void
    {
        $this->actingAs($this->owner)->post("/orgs/{$this->organization->id}/goals", $this->goalInput(['title' => 'Hand over buildings', 'measure' => 'number', 'target' => 4, 'unit' => 'buildings', 'project_ids' => []]))->assertSessionHasNoErrors();
        $goal = Goal::firstOrFail();
        $checkIn = "/orgs/{$this->organization->id}/goals/{$goal->id}/check-ins";

        $this->actingAs($this->almaz)->post($checkIn, ['status' => 'at_risk', 'value' => 1, 'note' => 'Permit for the second is late'])->assertRedirect();
        $this->assertSame([1, 'at_risk', 25], [$goal->fresh()->current, $goal->fresh()->status, $goal->fresh()->progress()]);
        $this->assertSame('Permit for the second is late', GoalUpdate::firstOrFail()->note);
        $this->get("/orgs/{$this->organization->id}/goals/{$goal->id}")->assertSee('Permit for the second is late')->assertSee('At risk')->assertSee('1 / 4');

        $this->post($checkIn, ['status' => 'on_track'])->assertSessionHasErrors('value');
        $this->post($checkIn, ['status' => 'great', 'value' => 2])->assertSessionHasErrors('status');

        $other = $this->addMember($this->organization, User::factory()->create());
        $this->actingAs($other)->post($checkIn, ['status' => 'done', 'value' => 4])->assertForbidden();
        $this->post("/orgs/{$this->organization->id}/goals", $this->goalInput())->assertForbidden();
        $this->delete("/orgs/{$this->organization->id}/goals/{$goal->id}")->assertForbidden();
    }

    public function test_a_goal_only_takes_members_and_projects_of_its_own_organization(): void
    {
        $foreignProject = Project::factory()->create();
        $outsider = User::factory()->create();

        $this->actingAs($this->owner);
        $this->post("/orgs/{$this->organization->id}/goals", $this->goalInput(['project_ids' => [$foreignProject->id]]))->assertSessionHasErrors('project_ids.0');
        $this->post("/orgs/{$this->organization->id}/goals", $this->goalInput(['owner_id' => $outsider->id]))->assertSessionHasErrors('owner_id');
        $this->post("/orgs/{$this->organization->id}/goals", $this->goalInput(['period_end' => '2026-12-31']))->assertSessionHasErrors('period_end');
        $this->post("/orgs/{$this->organization->id}/goals", $this->goalInput(['measure' => 'number']))->assertSessionHasErrors('target');
        $this->assertSame(0, Goal::count());
    }

    public function test_the_portfolio_lights_follow_schedule_budget_and_risks(): void
    {
        // Fasil Hotel: a task 10 days overdue, and an open high risk.
        Task::factory()->for($this->hotel)->create(['status' => 'todo', 'due_date' => '2027-02-19']);
        $this->hotel->risks()->forceCreate(['organization_id' => $this->organization->id, 'kind' => 'risk', 'title' => 'Cement shortage', 'likelihood' => 4, 'impact' => 4]);

        // Villa: on its baseline, nothing overdue, a medium risk.
        $villa = Project::factory()->for($this->organization)->create(['name' => 'Villa', 'budget_santim' => 0]);
        $task = Task::factory()->for($villa)->create(['status' => 'in_progress', 'start_date' => '2027-03-01', 'due_date' => '2027-03-20']);
        Schedule::saveBaseline($villa, 'Plan', $this->owner);
        $villa->risks()->forceCreate(['organization_id' => $this->organization->id, 'kind' => 'risk', 'title' => 'Rain', 'likelihood' => 3, 'impact' => 3]);

        // An archived project is left out.
        Project::factory()->for($this->organization)->create(['name' => 'Old job', 'status' => 'archived', 'archived_at' => now()]);

        $rows = Portfolio::for($this->organization, CarbonImmutable::parse('2027-03-01'))->keyBy(fn ($row) => $row['project']->name);
        $this->assertSame(['Fasil Hotel', 'Villa'], $rows->keys()->all());
        $this->assertSame(['red', 1, 'red', 1], [$rows['Fasil Hotel']['schedule'], $rows['Fasil Hotel']['overdue'], $rows['Fasil Hotel']['risks'], $rows['Fasil Hotel']['high_risks']]);
        $this->assertSame(['green', 0, 'amber', 'green'], [$rows['Villa']['schedule'], $rows['Villa']['slip'], $rows['Villa']['risks'], $rows['Villa']['budget']]);

        // The villa slips three days past its baseline: amber.
        $task->update(['due_date' => '2027-03-23']);
        $rows = Portfolio::for($this->organization, CarbonImmutable::parse('2027-03-01'))->keyBy(fn ($row) => $row['project']->name);
        $this->assertSame(['amber', 3], [$rows['Villa']['schedule'], $rows['Villa']['slip']]);

        $this->actingAs($this->almaz)->get("/orgs/{$this->organization->id}/portfolio")->assertOk()
            ->assertSeeInOrder(['Fasil Hotel', 'Act', '1 task overdue', 'Villa', 'Watch', '3 days later than planned'])
            ->assertDontSee('Old job');
    }
}
