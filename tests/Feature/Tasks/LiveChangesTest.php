<?php

namespace Tests\Feature\Tasks;

use App\Enums\Role;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Open pages learn that someone else changed what they show. */
class LiveChangesTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private User $almaz;

    private User $kebede;

    private Project $project;

    private Task $task;

    protected function setUp(): void
    {
        parent::setUp();

        $this->organization = Organization::factory()->create();
        $this->almaz = $this->addMember($this->organization, User::factory()->create(['name' => 'Almaz Bekele']), Role::Owner);
        $this->kebede = $this->addMember($this->organization, User::factory()->create(['name' => 'Kebede Tadesse']));
        $this->project = Project::factory()->for($this->organization)->create();
        $this->task = Task::factory()->for($this->project)->create(['title' => 'Pour slab']);
    }

    private function taskUrl(): string
    {
        return "/orgs/{$this->organization->id}/live/projects/{$this->project->id}/tasks/{$this->task->id}";
    }

    public function test_a_task_page_hears_of_another_persons_change_and_not_of_its_own(): void
    {
        $this->actingAs($this->almaz);
        $before = $this->getJson($this->taskUrl())->assertOk()->json('stamp');

        // The page is drawn with the same fingerprint the endpoint gives.
        $this->get("/orgs/{$this->organization->id}/projects/{$this->project->id}/tasks/{$this->task->id}")->assertSee($before, false);

        // Kebede comments: Almaz's page sees a new fingerprint, by Kebede.
        $this->actingAs($this->kebede)->post("/orgs/{$this->organization->id}/projects/{$this->project->id}/tasks/{$this->task->id}/comments", ['body' => 'Done today'])->assertRedirect();
        $this->actingAs($this->almaz)->getJson($this->taskUrl())->assertOk()
            ->assertJson(['by' => 'Kebede Tadesse', 'mine' => false])
            ->assertJsonMissing(['stamp' => $before]);

        // Almaz's own change is marked as hers.
        $this->put("/orgs/{$this->organization->id}/projects/{$this->project->id}/tasks/{$this->task->id}", ['title' => 'Pour slab level 2', 'estimated_cost' => '0', 'status' => 'todo', 'priority' => 'medium'])->assertRedirect();
        $this->getJson($this->taskUrl())->assertJson(['by' => 'Almaz Bekele', 'mine' => true]);
    }

    public function test_the_project_fingerprint_moves_with_any_change_in_the_project_and_only_members_ask(): void
    {
        $url = "/orgs/{$this->organization->id}/live/projects/{$this->project->id}";
        $before = $this->actingAs($this->almaz)->getJson($url)->json('stamp');

        $this->actingAs($this->kebede);
        Task::factory()->for($this->project)->create();
        $this->actingAs($this->almaz)->getJson($url)->assertJsonMissing(['stamp' => $before]);

        $this->actingAs(User::factory()->create())->getJson($url)->assertNotFound();
    }
}
