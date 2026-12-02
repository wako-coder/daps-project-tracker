<?php

namespace Tests\Feature\Billing;

use App\Enums\Role;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LimitsTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->organization = Organization::factory()->create();
        $this->owner = $this->addMember($this->organization, User::factory()->create(), Role::Owner);
    }

    public function test_every_page_carries_the_security_headers(): void
    {
        foreach ([$this->get('/login'), $this->actingAs($this->owner)->get("/orgs/{$this->organization->id}")] as $response) {
            $response->assertOk()
                ->assertHeader('X-Content-Type-Options', 'nosniff')
                ->assertHeader('X-Frame-Options', 'DENY')
                ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');

            $policy = $response->headers->get('Content-Security-Policy');
            $this->assertStringContainsString("frame-ancestors 'none'", $policy);
            // Forms post here, and may then be redirected to an https site (Chapa, a sign-on provider, Telegram).
            $this->assertStringContainsString("form-action 'self' https:", $policy);
            $this->assertStringContainsString("object-src 'none'", $policy);
        }
    }

    public function test_strict_transport_security_is_sent_only_over_https(): void
    {
        $this->get('/login')->assertHeaderMissing('Strict-Transport-Security');
        $this->get('https://localhost/login')->assertHeader('Strict-Transport-Security');
    }

    public function test_changes_are_rate_limited_per_user_and_reading_is_not(): void
    {
        $project = Project::factory()->for($this->organization)->create();
        $url = "/orgs/{$this->organization->id}/projects/{$project->id}";
        $this->actingAs($this->owner);

        for ($i = 1; $i <= 60; $i++) {
            $this->post("{$url}/tasks", ['title' => "Task {$i}", 'estimated_cost' => '1', 'status' => 'todo', 'priority' => 'low'])->assertRedirect();
        }

        $this->post("{$url}/tasks", ['title' => 'One too many', 'estimated_cost' => '1', 'status' => 'todo', 'priority' => 'low'])->assertTooManyRequests();
        $this->assertSame(60, $project->tasks()->count());

        // Reading still works, and so does another user.
        $this->get($url)->assertOk();
        $colleague = $this->addMember($this->organization, User::factory()->create());
        $this->actingAs($colleague)->post("{$url}/tasks", ['title' => 'Mine', 'estimated_cost' => '1', 'status' => 'todo', 'priority' => 'low'])->assertRedirect();
    }

    public function test_adding_members_has_a_tighter_limit(): void
    {
        $this->actingAs($this->owner);

        for ($i = 1; $i <= 5; $i++) {
            $this->post("/orgs/{$this->organization->id}/members", ['email' => User::factory()->create()->email, 'role' => 'member'])->assertRedirect();
        }

        $this->post("/orgs/{$this->organization->id}/members", ['email' => User::factory()->create()->email, 'role' => 'member'])->assertTooManyRequests();
        $this->assertSame(6, $this->organization->users()->count());
    }

    public function test_long_lists_are_split_into_pages(): void
    {
        $project = Project::factory()->for($this->organization)->create(['name' => 'AAA First']);
        Project::factory()->for($this->organization)->count(26)->create();
        Task::factory()->for($project)->count(26)->create();
        $this->actingAs($this->owner);

        $first = $this->get("/orgs/{$this->organization->id}")->assertOk()->assertSee('Page 1 of 2');
        $this->assertCount(25, $first->viewData('projects'));
        $this->assertCount(2, $this->get("/orgs/{$this->organization->id}?projects_page=2")->viewData('projects'));

        $tasks = $this->get("/orgs/{$this->organization->id}/projects/{$project->id}")->assertOk()->assertSee('Page 1 of 2');
        $this->assertCount(25, $tasks->viewData('tasks'));

        // The priority filter is kept when moving to the next page.
        $this->get("/orgs/{$this->organization->id}/projects/{$project->id}?priority=medium")->assertSee('priority=medium&amp;page=2', false);
    }
}
