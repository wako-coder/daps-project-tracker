<?php

namespace Tests\Feature\Account;

use App\Models\Organization;
use App\Models\User;
use App\Support\Demo\DemoAccount;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** "Try the demo": a shared, filled-in company that anyone can open. */
class DemoTest extends TestCase
{
    use RefreshDatabase;

    private function company(): Organization
    {
        return Tenant::bypass(fn () => Organization::where('name', DemoAccount::ORGANIZATION)->sole());
    }

    public function test_the_demo_is_off_unless_switched_on(): void
    {
        config(['tracker.demo' => false]);

        $this->get('/login')->assertOk()->assertDontSee('Try the demo');
        $this->get('/')->assertOk()->assertDontSee('Try the demo');
        $this->post('/demo')->assertNotFound();
        $this->assertGuest();
    }

    public function test_a_visitor_opens_a_filled_in_company_without_an_account(): void
    {
        config(['tracker.demo' => true]);
        $this->get('/login')->assertSee('Try the demo');

        $response = $this->post('/demo');
        $company = $this->company();

        $response->assertRedirect("/orgs/{$company->id}/dashboard");
        $this->assertAuthenticatedAs(User::where('email', 'selam@demo.invalid')->sole());
        $this->get("/orgs/{$company->id}/dashboard")->assertOk()->assertSee('Bole Mixed-Use Building')->assertSee('ETB 12,500,000.00');

        // The next visitor shares the same company...
        $this->post('/logout');
        $this->post('/demo');
        $this->assertSame($company->id, $this->company()->id);

        // ...until it is a day old, when it is made afresh.
        Tenant::bypass(fn () => $company->forceFill(['created_at' => now()->subDays(2)])->save());
        $this->post('/logout');
        $this->post('/demo');
        $this->assertNotSame($company->id, $this->company()->id);
        $this->assertSame(1, Tenant::bypass(fn () => Organization::where('name', DemoAccount::ORGANIZATION)->count()));
    }

    public function test_the_demo_can_change_work_but_not_reach_outside_or_change_the_account(): void
    {
        config(['tracker.demo' => true]);
        $this->post('/demo');
        $company = $this->company();
        $project = Tenant::bypass(fn () => $company->projects()->sole());

        // Work can be tried.
        $this->post("/orgs/{$company->id}/projects/{$project->id}/tasks", ['title' => 'Try it out', 'estimated_cost' => '10', 'status' => 'todo', 'priority' => 'low'])
            ->assertSessionHasNoErrors();

        // Inviting people, paying, and changing the account are refused.
        $this->from("/orgs/{$company->id}")->post("/orgs/{$company->id}/members", ['email' => 'someone@example.com', 'role' => 'member'])
            ->assertRedirect("/orgs/{$company->id}")->assertSessionHasErrors('demo');
        $this->post("/orgs/{$company->id}/settings/billing/chapa", ['plan' => 'team', 'months' => 1])->assertSessionHasErrors('demo');
        $this->put('/user/password', ['current_password' => 'x', 'password' => 'new-password-123', 'password_confirmation' => 'new-password-123'])->assertSessionHasErrors('demo');
        $this->delete('/profile', ['password' => 'x'])->assertSessionHasErrors('demo');
        $this->assertAuthenticated();

        // Somebody else's account is not limited.
        $this->post('/logout');
        $real = User::factory()->create();
        $this->actingAs($real)->post('/orgs', ['name' => 'Real Company'])->assertSessionHasNoErrors();
    }

    public function test_nothing_is_ever_emailed_to_the_demo_people(): void
    {
        config(['mail.default' => 'array']);

        Mail::raw('Hello', fn ($message) => $message->to('selam@demo.invalid'));
        Mail::raw('Hello', fn ($message) => $message->to('someone@example.com'));

        $sent = app('mailer')->getSymfonyTransport()->messages();
        $this->assertCount(1, $sent);
        $this->assertSame('someone@example.com', $sent->first()->getEnvelope()->getRecipients()[0]->getAddress());
    }

    public function test_the_demo_can_pay_with_chapa_only_in_test_mode_and_sends_no_email_address(): void
    {
        config(['tracker.demo' => true, 'services.chapa' => ['secret_key' => 'CHASECK_TEST-abc', 'webhook_secret' => 'x']]);
        \Illuminate\Support\Facades\Http::fake(['api.chapa.co/*' => \Illuminate\Support\Facades\Http::response(['status' => 'success', 'data' => ['checkout_url' => 'https://checkout.chapa.co/checkout/payment/demo']])]);
        $this->post('/demo');
        $company = $this->company();

        $this->post("/orgs/{$company->id}/settings/billing/chapa", ['plan' => 'business', 'months' => 1])
            ->assertRedirect('https://checkout.chapa.co/checkout/payment/demo');
        \Illuminate\Support\Facades\Http::assertSent(fn ($request) => ! array_key_exists('email', $request->data()) && $request['first_name'] === 'Selam');

        // With a live key, the demo cannot pay.
        config(['services.chapa.secret_key' => 'CHASECK-live']);
        $this->post("/orgs/{$company->id}/settings/billing/chapa", ['plan' => 'business', 'months' => 1])->assertSessionHasErrors('demo');
    }
}
