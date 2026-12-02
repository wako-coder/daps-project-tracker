<?php

namespace Tests\Feature\Billing;

use App\Enums\Role;
use App\Models\Organization;
use App\Models\Payment;
use App\Models\User;
use App\Support\Billing\PlanLimits;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Paying for a plan with Chapa's hosted checkout. */
class ChapaTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private User $owner;

    /** What Chapa's verify API answers next. */
    private array $verify = [];

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.chapa' => ['secret_key' => 'CHASECK_TEST-abc', 'webhook_secret' => 'hook-secret']]);
        $this->organization = $this->onPlan(Organization::factory()->create(), 'free');
        $this->owner = $this->addMember($this->organization, User::factory()->create(['name' => 'Kebede Tadesse']), Role::Owner);

        Http::fake([
            'api.chapa.co/v1/transaction/initialize' => Http::response(['message' => 'Hosted Link', 'status' => 'success', 'data' => ['checkout_url' => 'https://checkout.chapa.co/checkout/payment/test123']]),
            'api.chapa.co/v1/transaction/verify/*' => fn () => $this->verify === []
                ? Http::response(['message' => 'Payment not paid yet', 'status' => 'failed', 'data' => null], 404)
                : Http::response(['message' => 'Payment details', 'status' => 'success', 'data' => $this->verify]),
        ]);
    }

    private function pay(string $plan = 'team', int $months = 3): Payment
    {
        $this->actingAs($this->owner)->post("/orgs/{$this->organization->id}/settings/billing/chapa", ['plan' => $plan, 'months' => $months])
            ->assertRedirect('https://checkout.chapa.co/checkout/payment/test123');

        return Payment::latest('id')->firstOrFail();
    }

    private function paidAtChapa(Payment $payment, array $override = []): void
    {
        $this->verify = $override + ['status' => 'success', 'tx_ref' => $payment->provider_reference, 'amount' => $payment->amount_santim / 100, 'currency' => 'ETB', 'reference' => 'APxyz', 'mode' => 'test', 'method' => 'telebirr'];
    }

    public function test_the_owner_pays_and_the_plan_starts_only_after_chapa_confirms(): void
    {
        $payment = $this->pay();
        $this->assertSame(['chapa', 'pending', 4_500_00], [$payment->provider, $payment->status, $payment->amount_santim]);

        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/initialize')
            && $r->hasHeader('Authorization', 'Bearer CHASECK_TEST-abc')
            && $r['amount'] === '4500.00' && $r['currency'] === 'ETB' && $r['tx_ref'] === $payment->provider_reference
            && $r['first_name'] === 'Kebede' && $r['last_name'] === 'Tadesse'
            && str_contains($r['return_url'], 'tx_ref='.$payment->provider_reference));

        // Back from checkout before paying: nothing happens.
        $this->get("/orgs/{$this->organization->id}/settings/billing/chapa/return?tx_ref={$payment->provider_reference}")->assertRedirect();
        $this->assertSame('pending', $payment->fresh()->status);
        $this->assertSame('free', PlanLimits::for($this->organization)->plan());

        // Paid: the return checks with Chapa, starts the plan and issues the invoice.
        $this->paidAtChapa($payment);
        $this->get("/orgs/{$this->organization->id}/settings/billing/chapa/return?tx_ref={$payment->provider_reference}")
            ->assertRedirect("/orgs/{$this->organization->id}/settings/billing")
            ->assertSessionHas('status', fn ($s) => str_contains($s, 'Team plan is active'));
        $this->assertSame('succeeded', $payment->fresh()->status);
        $this->assertSame('team', PlanLimits::for($this->organization)->plan());
        $this->assertSame(1, $payment->fresh()->invoice()->count());
        $this->assertSame('telebirr', $payment->fresh()->raw['method']);

        // The callback and webhook arriving afterwards change nothing.
        $this->getJson('/api/chapa/callback?trx_ref='.$payment->provider_reference.'&status=success')->assertOk();
        $this->assertSame(1, $payment->fresh()->invoice()->count());
    }

    public function test_a_payment_chapa_reports_with_another_amount_or_currency_is_not_applied(): void
    {
        foreach ([['amount' => 1], ['currency' => 'USD'], ['tx_ref' => 'someone-else'], ['status' => 'pending']] as $wrong) {
            $payment = $this->pay();
            $this->paidAtChapa($payment, $wrong);

            $this->getJson('/api/chapa/callback?trx_ref='.$payment->provider_reference)->assertOk();

            $this->assertSame('pending', $payment->fresh()->status, json_encode($wrong));
            $this->assertSame('free', PlanLimits::for($this->organization)->plan());
        }
    }

    public function test_the_webhook_must_be_signed_and_is_still_checked_with_chapa(): void
    {
        $payment = $this->pay('business', 1);
        $this->paidAtChapa($payment);
        $body = json_encode(['event' => 'charge.success', 'tx_ref' => $payment->provider_reference, 'status' => 'success', 'amount' => '4500.00', 'currency' => 'ETB']);

        // Unsigned, or signed with the wrong secret: refused.
        $this->call('POST', '/api/chapa/webhook', [], [], [], ['CONTENT_TYPE' => 'application/json'], $body)->assertStatus(401);
        $this->call('POST', '/api/chapa/webhook', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_CHAPA_SIGNATURE' => hash_hmac('sha256', $body, 'wrong')], $body)->assertStatus(401);
        $this->assertSame('pending', $payment->fresh()->status);

        // Signed: the plan starts (after the verify call).
        $this->call('POST', '/api/chapa/webhook', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_CHAPA_SIGNATURE' => hash_hmac('sha256', $body, 'hook-secret')], $body)->assertOk();
        $this->assertSame('succeeded', $payment->fresh()->status);
        $this->assertSame('business', PlanLimits::for($this->organization)->plan());

        // The other header form (the secret signed with itself) is accepted too, and a repeat changes nothing.
        $this->call('POST', '/api/chapa/webhook', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_CHAPA_SIGNATURE' => hash_hmac('sha256', 'hook-secret', 'hook-secret')], $body)->assertOk();
        $this->assertSame(1, $payment->fresh()->invoice()->count());
        Http::assertSent(fn ($r) => str_contains($r->url(), '/transaction/verify/'.$payment->provider_reference));
    }

    public function test_only_the_owner_pays_and_without_a_key_the_button_is_not_there(): void
    {
        $admin = $this->addMember($this->organization, User::factory()->create(), Role::Admin);
        $this->actingAs($admin)->post("/orgs/{$this->organization->id}/settings/billing/chapa", ['plan' => 'team', 'months' => 1])->assertForbidden();

        $this->actingAs($this->owner)->get("/orgs/{$this->organization->id}/settings/billing")->assertSee('Pay with Chapa')->assertSee('Chapa is in test mode');

        config(['services.chapa.secret_key' => null]);
        $this->get("/orgs/{$this->organization->id}/settings/billing")->assertDontSee('Pay with Chapa');
        $this->post("/orgs/{$this->organization->id}/settings/billing/chapa", ['plan' => 'team', 'months' => 1])->assertNotFound();
        $this->assertSame(0, Payment::count());
    }
}
