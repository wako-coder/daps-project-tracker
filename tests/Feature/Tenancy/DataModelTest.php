<?php

namespace Tests\Feature\Tenancy;

use App\Enums\TaskStatus;
use App\Models\Label;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Support\Tenant;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Rules the data model itself guarantees, whichever screen is used. */
class DataModelTest extends TestCase
{
    use RefreshDatabase;

    public function test_projects_get_a_code_that_is_unique_within_their_organization(): void
    {
        $organization = Organization::factory()->create();
        $other = Organization::factory()->create();

        $codes = collect(['Bole Office', 'Bole Road', 'Bole Bridge'])->map(fn ($name) => Project::factory()->for($organization)->create(['name' => $name])->code);

        $this->assertSame(['BOL', 'BOL2', 'BOL3'], $codes->all());
        $this->assertSame('BOL', Project::factory()->for($other)->create(['name' => 'Bole Office'])->code);
        $this->assertSame('PRJ', Project::factory()->for($organization)->create(['name' => '2027 ፕሮጀክት'])->code);
        $this->assertSame('ABC', Project::factory()->for($organization)->create(['name' => 'Whatever', 'code' => 'abc'])->code);
    }

    public function test_tasks_are_numbered_in_sequence_within_their_project(): void
    {
        $project = Project::factory()->create(['name' => 'Bole Office']);
        $other = Project::factory()->create();

        $first = Task::factory()->for($project)->create();
        Task::factory()->for($other)->create();
        $second = Task::factory()->for($project)->create();
        $first->delete();
        $third = Task::factory()->for($project)->create();

        $this->assertSame([1, 2, 3], [$first->number, $second->number, $third->number], 'A deleted task\'s number is never reused.');
        $this->assertSame('BOL-3', $third->reference());
        $this->assertSame(1, $other->tasks()->sole()->number);
    }

    public function test_the_completion_time_follows_the_status(): void
    {
        $task = Task::factory()->create();
        $this->assertNull($task->completed_at);

        $task->update(['status' => TaskStatus::Done]);
        $this->assertNotNull($task->fresh()->completed_at);

        $task->update(['status' => TaskStatus::InProgress]);
        $this->assertNull($task->fresh()->completed_at);
    }

    public function test_a_task_is_overdue_only_while_it_is_open_and_past_its_due_date(): void
    {
        $this->assertTrue(Task::factory()->create(['due_date' => today()->subDay()])->isOverdue());
        $this->assertFalse(Task::factory()->create(['due_date' => today()])->isOverdue());
        $this->assertFalse(Task::factory()->create(['due_date' => today()->subDay(), 'status' => TaskStatus::Done])->isOverdue());
        $this->assertFalse(Task::factory()->create()->isOverdue());
    }

    public function test_subtasks_go_one_level_deep_only(): void
    {
        $project = Project::factory()->create();
        $parent = Task::factory()->for($project)->create();
        $child = Task::factory()->for($project)->create(['parent_id' => $parent->id]);

        $this->assertTrue($parent->subtasks->contains($child));

        $this->expectException(\LogicException::class);
        Task::factory()->for($project)->create(['parent_id' => $child->id]);
    }

    public function test_labels_attach_to_tasks_inside_their_organization_only(): void
    {
        $organization = Organization::factory()->create();
        $task = Task::factory()->for(Project::factory()->for($organization))->create();
        $label = Label::factory()->for($organization)->create(['name' => 'urgent']);
        $foreign = Label::factory()->create();

        $task->labels()->attach($label);
        $this->assertSame(['urgent'], $task->labels()->pluck('name')->all());
        $this->assertSame($organization->id, DB::table('label_task')->value('organization_id'));

        // Labels can be loaded for many tasks at once, and used to filter.
        $this->assertSame(['urgent'], Task::with('labels')->find($task->id)->labels->pluck('name')->all());
        $this->assertSame(1, Task::whereHas('labels', fn ($q) => $q->where('name', 'urgent'))->count());
        $task->labels()->sync([]);
        $this->assertSame(0, DB::table('label_task')->count());
        $task->labels()->sync([$label->id]);

        // The database refuses a pivot row that claims another organization.
        Tenant::set($organization);
        try {
            DB::transaction(fn () => DB::table('label_task')->insert(['label_id' => $foreign->id, 'task_id' => $task->id, 'organization_id' => $foreign->organization_id]));
            $this->fail('A label from another organization was attached.');
        } catch (QueryException $exception) {
            $this->assertSame('42501', $exception->getCode());
        }
    }

    public function test_tasks_can_be_found_by_words_in_their_title_or_description(): void
    {
        $project = Project::factory()->create();
        Task::factory()->for($project)->create(['title' => 'Electrical rewiring', 'description' => 'Replace the old copper cables']);
        Task::factory()->for($project)->create(['title' => 'Interior painting']);

        $find = fn (string $words) => Task::whereRaw("search @@ plainto_tsquery('simple', ?)", [$words])->pluck('title')->all();

        $this->assertSame(['Electrical rewiring'], $find('rewiring'));
        $this->assertSame(['Electrical rewiring'], $find('copper cables'));
        $this->assertSame([], $find('plumbing'));
    }
}
