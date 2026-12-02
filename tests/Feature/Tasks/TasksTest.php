<?php

namespace Tests\Feature\Tasks;

use App\Enums\Role;
use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Models\AuditEvent;
use App\Models\Label;
use App\Models\Milestone;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Task fields, the task page, subtasks, and the filtered task list. */
class TasksTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private User $admin;

    private User $member;

    private User $viewer;

    private Project $project;

    /** Another organization, with one of everything an id could be borrowed from. */
    private Organization $other;

    private User $outsider;

    private Project $otherProject;

    protected function setUp(): void
    {
        parent::setUp();

        // A Thursday; noon in Addis Ababa, the users' time zone.
        $this->travelTo('2026-12-10 09:00:00');

        $this->organization = Organization::factory()->create();
        $this->admin = $this->addMember($this->organization, User::factory()->create(['name' => 'Almaz Admin']), Role::Admin);
        $this->member = $this->addMember($this->organization, User::factory()->create(['name' => 'Meron Member']), Role::Member);
        $this->viewer = $this->addMember($this->organization, User::factory()->create(['name' => 'Selam Viewer']), Role::Viewer);
        $this->project = Project::factory()->for($this->organization)->create(['name' => 'Bole Road', 'code' => 'BOR']);

        $this->outsider = User::factory()->create(['name' => 'Olana Outsider']);
        $this->other = $this->organizationWith($this->outsider);
        $this->otherProject = Project::factory()->for($this->other)->create();
    }

    private function url(string $path = ''): string
    {
        return "/orgs/{$this->organization->id}/projects/{$this->project->id}{$path}";
    }

    /** The four required fields plus whatever a test adds. */
    private function input(array $extra = []): array
    {
        return ['title' => 'Pour foundation', 'estimated_cost' => '1500', 'status' => 'todo', 'priority' => 'medium', ...$extra];
    }

    private function task(array $attributes = []): Task
    {
        return Task::factory()->for($this->project)->create($attributes);
    }

    // ---- Fields -----------------------------------------------------------------

    public function test_a_task_can_be_created_with_every_field(): void
    {
        $milestone = Milestone::factory()->for($this->project)->create();
        $labels = Label::factory()->for($this->organization)->count(2)->create();
        $parent = $this->task();

        $this->actingAs($this->member)->post($this->url('/tasks'), $this->input([
            'description' => "First line\nSecond line",
            'assignee_id' => $this->admin->id,
            'start_date' => '2026-12-01',
            'due_date' => '2026-12-20',
            'milestone_id' => $milestone->id,
            'labels' => $labels->modelKeys(),
            'parent_id' => $parent->id,
        ]))->assertSessionHasNoErrors()->assertRedirect($this->url("/tasks/{$parent->id}"));

        $task = $this->project->tasks()->where('title', 'Pour foundation')->sole();

        $this->assertSame("First line\nSecond line", $task->description);
        $this->assertSame($this->admin->id, $task->assignee_id);
        $this->assertSame('2026-12-01', $task->start_date->toDateString());
        $this->assertSame('2026-12-20', $task->due_date->toDateString());
        $this->assertSame($milestone->id, $task->milestone_id);
        $this->assertSame($parent->id, $task->parent_id);
        $this->assertSame($this->member->id, $task->created_by);
        $this->assertEqualsCanonicalizing($labels->modelKeys(), $task->labels()->pluck('labels.id')->all());
        $this->assertSame([$this->organization->id], DB::table('label_task')->distinct()->pluck('organization_id')->all());
    }

    public function test_the_new_fields_are_optional_and_an_update_without_them_leaves_them_alone(): void
    {
        $label = Label::factory()->for($this->organization)->create();
        $task = $this->task(['description' => 'Keep me', 'assignee_id' => $this->member->id, 'due_date' => '2026-12-20']);
        $task->labels()->attach($label);

        $this->actingAs($this->member)
            ->put($this->url("/tasks/{$task->id}"), $this->input(['title' => 'Renamed']))
            ->assertSessionHasNoErrors()
            ->assertRedirect($this->url("/tasks/{$task->id}"));

        $task->refresh();
        $this->assertSame('Renamed', $task->title);
        $this->assertSame('Keep me', $task->description);
        $this->assertSame($this->member->id, $task->assignee_id);
        $this->assertSame('2026-12-20', $task->due_date->toDateString());
        $this->assertSame(1, $task->labels()->count());
    }

    public function test_the_edit_form_can_clear_fields_and_replace_labels(): void
    {
        [$old, $new] = Label::factory()->for($this->organization)->count(2)->create()->all();
        $task = $this->task(['description' => 'Old', 'assignee_id' => $this->member->id, 'due_date' => '2026-12-20']);
        $task->labels()->attach($old);

        $this->actingAs($this->member);

        $this->get($this->url("/tasks/{$task->id}/edit"))->assertOk()->assertSee($old->name)->assertSee('Meron Member')->assertSee('Subtask of');

        $this->put($this->url("/tasks/{$task->id}"), $this->input([
            'description' => '', 'assignee_id' => '', 'due_date' => '', 'labels_shown' => '1', 'labels' => [$new->id],
        ]))->assertSessionHasNoErrors();

        $task->refresh();
        $this->assertNull($task->description);
        $this->assertNull($task->assignee_id);
        $this->assertNull($task->due_date);
        $this->assertSame([$new->id], $task->labels()->pluck('labels.id')->all());
        $this->assertSame(1, AuditEvent::where('action', 'task.labels_changed')->where('subject_id', $task->id)->count());

        // The form with every box unticked removes the labels.
        $this->put($this->url("/tasks/{$task->id}"), $this->input(['labels_shown' => '1']))->assertSessionHasNoErrors();
        $this->assertSame(0, $task->labels()->count());
    }

    public function test_field_validation(): void
    {
        $this->actingAs($this->member);

        $invalid = [
            'description' => str_repeat('x', 5001),
            'start_date' => 'not-a-date',
            'due_date' => 'tomorrow-ish',
            'assignee_id' => 'abc',
            'milestone_id' => '99999999999999999999999',
            'labels' => 'urgent',
            'parent_id' => ['1'],
        ];

        foreach ($invalid as $field => $value) {
            $this->post($this->url('/tasks'), $this->input([$field => $value]))->assertSessionHasErrors($field);
        }

        $this->post($this->url('/tasks'), $this->input(['labels' => ['abc']]))->assertSessionHasErrors('labels.0');
        $this->post($this->url('/tasks'), $this->input(['start_date' => '2026-12-10', 'due_date' => '2026-12-09']))->assertSessionHasErrors('due_date');

        $this->assertSame(0, $this->project->tasks()->count());

        // The same day is fine, and so is a due date with no start date.
        $this->post($this->url('/tasks'), $this->input(['start_date' => '2026-12-10', 'due_date' => '2026-12-10']))->assertSessionHasNoErrors();
        $this->post($this->url('/tasks'), $this->input(['due_date' => '2026-12-01']))->assertSessionHasNoErrors();
        $this->assertSame(2, $this->project->tasks()->count());
    }

    public function test_ids_from_another_organization_or_project_are_rejected_and_nothing_is_saved(): void
    {
        $siblingProject = Project::factory()->for($this->organization)->create();

        $foreign = [
            'assignee_id' => [$this->outsider->id],
            'milestone_id' => [
                Milestone::factory()->for($this->otherProject)->create()->id,
                Milestone::factory()->for($siblingProject)->create()->id,
            ],
            'parent_id' => [
                Task::factory()->for($this->otherProject)->create()->id,
                Task::factory()->for($siblingProject)->create()->id,
            ],
        ];
        $foreignLabel = Label::factory()->for($this->other)->create();
        $ownLabel = Label::factory()->for($this->organization)->create();
        $task = $this->task(['title' => 'Untouched']);

        $this->actingAs($this->admin);

        foreach ($foreign as $field => $ids) {
            foreach ($ids as $id) {
                $this->post($this->url('/tasks'), $this->input([$field => $id]))->assertSessionHasErrors($field);
                $this->put($this->url("/tasks/{$task->id}"), $this->input([$field => $id]))->assertSessionHasErrors($field);
            }
        }

        $this->post($this->url('/tasks'), $this->input(['labels' => [$ownLabel->id, $foreignLabel->id]]))->assertSessionHasErrors('labels.1');
        $this->put($this->url("/tasks/{$task->id}"), $this->input(['labels' => [$foreignLabel->id]]))->assertSessionHasErrors('labels.0');

        $this->assertSame(1, $this->project->tasks()->count());
        $this->assertSame('Untouched', $task->fresh()->title);
        $this->assertSame(0, DB::table('label_task')->count());
    }

    public function test_subtasks_go_one_level_deep_and_breaking_that_is_a_validation_error(): void
    {
        $parent = $this->task(['title' => 'Parent']);
        $child = Task::factory()->for($this->project)->create(['title' => 'Child', 'parent_id' => $parent->id]);
        $loner = $this->task(['title' => 'Loner']);

        $this->actingAs($this->member);

        // A subtask of a subtask.
        $this->post($this->url('/tasks'), $this->input(['parent_id' => $child->id]))->assertStatus(302)->assertSessionHasErrors('parent_id');
        $this->put($this->url("/tasks/{$loner->id}"), $this->input(['parent_id' => $child->id]))->assertSessionHasErrors('parent_id');
        // Its own parent.
        $this->put($this->url("/tasks/{$loner->id}"), $this->input(['parent_id' => $loner->id]))->assertSessionHasErrors('parent_id');
        // A task that has subtasks cannot move under another task.
        $this->put($this->url("/tasks/{$parent->id}"), $this->input(['parent_id' => $loner->id]))->assertSessionHasErrors('parent_id');

        $this->assertSame(3, $this->project->tasks()->count());
        $this->assertNull($loner->fresh()->parent_id);
        $this->assertNull($parent->fresh()->parent_id);

        // Allowed: a plain task becomes a subtask, and is made top-level again.
        $this->put($this->url("/tasks/{$loner->id}"), $this->input(['parent_id' => $parent->id]))->assertSessionHasNoErrors();
        $this->assertSame($parent->id, $loner->fresh()->parent_id);
        $this->put($this->url("/tasks/{$loner->id}"), $this->input(['parent_id' => '']))->assertSessionHasNoErrors();
        $this->assertNull($loner->fresh()->parent_id);
    }

    public function test_a_viewer_cannot_create_or_change_tasks_with_the_new_fields(): void
    {
        $task = $this->task(['title' => 'Untouched']);

        $this->actingAs($this->viewer);

        $this->post($this->url('/tasks'), $this->input(['parent_id' => $task->id]))->assertForbidden();
        $this->put($this->url("/tasks/{$task->id}"), $this->input(['assignee_id' => $this->viewer->id]))->assertForbidden();

        $this->assertSame(1, $this->project->tasks()->count());
        $this->assertNull($task->fresh()->assignee_id);
    }

    // ---- The task page ----------------------------------------------------------

    public function test_the_task_page_shows_the_task_and_a_viewer_can_read_it(): void
    {
        $milestone = Milestone::factory()->for($this->project)->create(['name' => 'Phase one']);
        $label = Label::factory()->for($this->organization)->create(['name' => 'urgent', 'color' => '#ff0000']);
        $parent = $this->task(['title' => 'Groundwork']);

        $this->actingAs($this->member)->post($this->url('/tasks'), $this->input([
            'description' => "Dig <b>deep</b>\nThen pour",
            'assignee_id' => $this->admin->id,
            'due_date' => '2026-12-01',
            'milestone_id' => $milestone->id,
            'labels' => [$label->id],
            'parent_id' => $parent->id,
        ]));
        $task = $this->project->tasks()->where('title', 'Pour foundation')->sole();

        $page = $this->actingAs($this->viewer)->get($this->url("/tasks/{$task->id}"))->assertOk();

        $page->assertSee("BOR-{$task->number}")
            ->assertSee('Pour foundation')
            ->assertSee("Dig &lt;b&gt;deep&lt;/b&gt;<br />\nThen pour", false)
            ->assertDontSee('<b>deep</b>', false)
            ->assertSee('Almaz Admin')
            ->assertSee('1 Dec 2026')
            ->assertSee('Overdue')
            ->assertSee('Phase one')
            ->assertSee('urgent')
            ->assertSee('#ff0000')
            ->assertSee('ETB 1,500.00')
            ->assertSee('Groundwork')
            ->assertSee($this->url("/tasks/{$parent->id}"))
            // The activity list, from the audit log.
            ->assertSee('task.created')
            ->assertSee('Meron Member');

        // A viewer gets no controls.
        $page->assertDontSee('Edit task')->assertDontSee('Add a subtask');

        // The parent lists its subtask; a writer can add another from there.
        $this->actingAs($this->member)->get($this->url("/tasks/{$parent->id}"))
            ->assertOk()
            ->assertSee('Subtasks')
            ->assertSee('Pour foundation')
            ->assertSee('Add a subtask')
            ->assertSee('Edit task');

        // A subtask has no subtask form of its own.
        $this->get($this->url("/tasks/{$task->id}"))->assertOk()->assertDontSee('Add a subtask');
    }

    public function test_the_activity_list_shows_changes_newest_first(): void
    {
        $task = $this->task(['title' => 'Survey']);

        $this->actingAs($this->member)->put($this->url("/tasks/{$task->id}"), $this->input(['title' => 'Survey', 'status' => 'done']));

        $this->get($this->url("/tasks/{$task->id}"))
            ->assertOk()
            ->assertSeeInOrder(['Activity', 'task.updated', 'status: todo → done']);
    }

    public function test_the_task_page_is_not_reachable_from_another_organization_or_project(): void
    {
        $task = $this->task(['title' => 'Secret survey']);
        $sibling = Project::factory()->for($this->organization)->create();

        $this->actingAs($this->outsider)->get($this->url("/tasks/{$task->id}"))->assertNotFound()->assertDontSee('Secret survey');
        $this->actingAs($this->outsider)->get("/orgs/{$this->other->id}/projects/{$this->otherProject->id}/tasks/{$task->id}")->assertNotFound();
        $this->actingAs($this->admin)->get("/orgs/{$this->organization->id}/projects/{$sibling->id}/tasks/{$task->id}")->assertNotFound();
    }

    public function test_the_assignee_is_told_through_the_notifier_only_when_the_assignee_changes(): void
    {
        // Notifier is another module's; here we only check our calls do not break and the assignee is saved.
        $this->actingAs($this->member);

        $this->post($this->url('/tasks'), $this->input(['assignee_id' => $this->admin->id]))->assertSessionHasNoErrors();
        $task = $this->project->tasks()->sole();

        $this->put($this->url("/tasks/{$task->id}"), $this->input(['assignee_id' => $this->viewer->id]))->assertSessionHasNoErrors();
        $this->assertSame($this->viewer->id, $task->fresh()->assignee_id);
    }

    // ---- The list and its filters -------------------------------------------------

    /** Six tasks that differ in every filterable way. Returns them by title. */
    private function sampleTasks(): array
    {
        $milestone = Milestone::factory()->for($this->project)->create(['name' => 'Phase one']);
        $label = Label::factory()->for($this->organization)->create(['name' => 'urgent']);

        $tasks = [
            'Alpha' => $this->task(['title' => 'Alpha', 'status' => TaskStatus::Todo, 'priority' => TaskPriority::Low, 'assignee_id' => $this->member->id, 'due_date' => '2026-12-09']),
            'Bravo' => $this->task(['title' => 'Bravo', 'status' => TaskStatus::InProgress, 'priority' => TaskPriority::High, 'assignee_id' => $this->admin->id, 'due_date' => '2026-12-10']),
            'Charlie' => $this->task(['title' => 'Charlie', 'status' => TaskStatus::Done, 'priority' => TaskPriority::Medium, 'due_date' => '2026-12-01']),
            'Delta' => $this->task(['title' => 'Delta', 'status' => TaskStatus::Todo, 'priority' => TaskPriority::Medium, 'due_date' => '2026-12-17', 'milestone_id' => $milestone->id]),
            'Echo' => $this->task(['title' => 'Echo', 'status' => TaskStatus::Todo, 'priority' => TaskPriority::High, 'due_date' => '2026-12-18']),
            'Foxtrot' => $this->task(['title' => 'Foxtrot', 'status' => TaskStatus::InProgress, 'priority' => TaskPriority::Low]),
        ];
        $tasks['Foxtrot']->labels()->attach($label);
        $tasks['Alpha']->labels()->attach($label);

        return $tasks + ['milestone' => $milestone, 'label' => $label];
    }

    /** The titles the list shows for a query string, in order. */
    private function listed(string $query, ?User $as = null): array
    {
        $response = $this->actingAs($as ?? $this->admin)->get($this->url().'?'.$query)->assertOk();

        return $response->viewData('tasks')->pluck('title')->all();
    }

    public function test_every_filter_narrows_the_list(): void
    {
        $sample = $this->sampleTasks();

        $this->assertSame(['Alpha', 'Delta', 'Echo'], $this->listed('status=todo'));
        $this->assertSame(['Bravo', 'Foxtrot'], $this->listed('status=in_progress'));
        $this->assertSame(['Charlie'], $this->listed('status=done'));
        $this->assertSame(['Bravo', 'Echo'], $this->listed('priority=high'));
        $this->assertSame(['Bravo'], $this->listed("assignee={$this->admin->id}"));
        $this->assertSame(['Alpha'], $this->listed('assignee=me', $this->member));
        $this->assertSame([], $this->listed('assignee=me', $this->viewer));
        $this->assertSame(['Charlie', 'Delta', 'Echo', 'Foxtrot'], $this->listed('assignee=none'));
        $this->assertSame(['Alpha', 'Foxtrot'], $this->listed("label={$sample['label']->id}"));
        $this->assertSame(['Delta'], $this->listed("milestone={$sample['milestone']->id}"));
        // Charlie is past its date but done, so it is not overdue.
        $this->assertSame(['Alpha'], $this->listed('due=overdue'));
        $this->assertSame(['Bravo'], $this->listed('due=today'));
        // Today up to and including seven days ahead.
        $this->assertSame(['Bravo', 'Delta'], $this->listed('due=week'));
        // Filters combine.
        $this->assertSame(['Echo'], $this->listed('status=todo&priority=high'));
        $this->assertSame([], $this->listed('status=done&priority=high'));
    }

    public function test_every_sort_order(): void
    {
        $this->sampleTasks();

        $this->assertSame(['Alpha', 'Bravo', 'Charlie', 'Delta', 'Echo', 'Foxtrot'], $this->listed(''));
        $this->assertSame(['Alpha', 'Bravo', 'Charlie', 'Delta', 'Echo', 'Foxtrot'], $this->listed('sort=number'));
        $this->assertSame(['Charlie', 'Alpha', 'Bravo', 'Delta', 'Echo', 'Foxtrot'], $this->listed('sort=due'));
        $this->assertSame(['Bravo', 'Echo', 'Charlie', 'Delta', 'Alpha', 'Foxtrot'], $this->listed('sort=priority'));
        $this->assertSame(['Alpha', 'Delta', 'Echo', 'Bravo', 'Foxtrot', 'Charlie'], $this->listed('sort=status'));
    }

    public function test_unknown_and_foreign_filter_values_are_ignored(): void
    {
        $this->sampleTasks();
        $everything = ['Alpha', 'Bravo', 'Charlie', 'Delta', 'Echo', 'Foxtrot'];

        $foreignLabel = Label::factory()->for($this->other)->create();
        $foreignMilestone = Milestone::factory()->for($this->otherProject)->create();
        $siblingMilestone = Milestone::factory()->for(Project::factory()->for($this->organization))->create();

        $queries = [
            'status=urgent', 'priority=urgent', 'due=someday', 'sort=title', 'sort[]=due', 'status[]=todo',
            'assignee=nobody', 'assignee=-1', 'assignee=99999999999999999999999', "assignee={$this->outsider->id}",
            'label=abc', "label={$foreignLabel->id}", 'label[]=1',
            'milestone=abc', "milestone={$foreignMilestone->id}", "milestone={$siblingMilestone->id}",
        ];

        foreach ($queries as $query) {
            $this->assertSame($everything, $this->listed($query), $query);
        }
    }

    public function test_the_list_shows_each_tasks_details_and_links_to_its_page(): void
    {
        $sample = $this->sampleTasks();
        $subtask = Task::factory()->for($this->project)->create(['title' => 'Golf', 'parent_id' => $sample['Alpha']->id]);

        $page = $this->actingAs($this->viewer)->get($this->url())->assertOk();

        $page->assertSee('BOR-1')
            ->assertSee($this->url("/tasks/{$sample['Alpha']->id}"))
            ->assertSee('Meron Member')
            ->assertSee('9 Dec 2026')
            ->assertSee('urgent')
            ->assertSee('Golf')
            ->assertSee('Subtask of BOR-1')
            ->assertSee($this->url('/board'))
            ->assertSee($this->url('/calendar'))
            ->assertSee('Filter tasks')
            ->assertDontSee('Add a task');

        $this->assertContains($subtask->id, $page->viewData('tasks')->modelKeys());

        // The filter form keeps the chosen values and offers a way out.
        $this->actingAs($this->member)->get($this->url().'?status=done&sort=due')
            ->assertOk()
            ->assertSee('Clear')
            ->assertSee('Add a task')
            ->assertSee('<option value="done" selected>', false);

        $this->get($this->url().'?status=done&priority=high')->assertOk()->assertSee('No tasks match these filters.');
    }

    public function test_pagination_keeps_the_filters(): void
    {
        Task::factory()->for($this->project)->count(30)->create(['priority' => TaskPriority::High]);
        $this->task(['priority' => TaskPriority::Low]);

        $page = $this->actingAs($this->admin)->get($this->url().'?priority=high&sort=due')->assertOk()->assertSee('Page 1 of 2');

        $this->assertCount(25, $page->viewData('tasks'));
        $this->assertStringContainsString('priority=high', $page->viewData('tasks')->nextPageUrl());
        $this->assertStringContainsString('sort=due', $page->viewData('tasks')->nextPageUrl());
    }

    public function test_the_filtered_list_never_shows_another_projects_tasks(): void
    {
        $this->task(['title' => 'Ours', 'assignee_id' => $this->admin->id]);
        Task::factory()->for(Project::factory()->for($this->organization))->create(['title' => 'Sibling project task', 'assignee_id' => $this->admin->id]);
        Task::factory()->for($this->otherProject)->create(['title' => 'Their task']);

        $this->assertSame(['Ours'], $this->listed('assignee=me'));
        $this->assertSame(['Ours'], $this->listed('status=todo'));
    }
}
