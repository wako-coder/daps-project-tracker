<?php

namespace Tests\Feature\Billing;

use App\Enums\Role;
use App\Models\AuditEvent;
use App\Models\Invoice;
use App\Models\Organization;
use App\Models\Payment;
use App\Models\Project;
use App\Models\Subscription;
use App\Models\Task;
use App\Models\User;
use App\Support\Billing\Billing;
use App\Support\Billing\PlanLimits;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** Plans, their limits, and how payments start and extend them. */
class BillingRulesTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        config(['plans.plans.team.price_santim' => 1_500_00, 'plans.plans.business.price_santim' => 4_000_00]);

        $this->organization = Organization::factory()->create();
        $this->owner = $this->addMember($this->organization, User::factory()->create(), Role::Owner);
    }

    private function limits(): PlanLimits
    {
        return PlanLimits::for($this->organization);
    }

    private function url(string $path = ''): string
    {
        return "/orgs/{$this->organization->id}{$path}";
    }

    // ---- Which plan is in force

    public function test_a_new_organization_starts_a_trial_of_the_team_plan(): void
    {
        $subscription = Subscription::where('organization_id', $this->organization->id)->sole();

        $this->assertSame(['team', 'trialing'], [$subscription->plan, $subscription->status]);
        $this->assertEqualsWithDelta(now()->addDays(14)->timestamp, $subscription->trial_ends_at->timestamp, 5);
        $this->assertSame(['trial', 'team'], [$this->limits()->state(), $this->limits()->plan()]);
    }

    public function test_the_plan_lapses_to_free_after_the_trial_and_after_the_grace_period(): void
    {
        $this->travel(15)->days();
        $this->assertSame(['free', 'free'], [$this->limits()->state(), $this->limits()->plan()]);

        $this->onPlan($this->organization, 'business');
        $this->assertSame('active', $this->limits()->state());

        $this->travel(1)->months();
        $this->travel(3)->days();
        $this->assertSame(['grace', 'business'], [$this->limits()->state(), $this->limits()->plan()], 'Still honoured for a week after the paid period.');

        $this->travel(5)->days();
        $this->assertSame(['free', 'free'], [$this->limits()->state(), $this->limits()->plan()]);
    }

    public function test_the_daily_check_moves_subscriptions_on_and_is_safe_to_repeat(): void
    {
        $this->travel(15)->days();
        $this->assertSame(1, Billing::expire($this->organization));
        $this->assertSame('canceled', Subscription::sole()->status);
        $this->assertSame(0, Billing::expire($this->organization));

        $this->onPlan($this->organization, 'team');
        $this->travel(1)->months();
        $this->travel(1)->days();
        Billing::expire($this->organization);
        $this->assertSame('past_due', Subscription::sole()->status);

        $this->travel(7)->days();
        Billing::expire($this->organization);
        $this->assertSame('canceled', Subscription::sole()->status);

        $this->artisan('billing:expire')->assertSuccessful();
    }

    // ---- Limits

    public function test_the_free_plan_limits_members_projects_and_features_without_touching_existing_data(): void
    {
        $this->addMember($this->organization, User::factory()->create(), Role::Admin);
        $viewer = $this->addMember($this->organization, User::factory()->create(), Role::Viewer);
        Project::factory()->for($this->organization)->count(3)->create();
        $this->onPlan($this->organization, 'free');
        $this->actingAs($this->owner);

        // Already over the Free limits (3 members, 2 projects): nothing is removed or locked ...
        $this->assertSame(3, $this->organization->users()->count());
        $project = $this->organization->projects()->first();
        $this->put($this->url("/projects/{$project->id}"), ['name' => 'Renamed', 'budget' => '10'])->assertSessionHasNoErrors();
        $this->actingAs($viewer)->get($this->url())->assertOk();
        $this->actingAs($this->owner);

        // ... but nothing more can be added.
        $this->post($this->url('/members'), ['email' => User::factory()->create()->email, 'role' => 'member'])->assertSessionHasErrors('email');
        $this->post($this->url('/projects'), ['name' => 'Fourth', 'budget' => '1'])->assertSessionHasErrors('name');
        $this->put($this->url("/members/{$viewer->id}"), ['role' => 'member'])->assertSessionHasNoErrors();
        $this->put($this->url("/members/{$viewer->id}"), ['role' => 'viewer'])->assertSessionHasErrors('role');
        $this->get($this->url('/reports/portfolio?format=pdf'))->assertSessionHasErrors('format');
        $this->get($this->url('/expenses?export=csv'))->assertSessionHasErrors('export');
        $this->get($this->url('/settings/audit-log?export=csv'))->assertSessionHasErrors('export');

        $this->assertSame(3, $this->organization->users()->count());
        $this->assertSame(3, $this->organization->projects()->count());

        // Archiving frees a place; reopening needs one.
        $projects = $this->organization->projects()->orderBy('id')->get();
        $this->post($this->url("/projects/{$projects[0]->id}/archive"))->assertSessionHasNoErrors();
        $this->post($this->url("/projects/{$projects[1]->id}/archive"))->assertSessionHasNoErrors();
        $this->post($this->url('/projects'), ['name' => 'Fits now', 'budget' => '1'])->assertSessionHasNoErrors();
        $this->post($this->url("/projects/{$projects[0]->id}/unarchive"))->assertSessionHasErrors('name');
    }

    public function test_pending_invitations_hold_a_seat(): void
    {
        config(['services.brevo.key' => 'k', 'services.brevo.from_address' => 'a@example.com']);
        Http::fake(['api.brevo.com/*' => Http::response(['messageId' => 'x'], 201)]);
        $this->onPlan($this->organization, 'free');
        $this->actingAs($this->owner);

        $this->post($this->url('/members'), ['email' => 'one@example.com', 'role' => 'member'])->assertSessionHasNoErrors();
        $this->post($this->url('/members'), ['email' => 'two@example.com', 'role' => 'member'])->assertSessionHasNoErrors();
        $this->post($this->url('/members'), ['email' => 'three@example.com', 'role' => 'member'])->assertSessionHasErrors('email');

        $this->assertSame(['members' => 3, 'active_projects' => 0, 'storage_bytes' => 0], $this->limits()->usage());
    }

    public function test_the_team_plan_has_exports_and_viewers_but_not_the_audit_export(): void
    {
        $this->onPlan($this->organization, 'team');
        $this->actingAs($this->owner);

        $this->get($this->url('/reports/portfolio?format=pdf'))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->post($this->url('/members'), ['email' => User::factory()->create()->email, 'role' => 'viewer'])->assertSessionHasNoErrors();
        $this->get($this->url('/settings/audit-log?export=csv'))->assertSessionHasErrors('export');
        $this->get($this->url('/settings/audit-log'))->assertOk();

        $this->onPlan($this->organization, 'business');
        $this->get($this->url('/settings/audit-log?export=csv'))->assertOk();
    }

    public function test_uploads_stop_at_the_plans_storage_limit(): void
    {
        Storage::fake(config('tracker.attachments_disk'));
        config(['plans.plans.free.storage_mb' => 1]);
        $this->onPlan($this->organization, 'free');
        $task = Task::factory()->for(Project::factory()->for($this->organization))->create();
        $url = $this->url("/projects/{$task->project_id}/tasks/{$task->id}/attachments");
        $this->actingAs($this->owner);

        $this->post($url, ['file' => UploadedFile::fake()->create('a.pdf', 700, 'application/pdf')])->assertSessionHasNoErrors();
        $this->post($url, ['file' => UploadedFile::fake()->create('b.pdf', 700, 'application/pdf')])->assertSessionHasErrors('file');

        $this->assertSame(1, $task->attachments()->count());
        $this->assertCount(1, Storage::disk(config('tracker.attachments_disk'))->allFiles());
    }

    // ---- Payments

    public function test_a_confirmed_payment_starts_the_plan_and_issues_one_invoice(): void
    {
        $payment = Billing::request($this->organization, 'business', 3, $this->owner);

        $this->assertSame(['bank_transfer', 'pending', 12_000_00, 3], [$payment->provider, $payment->status, $payment->amount_santim, $payment->months]);
        $this->assertStringStartsWith("PT-{$this->organization->id}-", $payment->provider_reference);
        $this->assertSame('trial', $this->limits()->state(), 'Asking to pay changes nothing yet.');

        $staff = User::factory()->create();
        Billing::confirm($payment, $staff);
        Billing::confirm($payment, $staff);

        $subscription = Subscription::sole();
        $this->assertSame(['business', 'active', null], [$subscription->plan, $subscription->status, $subscription->trial_ends_at]);
        $this->assertSame(now()->addMonthsNoOverflow(3)->toDateString(), $subscription->current_period_end->toDateString());
        $this->assertSame(['succeeded', $staff->id], [$payment->fresh()->status, $payment->fresh()->recorded_by]);

        $invoice = Invoice::sole();
        $this->assertSame(12_000_00, $invoice->amount_santim);
        $this->assertMatchesRegularExpression('/^INV-\d{4}-\d{6}$/', $invoice->number);
        $this->assertSame(1, AuditEvent::where('action', 'billing.payment_received')->count(), 'Confirming twice applies the payment once.');
    }

    public function test_paying_again_for_the_same_plan_adds_to_the_end_of_the_period(): void
    {
        Billing::confirm(Billing::request($this->organization, 'team', 1, $this->owner));
        Billing::confirm(Billing::request($this->organization, 'team', 2, $this->owner));

        $this->assertSame(now()->addMonthsNoOverflow(3)->toDateString(), Subscription::sole()->current_period_end->toDateString());
        $this->assertSame(2, Invoice::count());
        $this->assertSame(2, Invoice::distinct()->count('number'));

        // A different plan starts from today.
        Billing::confirm(Billing::request($this->organization, 'business', 1, $this->owner));
        $this->assertSame(['business', now()->addMonthNoOverflow()->toDateString()], [Subscription::sole()->plan, Subscription::sole()->current_period_end->toDateString()]);
    }

    public function test_requests_are_validated_and_a_new_request_replaces_the_open_one(): void
    {
        foreach ([['free', 1, 'plan'], ['team', 0, 'months'], ['team', 25, 'months']] as [$plan, $months, $field]) {
            try {
                Billing::request($this->organization, $plan, $months, $this->owner);
                $this->fail('Accepted.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey($field, $exception->errors());
            }
        }

        config(['plans.plans.team.price_santim' => 0]);
        try {
            Billing::request($this->organization, 'team', 1, $this->owner);
            $this->fail('A plan with no price was sold.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('plan', $exception->errors());
        }

        config(['plans.plans.team.price_santim' => 1_500_00]);
        $first = Billing::request($this->organization, 'team', 1, $this->owner);
        $second = Billing::request($this->organization, 'team', 6, $this->owner);

        $this->assertSame(['failed', 'pending'], [$first->fresh()->status, $second->fresh()->status]);
        $this->assertSame(1, Payment::where('status', 'pending')->count());

        // A replaced request can no longer be confirmed.
        try {
            Billing::confirm($first);
            $this->fail('A replaced payment was confirmed.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('payment', $exception->errors());
        }
    }

    public function test_billing_records_are_invisible_to_another_organization_in_the_database(): void
    {
        Billing::confirm(Billing::request($this->organization, 'team', 1, $this->owner));
        $other = Organization::factory()->create();

        Tenant::set($other);

        $this->assertSame(1, DB::table('subscriptions')->count(), 'Only its own.');
        $this->assertSame(0, DB::table('payments')->count());
        $this->assertSame(0, DB::table('invoices')->count());
    }

    public function test_a_suspended_organization_cannot_be_opened_by_anyone(): void
    {
        $this->organization->forceFill(['suspended_at' => now()])->save();

        $this->actingAs($this->owner)->get($this->url())->assertForbidden()->assertSee('suspended');
        $this->get('/orgs')->assertOk();

        $this->organization->forceFill(['suspended_at' => null])->save();
        $this->get($this->url())->assertOk();
    }
}
