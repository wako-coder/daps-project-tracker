<?php

namespace Tests\Feature\Billing;

use App\Enums\Role;
use App\Models\AuditEvent;
use App\Models\Organization;
use App\Models\Payment;
use App\Models\Subscription;
use App\Models\User;
use App\Support\Billing\Billing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

/** The owner's billing page and the service staff's admin pages. */
class BillingPagesTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private User $owner;

    private User $admin;

    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();

        config(['plans.plans.team.price_santim' => 1_500_00, 'plans.plans.business.price_santim' => 0]);

        $this->organization = Organization::factory()->create(['name' => 'Entoto Builders']);
        $this->owner = $this->addMember($this->organization, User::factory()->create(), Role::Owner);
        $this->admin = $this->addMember($this->organization, User::factory()->create(), Role::Admin);

        // Service staff: flagged from the command line, with two-factor login on.
        $this->staff = User::factory()->create();
        $this->staff->forceFill([
            'is_platform_admin' => true,
            'two_factor_secret' => encrypt((new Google2FA)->generateSecretKey()),
            'two_factor_confirmed_at' => now(),
        ])->save();
    }

    private function url(string $path = ''): string
    {
        return "/orgs/{$this->organization->id}{$path}";
    }

    public function test_only_the_owner_sees_the_billing_page(): void
    {
        $this->actingAs($this->owner)->get($this->url('/settings/billing'))
            ->assertOk()->assertSee('Free trial until')->assertSee('Team')->assertSee('ETB 1,500.00')->assertSee('On request');

        $this->actingAs($this->admin)->get($this->url('/settings/billing'))->assertForbidden();
        $this->actingAs($this->admin)->post($this->url('/settings/billing/request'), ['plan' => 'team', 'months' => 1])->assertForbidden();
        $this->assertSame(0, Payment::count());
    }

    public function test_the_owner_requests_a_plan_and_sees_the_reference_to_pay_with(): void
    {
        config(['plans.bank_transfer' => ['account_name' => 'Tracker PLC', 'bank' => 'Example Bank', 'account_number' => '1000123']]);
        $this->actingAs($this->owner);

        $this->post($this->url('/settings/billing/request'), ['plan' => 'nope', 'months' => 1])->assertSessionHasErrors('plan');
        $this->post($this->url('/settings/billing/request'), ['plan' => 'team', 'months' => 99])->assertSessionHasErrors('months');
        $this->post($this->url('/settings/billing/request'), ['plan' => 'business', 'months' => 1])->assertSessionHasErrors('plan');

        $this->post($this->url('/settings/billing/request'), ['plan' => 'team', 'months' => 3])->assertSessionHasNoErrors();

        $payment = Payment::sole();
        $this->assertSame([4_500_00, $this->owner->id], [$payment->amount_santim, $payment->requested_by]);

        $this->get($this->url('/settings/billing'))->assertOk()
            ->assertSee($payment->provider_reference)->assertSee('ETB 4,500.00')->assertSee('1000123')->assertSee('Tracker PLC');
    }

    public function test_an_invoice_downloads_as_a_pdf_for_the_owner_only(): void
    {
        $invoice = Billing::confirm(Billing::request($this->organization, 'team', 1, $this->owner))->invoice;
        $url = $this->url("/settings/billing/invoices/{$invoice->id}");

        $response = $this->actingAs($this->owner)->get($url)->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $response->getContent());
        $this->assertStringContainsString($invoice->number.'.pdf', $response->headers->get('content-disposition'));

        $this->actingAs($this->admin)->get($url)->assertForbidden();

        // Another organization's owner cannot reach it through their own organization either.
        $other = Organization::factory()->create();
        $otherOwner = $this->addMember($other, User::factory()->create(), Role::Owner);
        $this->actingAs($otherOwner)->get("/orgs/{$other->id}/settings/billing/invoices/{$invoice->id}")->assertNotFound();
        $this->actingAs($otherOwner)->get($url)->assertNotFound();
    }

    // ---- Service staff

    public function test_the_admin_pages_do_not_exist_for_anyone_but_staff(): void
    {
        $this->get('/admin')->assertRedirect('/login');

        foreach ([$this->owner, $this->admin] as $user) {
            $this->actingAs($user)->get('/admin')->assertNotFound();
            $this->actingAs($user)->get('/admin/payments')->assertNotFound();
            $this->actingAs($user)->post("/admin/organizations/{$this->organization->id}/suspend", ['reason' => 'x'])->assertNotFound();
        }

        $this->assertNull($this->organization->fresh()->suspended_at);
    }

    public function test_staff_without_two_factor_login_are_sent_to_turn_it_on(): void
    {
        $this->staff->forceFill(['two_factor_confirmed_at' => null])->save();

        $this->actingAs($this->staff)->get('/admin')->assertRedirect('/profile')->assertSessionHasErrors('two_factor');
    }

    public function test_staff_access_is_given_only_from_the_command_line(): void
    {
        $this->artisan('platform:admin', ['email' => $this->admin->email])->assertSuccessful();
        $this->assertTrue($this->admin->fresh()->is_platform_admin);

        $this->artisan('platform:admin', ['email' => $this->admin->email, '--revoke' => true])->assertSuccessful();
        $this->assertFalse($this->admin->fresh()->is_platform_admin);

        $this->artisan('platform:admin', ['email' => 'nobody@example.com'])->assertFailed();

        // No form field can set it.
        $this->actingAs($this->admin)->put('/user/profile-information', ['name' => 'X', 'email' => $this->admin->email, 'timezone' => 'UTC', 'is_platform_admin' => 1]);
        $this->assertFalse($this->admin->fresh()->is_platform_admin);
    }

    public function test_staff_see_every_organization_with_its_plan_and_usage(): void
    {
        $other = Organization::factory()->create(['name' => 'Abay Consulting']);
        $this->addMember($other, User::factory()->create(['email' => 'hana@abay.example']), Role::Owner);
        $this->onPlan($other, 'business');

        $this->actingAs($this->staff)->get('/admin')->assertOk()
            ->assertSee('Entoto Builders')->assertSee($this->owner->email)
            ->assertSee('Abay Consulting')->assertSee('hana@abay.example')->assertSee('Business');

        $this->get('/admin?q=abay')->assertOk()->assertSee('Abay Consulting')->assertDontSee('Entoto Builders');
    }

    public function test_staff_confirm_a_bank_payment_and_the_plan_starts(): void
    {
        $payment = Billing::request($this->organization, 'team', 6, $this->owner);

        $this->actingAs($this->staff)->get('/admin/payments')->assertOk()->assertSee($payment->provider_reference)->assertSee('Entoto Builders');

        $this->post("/admin/payments/{$payment->id}/confirm")->assertSessionHasNoErrors();
        $this->post("/admin/payments/{$payment->id}/confirm")->assertSessionHasNoErrors();
        $this->post('/admin/payments/999999/confirm')->assertNotFound();

        $subscription = Subscription::where('organization_id', $this->organization->id)->sole();
        $this->assertSame(['team', 'active'], [$subscription->plan, $subscription->status]);
        $this->assertSame($this->staff->id, $payment->fresh()->recorded_by);
        $this->assertSame(1, $this->organization->invoices()->count());

        // The owner sees it on their own page and in their own audit log.
        $this->actingAs($this->owner)->get($this->url('/settings/billing'))->assertOk()->assertSee('Paid until');
        $this->assertSame(1, AuditEvent::where('organization_id', $this->organization->id)->where('action', 'billing.payment_received')->count());
    }

    public function test_staff_suspend_and_restore_an_organization_and_it_is_logged_for_the_owner(): void
    {
        $this->actingAs($this->staff);

        $this->post("/admin/organizations/{$this->organization->id}/suspend", [])->assertSessionHasErrors('reason');
        $this->post("/admin/organizations/{$this->organization->id}/suspend", ['reason' => 'Payment dispute'])->assertSessionHasNoErrors();

        $this->assertNotNull($this->organization->fresh()->suspended_at);
        $this->actingAs($this->owner)->get($this->url())->assertForbidden();

        $this->actingAs($this->staff)->post("/admin/organizations/{$this->organization->id}/restore")->assertSessionHasNoErrors();
        $this->actingAs($this->owner)->get($this->url())->assertOk();

        $this->assertSame(
            ['organization.suspended', 'organization.restored'],
            AuditEvent::where('organization_id', $this->organization->id)->whereIn('action', ['organization.suspended', 'organization.restored'])->orderBy('id')->pluck('action')->all(),
        );
        $this->assertSame('Payment dispute', AuditEvent::where('action', 'organization.suspended')->sole()->changes['reason']);
    }

    public function test_staff_are_not_members_and_cannot_open_an_organizations_own_pages(): void
    {
        $this->actingAs($this->staff)->get($this->url())->assertNotFound();
        $this->get($this->url('/settings/billing'))->assertNotFound();
    }
}
