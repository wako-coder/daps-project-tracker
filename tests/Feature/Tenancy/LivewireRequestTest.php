<?php

namespace Tests\Feature\Tenancy;

use App\Enums\Role;
use App\Enums\TaskStatus;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Livewire components through the real request path: load the page, then post
 * the update to /livewire/update as the browser does. (Livewire::test() calls
 * the component directly and skips the middleware that matters here.)
 */
class LivewireRequestTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private Project $project;

    private Task $task;

    private User $member;

    protected function setUp(): void
    {
        parent::setUp();

        $this->organization = Organization::factory()->create();
        $this->member = $this->addMember($this->organization, User::factory()->create());
        $this->project = Project::factory()->for($this->organization)->create();
        $this->task = Task::factory()->for($this->project)->create();
    }

    /** The snapshot of the first component named $name on the page at $url. */
    private function snapshot(string $url, string $name): string
    {
        $html = $this->get($url)->assertOk()->getContent();

        preg_match_all('/wire:snapshot="([^"]+)"/', $html, $matches);

        foreach ($matches[1] as $encoded) {
            $snapshot = html_entity_decode($encoded, ENT_QUOTES);

            if (json_decode($snapshot, true)['memo']['name'] === $name) {
                return $snapshot;
            }
        }

        $this->fail("No {$name} component on {$url}.");
    }

    private function callComponent(string $snapshot, string $method, array $params = []): TestResponse
    {
        return $this->postJson('/livewire/update', [
            'components' => [[
                'snapshot' => $snapshot,
                'updates' => [],
                'calls' => [['path' => '', 'method' => $method, 'params' => $params]],
            ]],
        ], ['X-Livewire' => 'true']);
    }

    private function boardUrl(): string
    {
        return "/orgs/{$this->organization->id}/projects/{$this->project->id}/board";
    }

    public function test_moving_a_card_on_the_board_is_saved(): void
    {
        $snapshot = $this->actingAs($this->member)->snapshot($this->boardUrl(), 'task-board');

        $this->callComponent($snapshot, 'move', [$this->task->id, 'in_progress', 0])->assertOk();

        $this->assertSame(TaskStatus::InProgress, $this->task->fresh()->status);
    }

    public function test_a_board_left_open_stops_working_when_the_member_is_removed(): void
    {
        $snapshot = $this->actingAs($this->member)->snapshot($this->boardUrl(), 'task-board');

        $this->organization->users()->detach($this->member);

        $this->callComponent($snapshot, 'move', [$this->task->id, 'done', 0])->assertNotFound();
        $this->assertSame(TaskStatus::Todo, $this->task->fresh()->status);
    }

    public function test_a_viewer_cannot_move_a_card_through_the_update_endpoint(): void
    {
        $viewer = $this->addMember($this->organization, User::factory()->create(), Role::Viewer);
        $snapshot = $this->actingAs($viewer)->snapshot($this->boardUrl(), 'task-board');

        $this->callComponent($snapshot, 'move', [$this->task->id, 'done', 0])->assertForbidden();
        $this->assertSame(TaskStatus::Todo, $this->task->fresh()->status);
    }

    public function test_a_snapshot_cannot_be_replayed_by_someone_outside_the_organization(): void
    {
        $snapshot = $this->actingAs($this->member)->snapshot($this->boardUrl(), 'task-board');

        $outsider = User::factory()->create();
        $this->organizationWith($outsider);

        $this->actingAs($outsider)->callComponent($snapshot, 'move', [$this->task->id, 'done', 0])->assertNotFound();
        $this->assertSame(TaskStatus::Todo, $this->task->fresh()->status);
    }

    public function test_the_notification_bell_updates_from_a_page_inside_an_organization(): void
    {
        $snapshot = $this->actingAs($this->member)->snapshot($this->boardUrl(), 'notification-bell');

        $this->callComponent($snapshot, 'markAllRead')->assertOk();
    }
}
