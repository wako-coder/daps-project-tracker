<?php

namespace App\Support\Auth;

use App\Models\Organization;
use App\Models\SsoConnection;
use App\Models\SsoDomain;
use App\Models\User;
use App\Support\Audit;
use App\Support\Billing\PlanLimits;
use App\Support\Integrations\Webhooks;
use App\Support\Tenant;
use Closure;
use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Single sign-on with OpenID Connect (authorization code flow with PKCE).
 *
 * The rules that keep it safe:
 *  - An organization signs people in only for email domains it has proven
 *    with a DNS TXT record; a domain is proven by one organization at most,
 *    and public mail services can never be claimed.
 *  - The email in the provider's signed ID token must be in one of those
 *    domains. The token's signature, issuer, audience, expiry and nonce are
 *    all checked.
 *  - The provider's addresses must be public https addresses (no requests
 *    into our own network).
 */
class SingleSignOn
{
    /** Mail services anyone can sign up to: their domains prove nothing. */
    public const PUBLIC_DOMAINS = ['gmail.com', 'googlemail.com', 'yahoo.com', 'ymail.com', 'outlook.com', 'hotmail.com', 'live.com', 'msn.com',
        'icloud.com', 'me.com', 'aol.com', 'proton.me', 'protonmail.com', 'gmx.com', 'gmx.net', 'mail.com', 'yandex.com', 'yandex.ru',
        'zoho.com', 'ethionet.et', 'qq.com', '163.com'];

    private static ?Closure $txtResolver = null;

    /** Replace the DNS TXT lookup (tests). */
    public static function resolveTxtUsing(?Closure $resolver): void
    {
        self::$txtResolver = $resolver;
    }

    public static function domainOf(string $email): string
    {
        return Str::lower(Str::after(trim($email), '@'));
    }

    public static function isClaimable(string $domain): bool
    {
        return (bool) preg_match('/^(?=.{4,253}$)([a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/', $domain)
            && ! in_array($domain, self::PUBLIC_DOMAINS, true);
    }

    /** Look for the domain's TXT record; mark it proven when found. */
    public static function verify(SsoDomain $domain): bool
    {
        $records = self::$txtResolver
            ? (self::$txtResolver)($domain->domain)
            : array_column(@dns_get_record($domain->domain, DNS_TXT) ?: [], 'txt');

        if (! in_array($domain->record(), array_map('trim', $records), true)) {
            return false;
        }

        // Another organization may have proven it first: one owner per domain.
        $taken = Tenant::bypass(fn () => SsoDomain::where('domain', $domain->domain)->whereNotNull('verified_at')->whereKeyNot($domain->id)->exists());
        if ($taken) {
            return false;
        }

        $domain->forceFill(['verified_at' => now()])->save();
        Audit::record($domain->organization_id, 'sso.domain_verified', null, ['domain' => $domain->domain], $domain->domain);

        return true;
    }

    /** The organization that signs in people with this email, if any. */
    public static function connectionFor(string $email): ?SsoConnection
    {
        $domain = self::domainOf($email);
        if (! self::isClaimable($domain)) {
            return null;
        }

        $connection = Tenant::bypass(function () use ($domain) {
            $owner = SsoDomain::where('domain', $domain)->whereNotNull('verified_at')->value('organization_id');

            return $owner === null ? null : SsoConnection::where('organization_id', $owner)->where('active', true)->first();
        });

        if ($connection === null) {
            return null;
        }

        $organization = Tenant::bypass(fn () => Organization::find($connection->organization_id));

        return $organization !== null && ! $organization->isSuspended()
            && Tenant::run($organization, fn () => PlanLimits::for($organization)->allows('sso')) ? $connection : null;
    }

    /**
     * Where to send the person to sign in, and what to remember for the way back.
     *
     * @return array{url: string, state: array<string, mixed>}
     */
    public static function start(SsoConnection $connection, string $email, string $redirectUri): array
    {
        $config = self::discover($connection->issuer);
        $state = Str::random(40);
        $nonce = Str::random(40);
        $verifier = Str::random(64);

        $url = $config['authorization_endpoint'].(str_contains($config['authorization_endpoint'], '?') ? '&' : '?').http_build_query([
            'response_type' => 'code',
            'client_id' => $connection->client_id,
            'redirect_uri' => $redirectUri,
            'scope' => 'openid email profile',
            'state' => $state,
            'nonce' => $nonce,
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='),
            'code_challenge_method' => 'S256',
            'login_hint' => $email,
        ]);

        return ['url' => $url, 'state' => [
            'organization_id' => $connection->organization_id,
            'state' => $state,
            'nonce' => $nonce,
            'verifier' => $verifier,
            'started_at' => now()->timestamp,
        ]];
    }

    /**
     * Back from the provider: exchange the code, check the ID token, and
     * return the person (made on their first sign-in) with their membership.
     *
     * @param  array<string, mixed>  $saved  what start() asked to remember
     */
    public static function finish(array $saved, string $state, string $code, string $redirectUri): User
    {
        if (! hash_equals((string) ($saved['state'] ?? ''), $state) || now()->timestamp - (int) ($saved['started_at'] ?? 0) > 600) {
            throw new RuntimeException(__('The sign-in took too long or did not start here. Please try again.'));
        }

        $connection = Tenant::run((int) $saved['organization_id'], fn () => SsoConnection::where('active', true)->first());
        if ($connection === null) {
            throw new RuntimeException(__('Single sign-on is not set up for this organization any more.'));
        }

        $config = self::discover($connection->issuer);

        $response = Http::asForm()->acceptJson()->timeout(15)->withoutRedirecting()->post($config['token_endpoint'], [
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => $redirectUri,
            'client_id' => $connection->client_id,
            'client_secret' => $connection->client_secret,
            'code_verifier' => $saved['verifier'],
        ]);

        $idToken = $response->json('id_token');
        if (! $response->successful() || ! is_string($idToken)) {
            throw new RuntimeException(__('Your company\'s sign-in service did not accept the sign-in. Please try again.'));
        }

        $claims = self::verifyToken($idToken, $config, $connection, (string) $saved['nonce']);
        $email = Str::lower((string) ($claims['email'] ?? $claims['preferred_username'] ?? ''));

        $verifiedDomains = Tenant::run($connection->organization_id, fn () => SsoDomain::whereNotNull('verified_at')->pluck('domain')->all());
        if (! filter_var($email, FILTER_VALIDATE_EMAIL) || ($claims['email_verified'] ?? true) === false || ! in_array(self::domainOf($email), $verifiedDomains, true)) {
            throw new RuntimeException(__('This account is not one of your organization\'s email addresses.'));
        }

        return self::admit($connection, $email, (string) ($claims['name'] ?? Str::before($email, '@')));
    }

    /** Whether password sign-in is closed to this person (their organization enforces SSO, and they are not its owner). */
    public static function passwordClosedFor(User $user): bool
    {
        $connection = self::connectionFor($user->email);

        if ($connection === null || ! $connection->enforce) {
            return false;
        }

        $role = Tenant::bypass(fn () => DB::table('organization_user')->where('organization_id', $connection->organization_id)->where('user_id', $user->id)->value('role'));

        return $role !== 'owner';
    }

    /** @return array<string, mixed> the provider's settings */
    public static function discover(string $issuer): array
    {
        $issuer = rtrim($issuer, '/');

        return Cache::remember('oidc:'.sha1($issuer), 3600, function () use ($issuer) {
            self::ensureSafe($issuer);
            $config = Http::acceptJson()->timeout(10)->withoutRedirecting()->get($issuer.'/.well-known/openid-configuration')->throw()->json();

            foreach (['authorization_endpoint', 'token_endpoint', 'jwks_uri'] as $key) {
                if (! is_string($config[$key] ?? null)) {
                    throw new RuntimeException("The provider's settings have no {$key}.");
                }
                self::ensureSafe($config[$key]);
            }

            if (rtrim((string) ($config['issuer'] ?? ''), '/') !== $issuer) {
                throw new RuntimeException('The provider names a different issuer.');
            }

            return $config;
        });
    }

    /** @return array<string, mixed> the checked claims */
    private static function verifyToken(string $idToken, array $config, SsoConnection $connection, string $nonce): array
    {
        $jwks = Http::acceptJson()->timeout(10)->withoutRedirecting()->get($config['jwks_uri'])->throw()->json();

        try {
            JWT::$leeway = 60;
            $claims = (array) JWT::decode($idToken, JWK::parseKeySet($jwks, 'RS256'));
        } catch (Throwable $e) {
            throw new RuntimeException(__('The sign-in could not be checked. Please try again.'), 0, $e);
        }

        $audience = (array) ($claims['aud'] ?? []);

        if (rtrim((string) ($claims['iss'] ?? ''), '/') !== rtrim($config['issuer'], '/')
            || ! in_array($connection->client_id, $audience, true)
            || ! hash_equals($nonce, (string) ($claims['nonce'] ?? ''))) {
            throw new RuntimeException(__('The sign-in could not be checked. Please try again.'));
        }

        return $claims;
    }

    private static function admit(SsoConnection $connection, string $email, string $name): User
    {
        return DB::transaction(function () use ($connection, $email, $name) {
            $user = User::where('email', $email)->first();

            if ($user === null) {
                $user = User::forceCreate([
                    'name' => Str::limit($name, 255, ''),
                    'email' => $email,
                    // Never used: they sign in through their company.
                    'password' => Hash::make(Str::random(64)),
                    'email_verified_at' => now(),
                ]);
            } elseif ($user->email_verified_at === null) {
                $user->forceFill(['email_verified_at' => now()])->save();
            }

            Tenant::run($connection->organization_id, function () use ($connection, $user) {
                $organization = Organization::findOrFail($connection->organization_id);

                if ($user->roleIn($organization) === null) {
                    $organization->users()->attach($user->id, ['role' => $connection->default_role]);
                    Audit::record($organization, 'sso.member_joined', $user, ['role' => $connection->default_role], $user->email);
                }

                Audit::record($organization, 'sso.login', $user, [], $user->email);
            });

            return $user;
        });
    }

    private static function ensureSafe(string $url): void
    {
        if (! Webhooks::isSafeUrl($url)) {
            throw new RuntimeException('The provider address must be a public https address.');
        }
    }
}
