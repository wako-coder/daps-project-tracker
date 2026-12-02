<?php

namespace Tests\Feature\Tasks;

use App\Enums\Role;
use App\Enums\TaskStatus;
use App\Models\AuditEvent;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Links between tasks, and the timeline view. */
class TimelineTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private User $member;

    private Project $project;

    private Task $survey;

    private Task $digging;

    private Task $concrete;

    protected function setUp(): void
    {
        parent::setUp();

        $this->organization = Organization::factory()->create();
        $this->addMember($this->organization, User::factory()->create(), Role::Owner);
        $this->member = $this->addMember($this->organization, User::factory()->create());
        $this->project = Project::factory()->for($this->organization)->create(['name' => 'Bole Office']);
        $this->survey = Task::factory()->for($this->project)->create(['title' => 'Survey', 'start_date' => '2027-01-04', 'due_date' => '2027-01-08', 'status' => TaskStatus::Done]);
        $this->digging = Task::factory()->for($this->project)->create(['title' => 'Digging', 'start_date' => '2027-01-11', 'due_date' => '2027-01-22']);
        $this->concrete = Task::factory()->for($this->project)->create(['title' => 'Pour concrete', 'due_date' => '2027-01-29']);
    }

    private function link(Task $task, Task $prerequisite)
    {
        return $this->actingAs($this->member)->post("/orgs/{$this->organization->id}/projects/{$this->project->id}/tasks/{$task->id}/dependencies", ['depends_on_id' => $prerequisite->id]);
    }

    public function test_a_task_can_wait_for_another_and_both_pages_show_it(): void
    {
        $this->link($this->digging, $this->survey)->assertSessionHasNoErrors();
        $this->link($this->concrete, $this->digging)->assertSessionHasNoErrors();
        $this->link($this->concrete, $this->digging)->assertSessionHasNoErrors();

        $this->assertSame(2, DB::table('task_dependencies')->count(), 'Adding the same link twice keeps one.');
        $this->assertSame(['task.dependency_added', 'task.dependency_added'], AuditEvent::where('action', 'like', 'task.dependency%')->pluck('action')->all());

        $base = "/orgs/{$this->organization->id}/projects/{$this->project->id}/tasks";
        $this->get("{$base}/{$this->concrete->id}")->assertOk()
            ->assertSee('Waits for')->assertSee('Digging')->assertSee('Some of the tasks this one waits for are not done yet.');
        $this->get("{$base}/{$this->survey->id}")->assertOk()->assertSee('Waiting for this task')->assertSee('Digging');
    }

    public function test_loops_and_links_to_itself_are_refused(): void
    {
        $this->link($this->digging, $this->survey);
        $this->link($this->concrete, $this->digging);

        $this->link($this->survey, $this->concrete)->assertSessionHasErrors('depends_on_id');
        $this->link($this->survey, $this->survey)->assertSessionHasErrors('depends_on_id');

        $this->assertSame(2, DB::table('task_dependencies')->count());
    }

    public function test_tasks_of_another_project_or_organization_cannot_be_linked(): void
    {
        $otherProject = Task::factory()->for(Project::factory()->for($this->organization))->create();
        $otherOrganization = Task::factory()->create();

        $this->link($this->digging, $otherProject)->assertSessionHasErrors('depends_on_id');
        $this->link($this->digging, $otherOrganization)->assertSessionHasErrors('depends_on_id');

        $this->assertSame(0, DB::table('task_dependencies')->count());
    }

    public function test_a_link_can_be_removed_and_viewers_cannot_change_links(): void
    {
        $this->link($this->digging, $this->survey);
        $viewer = $this->addMember($this->organization, User::factory()->create(), Role::Viewer);
        $url = "/orgs/{$this->organization->id}/projects/{$this->project->id}/tasks/{$this->digging->id}/dependencies";

        $this->actingAs($viewer)->post($url, ['depends_on_id' => $this->concrete->id])->assertForbidden();
        $this->actingAs($viewer)->delete("{$url}/{$this->survey->id}")->assertForbidden();
        $this->actingAs($viewer)->get("/orgs/{$this->organization->id}/projects/{$this->project->id}/tasks/{$this->digging->id}")->assertOk()->assertDontSee('Add link');

        $this->actingAs($this->member)->delete("{$url}/{$this->survey->id}")->assertSessionHasNoErrors();
        $this->assertSame(0, DB::table('task_dependencies')->count());
    }

    public function test_the_timeline_places_tasks_by_their_dates(): void
    {
        $this->link($this->digging, $this->survey);
        Task::factory()->for($this->project)->create(['title' => 'Paperwork']);

        $response = $this->actingAs($this->member)->get("/orgs/{$this->organization->id}/projects/{$this->project->id}/timeline")->assertOk();

        $rows = $response->viewData('rows');
        $this->assertSame(['Survey', 'Digging', 'Pour concrete'], $rows->map(fn ($row) => $row['task']->title)->all());

        // Window: Monday 4 Jan to Sunday 31 Jan 2027, 28 days. Survey starts on day 0 and lasts 5 days.
        $this->assertEqualsWithDelta(0.0, $rows[0]['left'], 0.001);
        $this->assertEqualsWithDelta(5 / 28 * 100, $rows[0]['width'], 0.001);
        $this->assertEqualsWithDelta(7 / 28 * 100, $rows[1]['left'], 0.001);
        $this->assertSame(['Survey'], $rows[1]['waits_for']->pluck('title')->all());

        $response->assertSee('Not on the timeline (no dates)')->assertSee('Paperwork');
    }

    public function test_the_timeline_of_another_organization_is_not_found(): void
    {
        $outsider = User::factory()->create();
        $this->organizationWith($outsider);

        $this->actingAs($outsider)->get("/orgs/{$this->organization->id}/projects/{$this->project->id}/timeline")->assertNotFound();
    }
}
