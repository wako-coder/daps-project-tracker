<?php

namespace Tests\Feature\Tasks;

use App\Enums\Role;
use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The calendar and "My tasks". */
class TaskViewsTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private User $member;

    private User $viewer;

    private Project $project;

    private Organization $other;

    private User $outsider;

    protected function setUp(): void
    {
        parent::setUp();

        // Thursday 10 December 2026, noon in Addis Ababa.
        $this->travelTo('2026-12-10 09:00:00');

        $this->organization = Organization::factory()->create();
        $this->member = $this->addMember($this->organization, User::factory()->create(), Role::Member);
        $this->viewer = $this->addMember($this->organization, User::factory()->create(), Role::Viewer);
        $this->project = Project::factory()->for($this->organization)->create(['name' => 'Bole Road', 'code' => 'BOR']);

        $this->outsider = User::factory()->create();
        $this->other = $this->organizationWith($this->outsider);
    }

    private function calendar(string $query = ''): string
    {
        return "/orgs/{$this->organization->id}/projects/{$this->project->id}/calendar{$query}";
    }

    private function task(array $attributes, ?Project $project = null): Task
    {
        return Task::factory()->for($project ?? $this->project)->create($attributes);
    }

    // ---- Calendar -----------------------------------------------------------------

    public function test_the_calendar_shows_the_current_month_with_tasks_on_their_due_dates(): void
    {
        $due = $this->task(['title' => 'Pour slab', 'due_date' => '2026-12-15']);
        $this->task(['title' => 'Order steel', 'due_date' => '2026-12-01']);
        $this->task(['title' => 'January job', 'due_date' => '2027-01-20']);
        $this->task(['title' => 'Whenever job']);
        $this->task(['title' => 'Sibling project job', 'due_date' => '2026-12-15'], Project::factory()->for($this->organization)->create());

        $page = $this->actingAs($this->viewer)->get($this->calendar())->assertOk();

        $page->assertSee('December 2026')
            ->assertSeeInOrder(['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'])
            ->assertSee('Pour slab')
            ->assertSee('Order steel')
            ->assertSee("/tasks/{$due->id}")
            ->assertDontSee('January job')
            ->assertDontSee('Sibling project job')
            ->assertSee('aria-current="date"', false)
            ->assertSeeInOrder(['No due date', 'Whenever job'])
            ->assertSee('month=2026-11')
            ->assertSee('month=2027-01');

        // Weeks start on Monday: 30 November to 3 January, five whole weeks.
        $weeks = $page->viewData('weeks');
        $this->assertCount(5, $weeks);
        $this->assertSame('2026-11-30', $weeks[0][0]->toDateString());
        $this->assertSame('2027-01-03', $weeks[4][6]->toDateString());
        $this->assertSame('2026-12-10', $page->viewData('today'));
        $this->assertSame(['2026-12-01', '2026-12-15'], $page->viewData('due')->keys()->all());
    }

    public function test_the_calendar_moves_between_months(): void
    {
        $this->task(['title' => 'Pour slab', 'due_date' => '2026-12-15']);
        $this->task(['title' => 'January job', 'due_date' => '2027-01-20']);

        $this->actingAs($this->member);

        $this->get($this->calendar('?month=2027-01'))
            ->assertOk()
            ->assertSee('January 2027')
            ->assertSee('January job')
            ->assertDontSee('Pour slab')
            ->assertDontSee('aria-current="date"', false)
            ->assertSee('month=2026-12')
            ->assertSee('month=2027-02');

        $this->get($this->calendar('?month=2026-11'))
            ->assertOk()
            ->assertSee('November 2026')
            ->assertDontSee('Pour slab')
            ->assertSee('No tasks are due this month.');
    }

    public function test_an_invalid_month_falls_back_to_the_current_month(): void
    {
        $this->actingAs($this->member);

        foreach (['2026-13', '2026-00', 'next', '2026-1', '99999-01', '0000-01', '2026-12-01', 'month[]=2026-11'] as $month) {
            $query = str_contains($month, '=') ? "?{$month}" : "?month={$month}";

            $this->get($this->calendar($query))->assertOk()->assertSee('December 2026');
        }
    }

    public function test_an_outsider_cannot_open_the_calendar(): void
    {
        $this->task(['title' => 'Pour slab', 'due_date' => '2026-12-15']);

        $this->actingAs($this->outsider)->get($this->calendar())->assertNotFound()->assertDontSee('Pour slab');
    }

    // ---- My tasks -----------------------------------------------------------------

    public function test_my_tasks_groups_my_open_tasks_by_due_date(): void
    {
        $mine = ['assignee_id' => $this->member->id];
        $second = Project::factory()->for($this->organization)->create(['name' => 'Second Site', 'code' => 'SEC']);

        $overdue = $this->task(['title' => 'Late one', 'due_date' => '2026-12-09', 'priority' => TaskPriority::High] + $mine);
        $this->task(['title' => 'Today one', 'due_date' => '2026-12-10'] + $mine);
        $this->task(['title' => 'Week one', 'due_date' => '2026-12-17'] + $mine, $second);
        $this->task(['title' => 'Later one', 'due_date' => '2026-12-18'] + $mine);
        $this->task(['title' => 'Undated one'] + $mine);

        // Not mine to see here: done, someone else's, nobody's, another organization's.
        $this->task(['title' => 'Finished one', 'due_date' => '2026-12-01', 'status' => TaskStatus::Done] + $mine);
        $this->task(['title' => 'Colleague one', 'assignee_id' => $this->viewer->id]);
        $this->task(['title' => 'Nobody one']);
        $elsewhere = $this->organizationWith($this->member);
        Task::factory()->for(Project::factory()->for($elsewhere))->create(['title' => 'Elsewhere one', 'assignee_id' => $this->member->id]);

        $page = $this->actingAs($this->member)->get("/orgs/{$this->organization->id}/my-tasks")->assertOk();

        $page->assertSeeInOrder(['Overdue', 'Late one', 'Today', 'Today one', 'This week', 'Week one', 'Later', 'Later one', 'No due date', 'Undated one'])
            ->assertSee("BOR-{$overdue->number}")
            ->assertSee('SEC-1')
            ->assertSee('Second Site')
            ->assertSee('9 Dec 2026')
            ->assertSee('High')
            ->assertSee("/orgs/{$this->organization->id}/projects/{$this->project->id}/tasks/{$overdue->id}")
            ->assertDontSee('Finished one')
            ->assertDontSee('Colleague one')
            ->assertDontSee('Nobody one')
            ->assertDontSee('Elsewhere one');

        $this->assertSame(['overdue', 'today', 'week', 'later', 'none'], $page->viewData('groups')->keys()->all());
        $this->assertSame([1, 1, 1, 1, 1], $page->viewData('groups')->map->count()->values()->all());
    }

    public function test_my_tasks_has_an_empty_state_and_is_closed_to_outsiders(): void
    {
        $this->task(['title' => 'Colleague one', 'assignee_id' => $this->member->id]);

        $this->actingAs($this->viewer)->get("/orgs/{$this->organization->id}/my-tasks")
            ->assertOk()
            ->assertSee('No open tasks are assigned to you.')
            ->assertDontSee('Colleague one');

        $this->actingAs($this->outsider)->get("/orgs/{$this->organization->id}/my-tasks")->assertNotFound();
    }
}
