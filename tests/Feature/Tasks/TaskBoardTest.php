<?php

namespace Tests\Feature\Tasks;

use App\Enums\Role;
use App\Enums\TaskStatus;
use App\Livewire\TaskBoard;
use App\Models\AuditEvent;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class TaskBoardTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private User $member;

    private User $viewer;

    private Project $project;

    private Organization $other;

    private User $outsider;

    private Project $otherProject;

    /** @var array<string, Task> by title */
    private array $tasks;

    protected function setUp(): void
    {
        parent::setUp();

        $this->organization = Organization::factory()->create();
        $this->member = $this->addMember($this->organization, User::factory()->create(['name' => 'Meron Member']), Role::Member);
        $this->viewer = $this->addMember($this->organization, User::factory()->create(), Role::Viewer);
        $this->project = Project::factory()->for($this->organization)->create(['code' => 'BOR']);

        $this->outsider = User::factory()->create();
        $this->other = $this->organizationWith($this->outsider);
        $this->otherProject = Project::factory()->for($this->other)->create();

        // To do: Alpha, Bravo, Charlie. In progress: Delta. Done: nothing.
        foreach (['Alpha' => 'todo', 'Bravo' => 'todo', 'Charlie' => 'todo', 'Delta' => 'in_progress'] as $title => $status) {
            $this->tasks[$title] = Task::factory()->for($this->project)->create(['title' => $title, 'status' => $status]);
        }
    }

    /**
     * The component as Livewire's own endpoint sees it: /livewire/update has no
     * {organization}, so no tenant is set when the component starts working.
     */
    private function board(User $user, ?int $organizationId = null, ?int $projectId = null): Testable
    {
        Tenant::clear();

        try {
            return Livewire::actingAs($user)->test(TaskBoard::class, [
                'organizationId' => $organizationId ?? $this->organization->id,
                'projectId' => $projectId ?? $this->project->id,
            ]);
        } finally {
            Tenant::enableBypass();
        }
    }

    private function move(Testable $board, Task $task, string $status, int $position): Testable
    {
        Tenant::clear();

        try {
            return $board->call('move', $task->id, $status, $position);
        } finally {
            Tenant::enableBypass();
        }
    }

    /** Titles per column, in board order, straight from the database. */
    private function columns(): array
    {
        return collect(TaskStatus::cases())->mapWithKeys(fn (TaskStatus $status) => [
            $status->value => $this->project->tasks()->where('status', $status)->orderBy('position')->pluck('title')->all(),
        ])->all();
    }

    public function test_the_board_page_shows_three_columns_with_cards_in_order(): void
    {
        $this->tasks['Alpha']->update(['position' => 9, 'assignee_id' => $this->member->id, 'due_date' => '2026-03-04', 'estimated_cost_santim' => 1_234_00]);

        $this->actingAs($this->viewer)
            ->get("/orgs/{$this->organization->id}/projects/{$this->project->id}/board")
            ->assertOk()
            ->assertSeeLivewire(TaskBoard::class)
            ->assertSeeInOrder(['To do', 'Bravo', 'Charlie', 'Alpha', 'In progress', 'Delta', 'Done', 'No tasks here.'])
            ->assertSee('BOR-1')
            ->assertSee('Meron Member')
            ->assertSee('4 Mar 2026')
            ->assertSee('ETB 1,234.00')
            ->assertSee("/projects/{$this->project->id}/tasks/{$this->tasks['Alpha']->id}");
    }

    public function test_a_writer_gets_move_controls_and_a_viewer_does_not(): void
    {
        $this->board($this->member)->assertOk()->assertSee('Move to')->assertSeeHtml('x-data="taskBoard"');
        $this->board($this->viewer)->assertOk()->assertSee('Alpha')->assertDontSee('Move to')->assertDontSeeHtml('x-data="taskBoard"');
    }

    public function test_moving_within_a_column_reorders_it(): void
    {
        $board = $this->board($this->member);

        $this->move($board, $this->tasks['Charlie'], 'todo', 0)->assertOk()->assertSeeInOrder(['Charlie', 'Alpha', 'Bravo', 'Delta']);

        $this->assertSame(['todo' => ['Charlie', 'Alpha', 'Bravo'], 'in_progress' => ['Delta'], 'done' => []], $this->columns());
        $this->assertSame([1, 2, 3], $this->project->tasks()->where('status', 'todo')->orderBy('position')->pluck('position')->all());

        $this->move($board, $this->tasks['Charlie'], 'todo', 1);
        $this->assertSame(['Alpha', 'Charlie', 'Bravo'], $this->columns()['todo']);

        // Reordering is not a change worth an audit entry.
        $this->assertSame(0, AuditEvent::where('action', 'task.updated')->count());
    }

    public function test_moving_across_columns_changes_the_status_and_renumbers_both_columns(): void
    {
        $board = $this->board($this->member);

        $this->move($board, $this->tasks['Alpha'], 'in_progress', 1)->assertOk();

        $this->assertSame(['todo' => ['Bravo', 'Charlie'], 'in_progress' => ['Delta', 'Alpha'], 'done' => []], $this->columns());
        $this->assertSame([1, 2], $this->project->tasks()->where('status', 'todo')->orderBy('position')->pluck('position')->all());
        $this->assertSame([1, 2], $this->project->tasks()->where('status', 'in_progress')->orderBy('position')->pluck('position')->all());

        // "Move to" on a card sends a position past the end: the card goes last.
        $this->move($board, $this->tasks['Bravo'], 'done', 100000);
        $this->move($board, $this->tasks['Delta'], 'done', 100000);

        $this->assertSame(['todo' => ['Charlie'], 'in_progress' => ['Alpha'], 'done' => ['Bravo', 'Delta']], $this->columns());
        $this->assertNotNull($this->tasks['Bravo']->fresh()->completed_at);

        // The status change is in the audit log, with who did it.
        $event = AuditEvent::where('action', 'task.updated')->where('subject_id', $this->tasks['Bravo']->id)->sole();
        $this->assertSame(['todo', 'done'], $event->changes['status']);
        $this->assertSame($this->member->id, $event->actor_id);

        // Back out of Done clears the completion time.
        $this->move($board, $this->tasks['Bravo'], 'todo', 0);
        $this->assertNull($this->tasks['Bravo']->fresh()->completed_at);
        $this->assertSame(['Bravo', 'Charlie'], $this->columns()['todo']);
    }

    public function test_an_unknown_status_is_refused(): void
    {
        $this->move($this->board($this->member), $this->tasks['Alpha'], 'archived', 0)->assertStatus(422);

        $this->assertSame(TaskStatus::Todo, $this->tasks['Alpha']->fresh()->status);
    }

    public function test_a_viewer_cannot_move_a_card_by_calling_the_action_directly(): void
    {
        $before = $this->columns();

        $this->move($this->board($this->viewer), $this->tasks['Alpha'], 'done', 0)->assertForbidden();

        $this->assertSame($before, $this->columns());
    }

    public function test_a_member_removed_after_loading_the_board_can_no_longer_move_cards(): void
    {
        $board = $this->board($this->member);

        $this->organization->users()->detach($this->member);

        $this->move($board, $this->tasks['Alpha'], 'done', 0)->assertNotFound();
        $this->assertSame(TaskStatus::Todo, $this->tasks['Alpha']->fresh()->status);
    }

    public function test_an_outsider_cannot_load_the_board(): void
    {
        $this->actingAs($this->outsider)
            ->get("/orgs/{$this->organization->id}/projects/{$this->project->id}/board")
            ->assertNotFound();

        // Nor by mounting the component with our ids.
        $this->board($this->outsider)->assertNotFound()->assertDontSee('Alpha');
    }

    public function test_a_project_id_from_another_organization_shows_nothing(): void
    {
        $theirs = Task::factory()->for($this->otherProject)->create(['title' => 'Their secret task']);

        // Our member, our organization, their project.
        $this->board($this->member, projectId: $this->otherProject->id)->assertNotFound()->assertDontSee('Their secret task');

        // The outsider's own organization with our project.
        $this->board($this->outsider, $this->other->id, $this->project->id)->assertNotFound()->assertDontSee('Alpha');

        // Our member claiming their organization.
        $this->board($this->member, $this->other->id, $this->otherProject->id)->assertNotFound();

        $this->assertSame(TaskStatus::Todo, $theirs->fresh()->status);
    }

    public function test_a_task_of_another_project_cannot_be_moved_through_this_board(): void
    {
        $sibling = Task::factory()->for(Project::factory()->for($this->organization))->create();
        $theirs = Task::factory()->for($this->otherProject)->create();

        // A fresh board each time: a refused request leaves the test component without state.
        $this->move($this->board($this->member), $sibling, 'done', 0)->assertNotFound();
        $this->move($this->board($this->member), $theirs, 'done', 0)->assertNotFound();

        $this->assertSame(TaskStatus::Todo, $sibling->fresh()->status);
        $this->assertSame(TaskStatus::Todo, $theirs->fresh()->status);

        // The outsider, on a board of their own, aiming at our task.
        $this->move($this->board($this->outsider, $this->other->id, $this->otherProject->id), $this->tasks['Alpha'], 'done', 0)->assertNotFound();
        $this->assertSame(TaskStatus::Todo, $this->tasks['Alpha']->fresh()->status);
    }

    public function test_the_browser_cannot_change_the_boards_project_or_organization(): void
    {
        $board = $this->board($this->member);

        foreach (['projectId' => $this->otherProject->id, 'organizationId' => $this->other->id] as $property => $value) {
            try {
                $board->set($property, $value);
                $this->fail("{$property} was changed from the browser.");
            } catch (CannotUpdateLockedPropertyException) {
                $this->assertTrue(true);
            }
        }
    }
}
