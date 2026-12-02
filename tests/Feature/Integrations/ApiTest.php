<?php

namespace Tests\Feature\Integrations;

use App\Enums\Role;
use App\Enums\TaskStatus;
use App\Models\ApiToken;
use App\Models\AuditEvent;
use App\Models\Expense;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The public API: tokens, what they can reach, and what they can change. */
class ApiTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private User $owner;

    private User $member;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();

        $this->organization = $this->onPlan(Organization::factory()->create(['name' => 'Entoto Builders']), 'business');
        $this->owner = $this->addMember($this->organization, User::factory()->create(), Role::Owner);
        $this->member = $this->addMember($this->organization, User::factory()->create());
        $this->project = Project::factory()->for($this->organization)->create(['name' => 'Bole Office', 'budget_santim' => 1_000_000_00]);
    }

    /** Create a token through the settings page, as a manager would, and return the plain token. */
    private function token(string $ability = 'read', ?Organization $organization = null): string
    {
        $organization ??= $this->organization;
        $owner = $organization->is($this->organization) ? $this->owner : $organization->users()->wherePivot('role', 'owner')->first();

        $this->actingAs($owner)->post("/orgs/{$organization->id}/settings/integrations/tokens", ['name' => 'Accounting', 'ability' => $ability, 'expires_in_days' => '90'])
            ->assertSessionHasNoErrors();

        $plain = session('new_secret');
        $this->assertStringStartsWith('pt_', $plain);
        auth()->logout();

        return $plain;
    }

    private function api(string $token): static
    {
        return $this->withHeaders(['Authorization' => "Bearer {$token}", 'Accept' => 'application/json']);
    }

    public function test_a_token_is_shown_once_and_stored_only_as_a_hash(): void
    {
        $plain = $this->token();
        $stored = ApiToken::sole();

        $this->assertSame(ApiToken::hash($plain), $stored->token_hash);
        $this->assertStringNotContainsString($plain, json_encode($stored->getAttributes()));
        $page = "/orgs/{$this->organization->id}/settings/integrations";
        $this->actingAs($this->owner)->get($page)->assertOk()->assertSee($plain);
        $this->get($page)->assertOk()->assertDontSee($plain)->assertSee($stored->prefix);
    }

    public function test_a_token_reads_its_own_organization(): void
    {
        Task::factory()->for($this->project)->create(['title' => 'Survey', 'estimated_cost_santim' => 25_000_00]);
        Expense::factory()->for($this->project)->approved()->create(['amount_santim' => 750_50]);
        $token = $this->token();

        $this->api($token)->getJson('/api/v1/organization')->assertOk()->assertJsonPath('data.name', 'Entoto Builders');

        $this->api($token)->getJson('/api/v1/projects')->assertOk()
            ->assertJsonPath('data.0.name', 'Bole Office')
            ->assertJsonPath('data.0.budget_santim', 1_000_000_00)
            ->assertJsonPath('data.0.spent_santim', 750_50)
            ->assertJsonPath('meta.total', 1);

        $this->api($token)->getJson("/api/v1/projects/{$this->project->id}/budget")->assertOk()
            ->assertJsonPath('data.spent_santim', 750_50)
            ->assertJsonPath('data.remaining_santim', 1_000_000_00 - 750_50);

        $this->api($token)->getJson("/api/v1/projects/{$this->project->id}/tasks")->assertOk()
            ->assertJsonPath('data.0.title', 'Survey')
            ->assertJsonPath('data.0.reference', $this->project->code.'-1');

        $this->api($token)->getJson('/api/v1/expenses?status=approved')->assertOk()->assertJsonPath('data.0.amount_santim', 750_50);
    }

    public function test_a_token_never_reaches_another_organization(): void
    {
        $other = $this->onPlan(Organization::factory()->create(), 'business');
        $this->addMember($other, User::factory()->create(), Role::Owner);
        $theirs = Project::factory()->for($other)->create(['name' => 'Secret Other Project']);
        Task::factory()->for($theirs)->create();
        Expense::factory()->for($theirs)->approved()->create(['vendor' => 'Secret Vendor']);

        $token = $this->token();

        $this->api($token)->getJson("/api/v1/projects/{$theirs->id}")->assertNotFound();
        $this->api($token)->getJson("/api/v1/projects/{$theirs->id}/tasks")->assertNotFound();
        $this->api($token)->getJson("/api/v1/projects/{$theirs->id}/budget")->assertNotFound();
        $this->assertStringNotContainsString('Secret', $this->api($token)->getJson('/api/v1/projects')->getContent());
        $this->assertStringNotContainsString('Secret', $this->api($token)->getJson("/api/v1/expenses?project_id={$theirs->id}")->getContent());
    }

    public function test_a_write_token_creates_and_updates_tasks_and_the_change_is_credited_to_it(): void
    {
        $token = $this->token('write');
        $url = "/api/v1/projects/{$this->project->id}/tasks";

        $created = $this->api($token)->postJson($url, [
            'title' => 'Order cement', 'estimated_cost_santim' => 120_000_00, 'priority' => 'high',
            'assignee_id' => $this->member->id, 'due_date' => '2027-01-15',
        ])->assertCreated()->assertJsonPath('data.assignee.id', $this->member->id)->json('data');

        $this->api($token)->patchJson("{$url}/{$created['id']}", ['status' => 'done'])->assertOk()->assertJsonPath('data.status', 'done');

        $task = Task::findOrFail($created['id']);
        $this->assertSame([TaskStatus::Done, 120_000_00], [$task->status, $task->estimated_cost_santim]);
        $this->assertNotNull($task->completed_at);

        $event = AuditEvent::where('action', 'task.created')->sole();
        $this->assertNull($event->actor_id);
        $this->assertSame('Accounting', $event->changes['via_api_token']);
    }

    public function test_writes_are_validated_and_ids_from_elsewhere_refused(): void
    {
        $token = $this->token('write');
        $url = "/api/v1/projects/{$this->project->id}/tasks";
        $stranger = User::factory()->create();

        $this->api($token)->postJson($url, [])->assertUnprocessable()->assertJsonValidationErrors(['title', 'estimated_cost_santim']);
        $this->api($token)->postJson($url, ['title' => 'X', 'estimated_cost_santim' => -1])->assertJsonValidationErrors('estimated_cost_santim');
        $this->api($token)->postJson($url, ['title' => 'X', 'estimated_cost_santim' => 1, 'assignee_id' => $stranger->id])->assertJsonValidationErrors('assignee_id');
        $this->api($token)->postJson($url, ['title' => 'X', 'estimated_cost_santim' => 1, 'status' => 'finished'])->assertJsonValidationErrors('status');

        $this->assertSame(0, Task::count());
    }

    public function test_a_read_token_cannot_change_anything(): void
    {
        $token = $this->token('read');

        $this->api($token)->postJson("/api/v1/projects/{$this->project->id}/tasks", ['title' => 'X', 'estimated_cost_santim' => 1])
            ->assertForbidden()->assertJsonPath('message', 'This access token can only read.');
        $this->assertSame(0, Task::count());
    }

    public function test_bad_revoked_and_expired_tokens_are_refused(): void
    {
        $this->getJson('/api/v1/projects')->assertUnauthorized();
        $this->api('pt_'.str_repeat('x', 48))->getJson('/api/v1/projects')->assertUnauthorized();
        $this->api('not-a-token')->getJson('/api/v1/projects')->assertUnauthorized();

        $token = $this->token();
        $this->api($token)->getJson('/api/v1/projects')->assertOk();

        $this->travel(91)->days();
        $this->api($token)->getJson('/api/v1/projects')->assertUnauthorized();
        $this->travelBack();

        $id = ApiToken::sole()->id;
        $this->flushHeaders();
        $this->actingAs($this->owner)->delete("/orgs/{$this->organization->id}/settings/integrations/tokens/{$id}")->assertSessionHasNoErrors();
        auth()->logout();
        $this->api($token)->getJson('/api/v1/projects')->assertUnauthorized();
    }

    public function test_the_api_needs_the_business_plan_and_an_active_organization(): void
    {
        $token = $this->token();

        $this->onPlan($this->organization, 'team');
        $this->api($token)->getJson('/api/v1/projects')->assertForbidden();

        $this->flushHeaders();
        $this->actingAs($this->owner)->post("/orgs/{$this->organization->id}/settings/integrations/tokens", ['name' => 'X', 'ability' => 'read'])->assertSessionHasErrors('name');
        auth()->logout();

        $this->onPlan($this->organization, 'business');
        $this->organization->forceFill(['suspended_at' => now()])->save();
        $this->api($token)->getJson('/api/v1/projects')->assertForbidden();
    }

    public function test_only_managers_manage_tokens(): void
    {
        $url = "/orgs/{$this->organization->id}/settings/integrations";

        $this->actingAs($this->member)->get($url)->assertForbidden();
        $this->actingAs($this->member)->post("{$url}/tokens", ['name' => 'X', 'ability' => 'write'])->assertForbidden();
        $this->assertSame(0, ApiToken::count());

        // A token id of another organization cannot be revoked through this one.
        $other = $this->onPlan(Organization::factory()->create(), 'business');
        $this->addMember($other, User::factory()->create(), Role::Owner);
        $this->token('read', $other);
        $theirs = ApiToken::where('organization_id', $other->id)->sole();

        $this->actingAs($this->owner)->delete("{$url}/tokens/{$theirs->id}")->assertNotFound();
        $this->assertNull($theirs->fresh()->revoked_at);
    }

    public function test_requests_are_rate_limited_per_token(): void
    {
        $token = $this->token();

        for ($i = 0; $i < 120; $i++) {
            $this->api($token)->getJson('/api/v1/organization')->assertOk();
        }

        $this->api($token)->getJson('/api/v1/organization')->assertTooManyRequests();
    }

    public function test_the_documentation_page_is_public(): void
    {
        $this->get('/developers')->assertOk()->assertSee('/api/v1/projects')->assertSee('X-Tracker-Signature');
    }
}
