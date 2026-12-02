<?php

namespace Tests\Feature\Tasks;

use App\Models\CustomField;
use App\Models\CustomFieldValue;
use App\Models\Label;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Models\TaskRecurrence;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Tasks that repeat: a copy is made a week before each due date. */
class RecurringTasksTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private User $member;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2027-01-04 09:00:00'); // a Monday
        // These tests travel months ahead; the plan runs past them.
        $this->organization = $this->onPlan(Organization::factory()->create(['timezone' => 'Africa/Addis_Ababa']), 'team', now()->addYears(5));
        $this->member = $this->addMember($this->organization, User::factory()->create(['timezone' => 'Africa/Addis_Ababa']));
        $this->project = Project::factory()->for($this->organization)->create();
    }

    private function repeat(Task $task, array $input): TestResponse
    {
        return $this->actingAs($this->member)->put("/orgs/{$this->organization->id}/projects/{$this->project->id}/tasks/{$task->id}/repeat", $input);
    }

    public function test_a_weekly_task_is_copied_a_week_ahead_with_its_labels_and_fields_and_never_twice(): void
    {
        $label = Label::factory()->for($this->organization)->create(['name' => 'Safety']);
        $field = CustomField::forceCreate(['organization_id' => $this->organization->id, 'project_id' => $this->project->id, 'name' => 'Floor', 'type' => 'text']);
        $task = Task::factory()->for($this->project)->create([
            'title' => 'Weekly safety inspection', 'assignee_id' => $this->member->id, 'priority' => 'high',
            'start_date' => '2027-01-03', 'due_date' => '2027-01-04', 'status' => 'done',
        ]);
        $task->labels()->attach($label->id);
        CustomFieldValue::create(['task_id' => $task->id, 'custom_field_id' => $field->id, 'value' => 'G+1']);

        $this->repeat($task, ['frequency' => 'weekly', 'interval' => 1])->assertSessionHasNoErrors();

        // Due 11 Jan is within a week of 4 Jan, so it is made at once; 18 Jan is not yet.
        $copies = Task::where('recurrence_id', '!=', null)->orderBy('due_date')->get();
        $this->assertSame(['2027-01-11'], $copies->map(fn ($t) => $t->due_date->toDateString())->all());
        $copy = $copies->first();
        $this->assertSame(['Weekly safety inspection', 'todo', 'high', $this->member->id, '2027-01-10'], [$copy->title, $copy->status->value, $copy->priority->value, $copy->assignee_id, $copy->start_date->toDateString()]);
        $this->assertSame(['Safety'], $copy->labels()->pluck('name')->all());
        $this->assertSame('G+1', CustomFieldValue::where('task_id', $copy->id)->value('value'));

        $this->get("/orgs/{$this->organization->id}/projects/{$this->project->id}/tasks/{$task->id}")->assertSee('Every week')->assertSee('18 Jan 2027');

        Artisan::call('tasks:recur');
        Artisan::call('tasks:recur');
        $this->assertSame(1, Task::whereNotNull('recurrence_id')->count(), 'running again makes no doubles');

        $this->travelTo('2027-01-13 09:00:00');
        Artisan::call('tasks:recur');
        $this->assertSame(['2027-01-11', '2027-01-18'], Task::whereNotNull('recurrence_id')->orderBy('due_date')->pluck('due_date')->map->toDateString()->all());
    }

    public function test_a_monthly_repeat_on_the_31st_uses_the_last_day_of_shorter_months_and_stops_at_its_end(): void
    {
        $task = Task::factory()->for($this->project)->create(['due_date' => '2027-01-31']);
        $this->repeat($task, ['frequency' => 'monthly', 'interval' => 1, 'ends_on' => '2027-04-15'])->assertSessionHasNoErrors();

        foreach (['2027-02-25', '2027-03-25', '2027-04-25', '2027-05-25'] as $day) {
            $this->travelTo($day.' 09:00:00');
            Artisan::call('tasks:recur');
        }

        $this->assertSame(['2027-02-28', '2027-03-31'], Task::whereNotNull('recurrence_id')->orderBy('due_date')->pluck('due_date')->map->toDateString()->all());
        $this->assertFalse(TaskRecurrence::first()->active);
    }

    public function test_stopping_keeps_the_copies_and_the_rules_are_checked(): void
    {
        $undated = Task::factory()->for($this->project)->create(['due_date' => null]);
        $this->repeat($undated, ['frequency' => 'weekly', 'interval' => 1])->assertSessionHasErrors('frequency');
        $this->assertSame(0, TaskRecurrence::count());

        $task = Task::factory()->for($this->project)->create(['due_date' => '2027-01-04']);
        $this->repeat($task, ['frequency' => 'hourly', 'interval' => 1])->assertSessionHasErrors('frequency');
        $this->repeat($task, ['frequency' => 'daily', 'interval' => 13])->assertSessionHasErrors('interval');
        $this->repeat($task, ['frequency' => 'daily', 'interval' => 2])->assertSessionHasNoErrors();
        $this->assertSame(3, Task::whereNotNull('recurrence_id')->count(), '6, 8 and 10 Jan');

        $copy = Task::whereNotNull('recurrence_id')->first();
        $this->repeat($copy, ['frequency' => 'daily', 'interval' => 1])->assertSessionHasErrors('frequency');

        $this->actingAs($this->member)->delete("/orgs/{$this->organization->id}/projects/{$this->project->id}/tasks/{$task->id}/repeat")->assertRedirect();
        $this->assertSame(0, TaskRecurrence::count());
        $this->assertSame(5, Task::count());
    }
}
