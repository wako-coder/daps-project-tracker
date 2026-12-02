<?php

namespace App\Http\Middleware;

use App\Models\ApiToken;
use App\Models\Organization;
use App\Support\Billing\PlanLimits;
use App\Support\Tenant;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lets a request into /api/v1 with an organization's access token.
 *
 * The token decides the organization: there is no organization in the URL,
 * and nothing in the request can point at another one. Everything after this
 * runs with that organization as the tenant, so row-level security applies.
 */
class AuthenticateApiToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $plain = (string) $request->bearerToken();

        if (! str_starts_with($plain, ApiToken::PREFIX)) {
            return $this->deny(401, 'Send an access token as "Authorization: Bearer pt_...".');
        }

        // The one lookup that must search every organization: the token itself says which one it is.
        $token = Tenant::bypass(fn () => ApiToken::where('token_hash', ApiToken::hash($plain))->first());

        if ($token === null || ! $token->isUsable()) {
            return $this->deny(401, 'This access token is not valid, has been revoked, or has expired.');
        }

        $organization = Organization::find($token->organization_id);

        if ($organization === null || $organization->isSuspended()) {
            return $this->deny(403, 'This organization is not available.');
        }

        return Tenant::scoped($organization->getKey(), null, function () use ($request, $next, $token, $organization) {
            if (! PlanLimits::for($organization)->allows('api')) {
                return $this->deny(403, 'The API is not part of this organization\'s plan.');
            }

            if (! $request->isMethodSafe() && ! $token->canWrite()) {
                return $this->deny(403, 'This access token can only read.');
            }

            // Recorded at most once a minute, so busy integrations do not write on every call.
            if ($token->last_used_at === null || $token->last_used_at->lt(now()->subMinute())) {
                $token->forceFill(['last_used_at' => now()])->saveQuietly();
            }

            $request->attributes->set('api_token', $token);
            $request->attributes->set('organization', $organization);

            return $next($request);
        });
    }

    private function deny(int $status, string $message): Response
    {
        return response()->json(['message' => $message], $status);
    }
}
