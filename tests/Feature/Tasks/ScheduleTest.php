<?php

namespace Tests\Feature\Tasks;

use App\Enums\Role;
use App\Models\AuditEvent;
use App\Models\Organization;
use App\Models\Project;
use App\Models\ScheduleBaseline;
use App\Models\Task;
use App\Models\User;
use App\Support\Tasks\Dependencies;
use App\Support\Tasks\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Moving tasks on the timeline, the critical path, and baselines. */
class ScheduleTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private User $member;

    private Project $project;

    /** @var array<string, Task> */
    private array $t = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2027-01-01 09:00:00');
        $this->organization = $this->onPlan(Organization::factory()->create(), 'business');
        $this->member = $this->addMember($this->organization, User::factory()->create());
        $this->project = Project::factory()->for($this->organization)->create();

        // dig (1–5) → pour (6–10) → cure (11–20); paint (6–8) waits for dig too but has room.
        foreach (['dig' => ['2027-01-01', '2027-01-05'], 'pour' => ['2027-01-06', '2027-01-10'], 'cure' => ['2027-01-11', '2027-01-20'], 'paint' => ['2027-01-06', '2027-01-08']] as $key => [$start, $due]) {
            $this->t[$key] = Task::factory()->for($this->project)->create(['title' => ucfirst($key), 'start_date' => $start, 'due_date' => $due]);
        }
        Dependencies::add($this->t['pour'], $this->t['dig']);
        Dependencies::add($this->t['cure'], $this->t['pour']);
        Dependencies::add($this->t['paint'], $this->t['dig']);
    }

    private function dates(string $key): array
    {
        $task = $this->t[$key]->fresh();

        return [$task->start_date->toDateString(), $task->due_date->toDateString()];
    }

    public function test_slack_shows_the_critical_path(): void
    {
        $tasks = $this->project->tasks()->get();
        $slack = Schedule::slack($tasks, DB::table('task_dependencies')->get(['task_id', 'depends_on_id']));

        $this->assertSame(0, $slack[$this->t['dig']->id]);
        $this->assertSame(0, $slack[$this->t['pour']->id]);
        $this->assertSame(0, $slack[$this->t['cure']->id]);
        $this->assertSame(12, $slack[$this->t['paint']->id], 'paint can end as late as the finish, 20 Jan');

        $this->actingAs($this->member)->get("/orgs/{$this->organization->id}/projects/{$this->project->id}/timeline")->assertOk()
            ->assertSee('Critical: no room to slip')->assertSee('Can slip 12 days');
    }

    public function test_moving_a_task_later_offers_to_move_what_waits_for_it(): void
    {
        $url = "/orgs/{$this->organization->id}/projects/{$this->project->id}/timeline/{$this->t['dig']->id}";

        $this->actingAs($this->member)->put($url, ['start_date' => '2027-01-04', 'due_date' => '2027-01-08', 'shift_dependents' => 1])
            ->assertRedirect()->assertSessionHas('status', fn ($s) => str_contains($s, '3 tasks that wait for it'));

        $this->assertSame(['2027-01-04', '2027-01-08'], $this->dates('dig'));
        $this->assertSame(['2027-01-09', '2027-01-13'], $this->dates('pour'));
        $this->assertSame(['2027-01-14', '2027-01-23'], $this->dates('cure'));
        $this->assertSame(['2027-01-09', '2027-01-11'], $this->dates('paint'));
        $this->assertSame(4, AuditEvent::where('action', 'task.updated')->count(), 'each move is in the audit log');

        // Without shifting, only the task moves; moving earlier never moves others.
        $this->put($url, ['start_date' => '2027-01-10', 'due_date' => '2027-01-12'])->assertRedirect();
        $this->assertSame(['2027-01-09', '2027-01-13'], $this->dates('pour'));
        $this->put($url, ['start_date' => '2027-01-01', 'due_date' => '2027-01-02', 'shift_dependents' => 1])->assertRedirect();
        $this->assertSame(['2027-01-09', '2027-01-13'], $this->dates('pour'));

        $this->put($url, ['start_date' => '2027-01-10', 'due_date' => '2027-01-02'])->assertSessionHasErrors('due_date');
    }

    public function test_a_baseline_shows_how_far_the_finish_has_moved(): void
    {
        $base = "/orgs/{$this->organization->id}/projects/{$this->project->id}/timeline";
        $this->actingAs($this->member)->post("{$base}/baselines", ['name' => 'Contract plan'])->assertRedirect();
        $baseline = ScheduleBaseline::firstOrFail();
        $this->assertSame('2027-01-20', $baseline->finish_on->toDateString());
        $this->assertSame(['2027-01-11', '2027-01-20'], $baseline->dates[$this->t['cure']->id]);

        $this->t['cure']->update(['due_date' => '2027-01-27']);
        $this->assertSame(7, Schedule::slip($this->project, $baseline));
        $this->get($base)->assertSee('The finish is 7 days later than in Contract plan.');
        $this->get("{$base}?baseline=none")->assertDontSee('later than in');

        $this->delete("{$base}/baselines/{$baseline->id}")->assertRedirect();
        $this->assertSame(0, ScheduleBaseline::count());
    }

    public function test_viewers_cannot_move_tasks(): void
    {
        $viewer = $this->addMember($this->organization, User::factory()->create(), Role::Viewer);

        $this->actingAs($viewer)->get("/orgs/{$this->organization->id}/projects/{$this->project->id}/timeline")->assertOk()->assertDontSee('Save baseline');
        $this->put("/orgs/{$this->organization->id}/projects/{$this->project->id}/timeline/{$this->t['dig']->id}", ['start_date' => '2027-02-01', 'due_date' => '2027-02-02'])->assertForbidden();
        $this->assertSame(['2027-01-01', '2027-01-05'], $this->dates('dig'));
    }
}
