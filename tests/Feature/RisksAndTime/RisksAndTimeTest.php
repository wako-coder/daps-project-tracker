<?php

namespace Tests\Feature\RisksAndTime;

use App\Enums\Role;
use App\Models\AuditEvent;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Risk;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\User;
use App\Support\Budget\Budget;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The register of risks and issues, and time logging with labour cost. */
class RisksAndTimeTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private User $owner;

    private User $member;

    private User $viewer;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();

        $this->organization = Organization::factory()->create();
        $this->owner = $this->addMember($this->organization, User::factory()->create(), Role::Owner);
        $this->member = $this->addMember($this->organization, User::factory()->create(['name' => 'Kebede Tadesse']));
        $this->viewer = $this->addMember($this->organization, User::factory()->create(), Role::Viewer);
        $this->project = Project::factory()->for($this->organization)->create(['budget_santim' => 100_000_00]);
    }

    private function url(string $path): string
    {
        return "/orgs/{$this->organization->id}/projects/{$this->project->id}{$path}";
    }

    // ---- Risks

    public function test_risks_and_issues_are_scored_listed_and_closed(): void
    {
        $this->actingAs($this->member);

        $this->post($this->url('/risks'), ['kind' => 'risk', 'title' => 'Cement price rise', 'likelihood' => 4, 'impact' => 4, 'owner_id' => $this->owner->id])->assertSessionHasNoErrors();
        $this->post($this->url('/risks'), ['kind' => 'issue', 'title' => 'Crane broken', 'impact' => 2])->assertSessionHasNoErrors();
        $this->post($this->url('/risks'), ['kind' => 'risk', 'title' => 'Rain delay', 'likelihood' => 2, 'impact' => 2])->assertSessionHasNoErrors();

        $crane = Risk::where('title', 'Crane broken')->sole();
        $this->assertSame([5, 10, 'medium'], [$crane->likelihood, $crane->score(), $crane->level()], 'An issue is already happening.');

        $response = $this->get($this->url('/risks'))->assertOk();
        $response->assertSeeInOrder(['Cement price rise', 'Crane broken', 'Rain delay']);
        $this->assertSame(['high' => 1, 'medium' => 1, 'low' => 1, 'issues' => 1], $response->viewData('counts'));

        $rain = Risk::where('title', 'Rain delay')->sole();
        $this->put($this->url("/risks/{$rain->id}"), ['kind' => 'risk', 'title' => 'Rain delay', 'likelihood' => 2, 'impact' => 2, 'status' => 'closed'])->assertSessionHasNoErrors();
        $this->assertNotNull($rain->fresh()->closed_at);
        $this->get($this->url('/risks'))->assertDontSee('Rain delay');
        $this->get($this->url('/risks?closed=1'))->assertSee('Rain delay');

        $this->assertSame(['risk.created', 'risk.created', 'risk.created', 'risk.updated'], AuditEvent::where('action', 'like', 'risk.%')->orderBy('id')->pluck('action')->all());
    }

    public function test_risk_input_is_checked_and_viewers_only_read(): void
    {
        $stranger = User::factory()->create();
        $this->actingAs($this->member);

        $this->post($this->url('/risks'), ['kind' => 'risk', 'title' => '', 'likelihood' => 9, 'impact' => 0])->assertSessionHasErrors(['title', 'likelihood', 'impact']);
        $this->post($this->url('/risks'), ['kind' => 'risk', 'title' => 'X', 'likelihood' => 1, 'impact' => 1, 'owner_id' => $stranger->id])->assertSessionHasErrors('owner_id');

        $this->actingAs($this->viewer)->get($this->url('/risks'))->assertOk()->assertDontSee('Add to the register');
        $this->actingAs($this->viewer)->post($this->url('/risks'), ['kind' => 'risk', 'title' => 'X', 'likelihood' => 1, 'impact' => 1])->assertForbidden();
        $this->assertSame(0, Risk::count());
    }

    public function test_a_risk_of_another_project_is_not_found(): void
    {
        $other = Project::factory()->for($this->organization)->create();
        $risk = $other->risks()->forceCreate(['organization_id' => $this->organization->id, 'kind' => 'risk', 'title' => 'Theirs', 'likelihood' => 1, 'impact' => 1]);

        $this->actingAs($this->member)->get($this->url("/risks/{$risk->id}/edit"))->assertNotFound();
        $this->actingAs($this->member)->delete($this->url("/risks/{$risk->id}"))->assertNotFound();
        $this->assertModelExists($risk);
    }

    // ---- Time

    public function test_time_is_priced_at_the_rate_when_it_was_logged(): void
    {
        Budget::revise($this->project, [$this->organization->budgetCategories()->where('name', 'Labour')->value('id') => 60_000_00, $this->organization->budgetCategories()->where('name', 'Other')->value('id') => 40_000_00], 'Split');
        $task = Task::factory()->for($this->project)->create();

        $this->actingAs($this->owner)->put("/orgs/{$this->organization->id}/members/{$this->member->id}/rate", ['hourly_rate' => '300'])->assertSessionHasNoErrors();

        $this->actingAs($this->member);
        $this->post($this->url('/time'), ['spent_on' => today()->toDateString(), 'hours' => '1:30', 'task_id' => $task->id, 'note' => 'Site visit'])->assertSessionHasNoErrors();
        $this->post($this->url('/time'), ['spent_on' => today()->toDateString(), 'hours' => '2.25'])->assertSessionHasNoErrors();

        $this->actingAs($this->owner)->put("/orgs/{$this->organization->id}/members/{$this->member->id}/rate", ['hourly_rate' => '400']);
        $this->actingAs($this->member)->post($this->url('/time'), ['spent_on' => today()->toDateString(), 'hours' => '1']);

        $this->assertSame([90, 135, 60], TimeEntry::orderBy('id')->pluck('minutes')->all());
        $this->assertSame([450_00, 675_00, 400_00], TimeEntry::orderBy('id')->pluck('cost_santim')->all(), 'Earlier hours keep the earlier rate.');

        $this->get($this->url('/time'))->assertOk()
            ->assertSee('4:45')->assertSee('ETB 1,525.00')->assertSee('ETB 60,000.00')->assertSee('ETB 58,475.00');
        $this->get($this->url("/tasks/{$task->id}"))->assertOk()->assertSee('1:30 logged, costing ETB 450.00.');
        $this->get("/orgs/{$this->organization->id}/my-time")->assertOk()->assertSee('This week: 4:45');
    }

    public function test_time_input_is_checked(): void
    {
        $otherTask = Task::factory()->for(Project::factory()->for($this->organization))->create();
        $this->actingAs($this->member);

        foreach (['abc', '0', '25', '1:75', '-1'] as $bad) {
            $this->post($this->url('/time'), ['spent_on' => today()->toDateString(), 'hours' => $bad])->assertSessionHasErrors('hours');
        }
        $this->post($this->url('/time'), ['spent_on' => today()->addDays(2)->toDateString(), 'hours' => '1'])->assertSessionHasErrors('spent_on');
        $this->post($this->url('/time'), ['spent_on' => today()->toDateString(), 'hours' => '1', 'task_id' => $otherTask->id])->assertSessionHasErrors('task_id');

        $this->assertSame(0, TimeEntry::count());
    }

    public function test_people_delete_their_own_time_and_managers_anyone_s(): void
    {
        $this->actingAs($this->member)->post($this->url('/time'), ['spent_on' => today()->toDateString(), 'hours' => '1']);
        $entry = TimeEntry::sole();
        $other = $this->addMember($this->organization, User::factory()->create());

        $this->actingAs($other)->delete($this->url("/time/{$entry->id}"))->assertForbidden();
        $this->actingAs($this->viewer)->delete($this->url("/time/{$entry->id}"))->assertForbidden();
        $this->actingAs($this->owner)->delete($this->url("/time/{$entry->id}"))->assertSessionHasNoErrors();
        $this->assertModelMissing($entry);
    }

    public function test_only_managers_set_rates(): void
    {
        $this->actingAs($this->member)->put("/orgs/{$this->organization->id}/members/{$this->member->id}/rate", ['hourly_rate' => '9999'])->assertForbidden();
        $this->actingAs($this->owner)->put("/orgs/{$this->organization->id}/members/{$this->member->id}/rate", ['hourly_rate' => 'lots'])->assertSessionHasErrors('hourly_rate');

        $this->assertNull($this->organization->users()->whereKey($this->member->id)->first()->pivot->hourly_rate_santim);
    }
}
