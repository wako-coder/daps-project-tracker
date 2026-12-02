<?php

namespace Tests\Feature\Integrations;

use App\Actions\Expenses\ExpenseWorkflow;
use App\Enums\Role;
use App\Jobs\DeliverWebhook;
use App\Models\Expense;
use App\Models\Organization;
use App\Models\Project;
use App\Models\User;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use App\Support\Integrations\Webhooks;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Webhooks: who is told, what they receive, and how it is signed. */
class WebhookTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private User $owner;

    private User $admin;

    private Project $project;

    protected function tearDown(): void
    {
        Webhooks::resolveHostsUsing(null);

        parent::tearDown();
    }

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();

        // Test host names stand for a public address; real DNS is never asked.
        Webhooks::resolveHostsUsing(fn (string $host) => $host === 'internal.example.com' ? ['10.0.0.8'] : ['93.184.215.14']);

        $this->organization = $this->onPlan(Organization::factory()->create(), 'business');
        $this->owner = $this->addMember($this->organization, User::factory()->create(), Role::Owner);
        $this->admin = $this->addMember($this->organization, User::factory()->create(), Role::Admin);
        $this->project = Project::factory()->for($this->organization)->create();
    }

    /** An endpoint made directly (the settings form checks the address's DNS, which tests avoid). */
    private function endpoint(array $events, string $url = 'https://hooks.example.com/in'): WebhookEndpoint
    {
        return WebhookEndpoint::forceCreate([
            'organization_id' => $this->organization->id,
            'url' => $url,
            'secret' => 'whsec_test',
            'events' => $events,
            'active' => true,
        ]);
    }

    public function test_an_approved_expense_is_sent_signed_to_the_endpoints_that_asked_for_it(): void
    {
        Http::fake(['hooks.example.com/*' => Http::response('', 200), 'other.example.com/*' => Http::response('', 200)]);
        $wanted = $this->endpoint(['expense.approved']);
        $this->endpoint(['task.created'], 'https://other.example.com/in');

        $expense = Expense::factory()->for($this->project)->submitted()->create(['amount_santim' => 750_50]);
        $expense->forceFill(['submitted_by' => $this->owner->id])->save();
        ExpenseWorkflow::approve($expense, $this->admin);

        Http::assertSentCount(1);
        Http::assertSent(function (Request $request) use ($expense) {
            $body = $request->body();
            [$t, $v1] = array_map(fn ($part) => explode('=', $part, 2)[1], explode(',', $request->header('X-Tracker-Signature')[0]));
            $payload = json_decode($body, true);

            return $request->url() === 'https://hooks.example.com/in'
                && $request->header('X-Tracker-Event')[0] === 'expense.approved'
                && hash_equals(hash_hmac('sha256', $t.'.'.$body, 'whsec_test'), $v1)
                && $payload['event'] === 'expense.approved'
                && $payload['data']['subject_id'] === $expense->id
                && $payload['data']['changes']['amount_santim'] === 750_50;
        });

        $delivery = WebhookDelivery::sole();
        $this->assertSame(['delivered', 200, 1, $wanted->id], [$delivery->status, $delivery->response_status, $delivery->attempts, $delivery->webhook_endpoint_id]);
    }

    public function test_a_failing_receiver_is_retried_and_finally_marked_failed(): void
    {
        Http::fake(['hooks.example.com/*' => Http::response('down', 503)]);
        $this->endpoint(['task.created']);

        // The sync queue cannot wait between tries, so the job is run by hand, as the worker would.
        $this->project->tasks()->create(['title' => 'Survey', 'estimated_cost_santim' => 0]);
        $delivery = WebhookDelivery::sole();
        $this->assertSame(['pending', 503], [$delivery->status, $delivery->response_status]);

        $job = new class($this->organization->id, $delivery->id) extends DeliverWebhook
        {
            public int $tries = 2;

            public function attempts(): int
            {
                return 2;
            }

            public function release($delay = 0) {}
        };
        $job->handle();

        $this->assertSame('failed', $delivery->fresh()->status);
        $this->assertStringContainsString('503', $delivery->fresh()->error);
    }

    public function test_switched_off_or_unsubscribed_endpoints_get_nothing(): void
    {
        Http::fake();
        $this->endpoint(['task.created'])->forceFill(['active' => false])->save();
        $this->endpoint(['expense.approved']);

        $this->project->tasks()->create(['title' => 'Survey', 'estimated_cost_santim' => 0]);

        Http::assertNothingSent();
        $this->assertSame(0, WebhookDelivery::count());
    }

    public function test_another_organizations_events_never_reach_this_organizations_endpoint(): void
    {
        Http::fake();
        $this->endpoint(['task.created']);
        $other = $this->onPlan(Organization::factory()->create(), 'business');

        Project::factory()->for($other)->create()->tasks()->create(['title' => 'Their task', 'estimated_cost_santim' => 0]);

        Http::assertNothingSent();
    }

    public function test_the_job_sets_the_tenant_itself(): void
    {
        Http::fake(['hooks.example.com/*' => Http::response('', 204)]);
        $endpoint = $this->endpoint(['task.created']);
        $delivery = WebhookDelivery::forceCreate([
            'organization_id' => $this->organization->id, 'webhook_endpoint_id' => $endpoint->id,
            'event_id' => (string) Str::uuid(), 'event' => 'task.created', 'payload' => ['event' => 'task.created'], 'status' => 'pending',
        ]);

        Tenant::clear();
        (new DeliverWebhook($this->organization->id, $delivery->id))->handle();
        Tenant::enableBypass();

        $this->assertSame('delivered', $delivery->fresh()->status);
    }

    public function test_only_public_https_addresses_are_allowed(): void
    {
        foreach (['http://example.com/in', 'https://127.0.0.1/in', 'https://10.0.0.5/in', 'https://192.168.1.10/in', 'https://[::1]/in', 'https://user:pw@example.com/in', 'ftp://example.com'] as $url) {
            $this->assertFalse(Webhooks::isSafeUrl($url), $url);
        }

        $this->assertTrue(Webhooks::isSafeUrl('https://93.184.215.14/in'));
        $this->assertTrue(Webhooks::isSafeUrl('https://hooks.example.com/in'));
        $this->assertFalse(Webhooks::isSafeUrl('https://internal.example.com/in'), 'A public name that points inside is refused.');

        $this->actingAs($this->owner)->post("/orgs/{$this->organization->id}/settings/integrations/webhooks", ['url' => 'https://127.0.0.1/hook', 'events' => ['task.created']])
            ->assertSessionHasErrors('url');
        $this->post("/orgs/{$this->organization->id}/settings/integrations/webhooks", ['url' => 'https://93.184.215.14/hook', 'events' => ['nope']])
            ->assertSessionHasErrors('events.0');
        $this->assertSame(0, WebhookEndpoint::count());
    }

    public function test_a_manager_adds_a_webhook_sees_its_secret_once_and_can_ping_it(): void
    {
        Http::fake(['93.184.215.14/*' => Http::response('', 200)]);
        $url = "/orgs/{$this->organization->id}/settings/integrations";

        $this->actingAs($this->owner)->post("{$url}/webhooks", ['url' => 'https://93.184.215.14/hook', 'events' => ['task.created', 'expense.approved']])
            ->assertSessionHasNoErrors();

        $secret = session('new_secret');
        $endpoint = WebhookEndpoint::sole();
        $this->assertStringStartsWith('whsec_', $secret);
        $this->assertSame($secret, $endpoint->secret);
        $this->assertStringNotContainsString($secret, (string) DB::table('webhook_endpoints')->value('secret'), 'Stored encrypted.');
        // Shown on the page straight after creating it, and never again.
        $this->get($url)->assertOk()->assertSee($secret);
        $this->get($url)->assertOk()->assertDontSee($secret);

        $this->post("{$url}/webhooks/{$endpoint->id}/ping")->assertSessionHasNoErrors();
        $this->assertSame(['ping', 'delivered'], [WebhookDelivery::sole()->event, WebhookDelivery::sole()->status]);
    }
}
