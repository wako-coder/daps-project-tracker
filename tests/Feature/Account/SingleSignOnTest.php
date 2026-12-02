<?php

namespace Tests\Feature\Account;

use App\Enums\Role;
use App\Models\Organization;
use App\Models\SsoConnection;
use App\Models\SsoDomain;
use App\Models\User;
use App\Support\Auth\SingleSignOn;
use App\Support\Integrations\Webhooks;
use App\Support\Tenant;
use Firebase\JWT\JWT;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Signing in through an organization's own identity provider (OpenID Connect). */
class SingleSignOnTest extends TestCase
{
    use RefreshDatabase;

    private const ISSUER = 'https://idp.gondar.example';

    private Organization $organization;

    private User $owner;

    /** @var array{private: string, n: string, e: string} */
    private array $key;

    /** @var array<string, mixed> claims the fake provider puts in its next ID token */
    private array $claims = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->organization = $this->onPlan(Organization::factory()->create(['name' => 'Gondar Builders']), 'business');
        $this->owner = $this->addMember($this->organization, User::factory()->create(['email' => 'owner@gondar.et']), Role::Owner);

        Webhooks::resolveHostsUsing(fn () => ['52.0.0.1']);
        SingleSignOn::resolveTxtUsing(fn (string $domain) => $domain === 'gondar.et' ? ['v=spf1 -all', SsoDomain::first()?->record()] : []);
        Cache::flush();

        // The fake provider's signing key, made fresh for each test (nothing key-shaped is kept in the repository).
        $private = self::newPrivateKey();
        $details = openssl_pkey_get_details(openssl_pkey_get_private($private))['rsa'];
        $b64 = fn (string $bin) => rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
        $this->key = ['private' => $private, 'n' => $b64($details['n']), 'e' => $b64($details['e'])];

        Http::fake([
            self::ISSUER.'/.well-known/openid-configuration' => Http::response([
                'issuer' => self::ISSUER,
                'authorization_endpoint' => self::ISSUER.'/authorize',
                'token_endpoint' => self::ISSUER.'/token',
                'jwks_uri' => self::ISSUER.'/jwks',
            ]),
            self::ISSUER.'/jwks' => Http::response(['keys' => [['kty' => 'RSA', 'kid' => 'k1', 'use' => 'sig', 'alg' => 'RS256', 'n' => $this->key['n'], 'e' => $this->key['e']]]]),
            self::ISSUER.'/token' => fn () => Http::response(['id_token' => JWT::encode($this->claims, $this->key['private'], 'RS256', 'k1'), 'token_type' => 'Bearer']),
        ]);
    }

    /** A new 2048-bit RSA private key in PEM form. */
    private static function newPrivateKey(): string
    {
        $options = ['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA];
        $key = openssl_pkey_new($options);

        // PHP on Windows often has no default OpenSSL configuration; use one that ships with PHP or Git.
        if ($key === false) {
            foreach ([getenv('OPENSSL_CONF'), dirname(PHP_BINARY).'/extras/ssl/openssl.cnf', 'C:/Program Files/Git/usr/ssl/openssl.cnf'] as $config) {
                if ($config && is_file($config) && ($key = openssl_pkey_new($options + ['config' => $config])) !== false) {
                    break;
                }
            }
        }

        if ($key === false || ! openssl_pkey_export($key, $pem, null, isset($config) && $config ? ['config' => $config] : [])) {
            self::markTestSkipped('This PHP cannot make RSA keys (no OpenSSL configuration found).');
        }

        return $pem;
    }

    protected function tearDown(): void
    {
        Webhooks::resolveHostsUsing(null);
        SingleSignOn::resolveTxtUsing(null);
        parent::tearDown();
    }

    private function setUpSso(bool $enforce = false): void
    {
        $this->actingAs($this->owner);
        $this->post("/orgs/{$this->organization->id}/settings/sso/domains", ['domain' => 'gondar.et'])->assertSessionHasNoErrors();
        $this->post("/orgs/{$this->organization->id}/settings/sso/domains/".SsoDomain::firstOrFail()->id.'/verify')->assertSessionHasNoErrors();
        $this->put("/orgs/{$this->organization->id}/settings/sso", ['issuer' => self::ISSUER, 'client_id' => 'tracker-app', 'client_secret' => 'shh', 'default_role' => 'member', 'active' => 1, 'enforce' => $enforce ? 1 : 0])->assertSessionHasNoErrors();
        auth()->logout();
        $this->flushSession();
    }

    /** Start at our page, come back from the provider with the given claims. */
    private function signIn(string $email, array $claims = []): TestResponse
    {
        // Many attempts in one test: start each with a fresh sign-in rate limit.
        Cache::flush();
        $redirect = $this->post('/sso', ['email' => $email])->assertRedirect()->headers->get('Location');
        $this->assertStringStartsWith(self::ISSUER.'/authorize?', $redirect);
        parse_str(parse_url($redirect, PHP_URL_QUERY), $query);
        $this->assertSame(['tracker-app', 'S256', $email], [$query['client_id'], $query['code_challenge_method'], $query['login_hint']]);

        $this->claims = $claims + ['iss' => self::ISSUER, 'aud' => 'tracker-app', 'sub' => 'abc', 'email' => $email, 'email_verified' => true, 'name' => 'Almaz Bekele', 'nonce' => $query['nonce'], 'iat' => time(), 'exp' => time() + 300];

        return $this->get('/sso/callback?'.http_build_query(['code' => 'code-1', 'state' => $query['state']]));
    }

    public function test_a_new_person_of_a_verified_domain_signs_in_and_joins_the_organization(): void
    {
        $this->setUpSso();

        $this->signIn('almaz@gondar.et')->assertRedirect("/orgs/{$this->organization->id}");

        $almaz = User::where('email', 'almaz@gondar.et')->firstOrFail();
        $this->assertAuthenticatedAs($almaz);
        $this->assertSame(Role::Member, $almaz->roleIn($this->organization));
        $this->assertNotNull($almaz->email_verified_at);
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/token') && $request['client_secret'] === 'shh' && strlen($request['code_verifier']) === 64);
    }

    public function test_tokens_that_do_not_check_out_are_refused(): void
    {
        $this->setUpSso();

        $cases = [
            'another domain' => ['email' => 'mallory@evil.example'],
            'wrong audience' => ['aud' => 'someone-else'],
            'wrong issuer' => ['iss' => 'https://evil.example'],
            'wrong nonce' => ['nonce' => 'replayed'],
            'expired' => ['exp' => time() - 3600],
            'unverified email' => ['email_verified' => false],
        ];

        foreach ($cases as $case => $claims) {
            $this->signIn('almaz@gondar.et', $claims)->assertRedirect('/sso');
            $this->assertGuest();
            $this->assertNull(User::where('email', 'almaz@gondar.et')->first(), $case);
        }

        // A token signed by another key.
        $redirect = $this->post('/sso', ['email' => 'almaz@gondar.et'])->headers->get('Location');
        parse_str(parse_url($redirect, PHP_URL_QUERY), $query);
        $this->key['private'] = self::newPrivateKey();
        $this->claims = ['iss' => self::ISSUER, 'aud' => 'tracker-app', 'email' => 'almaz@gondar.et', 'nonce' => $query['nonce'], 'exp' => time() + 300];
        $this->get('/sso/callback?'.http_build_query(['code' => 'c', 'state' => $query['state']]))->assertRedirect('/sso');
        $this->assertGuest();

        // A state that was not ours.
        $this->post('/sso', ['email' => 'almaz@gondar.et']);
        $this->get('/sso/callback?code=c&state=forged')->assertRedirect('/sso');
        $this->assertGuest();
    }

    public function test_domains_must_be_proven_public_mail_cannot_be_claimed_and_one_owner_per_domain(): void
    {
        $this->actingAs($this->owner);
        $this->post("/orgs/{$this->organization->id}/settings/sso/domains", ['domain' => 'gmail.com'])->assertSessionHasErrors('domain');

        $this->post("/orgs/{$this->organization->id}/settings/sso/domains", ['domain' => 'other.et'])->assertSessionHasNoErrors();
        $this->post("/orgs/{$this->organization->id}/settings/sso/domains/".SsoDomain::firstOrFail()->id.'/verify')->assertSessionHasErrors('domain');
        $this->put("/orgs/{$this->organization->id}/settings/sso", ['issuer' => self::ISSUER, 'client_id' => 'tracker-app', 'client_secret' => 'shh', 'default_role' => 'member', 'active' => 1])->assertSessionHasNoErrors();
        auth()->logout();

        // Not proven: no SSO for that domain.
        $this->post('/sso', ['email' => 'someone@other.et'])->assertSessionHasErrors('email');

        // Another organization cannot take over a domain someone else proved.
        $this->setUpSsoOnlyDomain();
        $rival = $this->onPlan(Organization::factory()->create(), 'business');
        $rivalOwner = $this->addMember($rival, User::factory()->create(), Role::Owner);
        $this->actingAs($rivalOwner)->post("/orgs/{$rival->id}/settings/sso/domains", ['domain' => 'gondar.et'])->assertSessionHasNoErrors();
        $rivalDomain = Tenant::run($rival, fn () => SsoDomain::firstOrFail());
        SingleSignOn::resolveTxtUsing(fn () => [$rivalDomain->record()]);
        $this->post("/orgs/{$rival->id}/settings/sso/domains/{$rivalDomain->id}/verify")->assertSessionHasErrors('domain');
    }

    private function setUpSsoOnlyDomain(): void
    {
        $this->actingAs($this->owner)->post("/orgs/{$this->organization->id}/settings/sso/domains", ['domain' => 'gondar.et']);
        $domain = SsoDomain::where('domain', 'gondar.et')->firstOrFail();
        SingleSignOn::resolveTxtUsing(fn () => [$domain->record()]);
        $this->post("/orgs/{$this->organization->id}/settings/sso/domains/{$domain->id}/verify")->assertSessionHasNoErrors();
    }

    public function test_required_sso_closes_password_sign_in_except_for_the_owner(): void
    {
        $member = $this->addMember($this->organization, User::factory()->create(['email' => 'dawit@gondar.et', 'password' => bcrypt('Secret-Pass-2026')]));
        $this->owner->forceFill(['password' => bcrypt('Owner-Pass-2026')])->save();
        $this->setUpSso(enforce: true);

        $this->post('/login', ['email' => 'dawit@gondar.et', 'password' => 'Secret-Pass-2026'])->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->post('/login', ['email' => 'owner@gondar.et', 'password' => 'Owner-Pass-2026']);
        $this->assertAuthenticatedAs($this->owner);
    }

    public function test_only_the_owner_on_business_sets_it_up(): void
    {
        $admin = $this->addMember($this->organization, User::factory()->create(), Role::Admin);
        $this->actingAs($admin)->get("/orgs/{$this->organization->id}/settings/sso")->assertForbidden();

        $this->onPlan($this->organization, 'team');
        $this->actingAs($this->owner)->get("/orgs/{$this->organization->id}/settings/sso")->assertForbidden()->assertSee('Single sign-on is part of the Business plan.');

        $this->onPlan($this->organization, 'business');
        $this->get("/orgs/{$this->organization->id}/settings/sso")->assertOk()->assertSee(route('sso.callback'));
        $this->assertSame(0, SsoConnection::count());
    }
}
