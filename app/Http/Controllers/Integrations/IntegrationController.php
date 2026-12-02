<?php

namespace App\Http\Controllers\Integrations;

use App\Http\Controllers\Controller;
use App\Jobs\DeliverWebhook;
use App\Models\ApiToken;
use App\Models\Organization;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use App\Support\Audit;
use App\Support\Billing\PlanLimits;
use App\Support\Integrations\Webhooks;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Access tokens and webhooks. Managers only (see routes/tenant/integrations.php). */
class IntegrationController extends Controller
{
    public function show(Organization $organization): View
    {
        return view('integrations.show', [
            'organization' => $organization,
            'allowed' => PlanLimits::for($organization)->allows('api'),
            'tokens' => ApiToken::where('organization_id', $organization->id)->with('creator:id,name')->latest('id')->get(),
            'endpoints' => WebhookEndpoint::where('organization_id', $organization->id)->latest('id')->get(),
            'deliveries' => WebhookDelivery::where('organization_id', $organization->id)->with('endpoint:id,url')->latest('id')->limit(20)->get(),
            'events' => Webhooks::EVENTS,
        ]);
    }

    public function storeToken(Request $request, Organization $organization): RedirectResponse
    {
        PlanLimits::for($organization)->ensureAllows('api', 'name');

        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'ability' => ['required', Rule::in(['read', 'write'])],
            'expires_in_days' => ['nullable', Rule::in(['30', '90', '365'])],
        ]);

        $plain = ApiToken::generate();

        $token = ApiToken::forceCreate([
            'organization_id' => $organization->id,
            'name' => $data['name'],
            'prefix' => substr($plain, 0, 10),
            'token_hash' => ApiToken::hash($plain),
            'ability' => $data['ability'],
            'created_by' => $request->user()->id,
            'expires_at' => isset($data['expires_in_days']) ? now()->addDays((int) $data['expires_in_days']) : null,
        ]);

        Audit::record($organization, 'api_token.created', $token, ['ability' => $token->ability], $token->name);

        // The only time the token itself is ever shown.
        return back()->with('status', __('Access token created. Copy it now: it will not be shown again.'))->with('new_secret', $plain);
    }

    public function revokeToken(Organization $organization, int $tokenId): RedirectResponse
    {
        $token = ApiToken::where('organization_id', $organization->id)->findOrFail($tokenId);
        $token->forceFill(['revoked_at' => now()])->save();
        Audit::record($organization, 'api_token.revoked', $token, [], $token->name);

        return back()->with('status', __('Access token revoked.'));
    }

    public function storeWebhook(Request $request, Organization $organization): RedirectResponse
    {
        PlanLimits::for($organization)->ensureAllows('api', 'url');

        $data = $request->validate([
            'url' => ['required', 'url:https', 'max:500'],
            'events' => ['required', 'array', 'min:1'],
            'events.*' => [Rule::in(Webhooks::EVENTS)],
            'format' => ['sometimes', Rule::in(['json', 'slack', 'teams'])],
        ]);

        if (! Webhooks::isSafeUrl($data['url'])) {
            throw ValidationException::withMessages(['url' => __('Use a public https address. Addresses on this network or this computer are not allowed.')]);
        }

        $secret = 'whsec_'.Str::random(40);

        $endpoint = WebhookEndpoint::forceCreate([
            'organization_id' => $organization->id,
            'url' => $data['url'],
            'secret' => $secret,
            'events' => array_values(array_unique($data['events'])),
            'active' => true,
            'format' => $data['format'] ?? 'json',
            'created_by' => $request->user()->id,
        ]);

        Audit::record($organization, 'webhook.created', $endpoint, ['events' => $endpoint->events], $endpoint->url);

        return back()->with('status', __('Webhook added. Copy its signing secret now: it will not be shown again.'))->with('new_secret', $secret);
    }

    public function toggleWebhook(Organization $organization, int $endpointId): RedirectResponse
    {
        $endpoint = WebhookEndpoint::where('organization_id', $organization->id)->findOrFail($endpointId);
        $endpoint->forceFill(['active' => ! $endpoint->active])->save();
        Audit::record($organization, $endpoint->active ? 'webhook.enabled' : 'webhook.disabled', $endpoint, [], $endpoint->url);

        return back()->with('status', $endpoint->active ? __('Webhook switched on.') : __('Webhook switched off.'));
    }

    public function destroyWebhook(Organization $organization, int $endpointId): RedirectResponse
    {
        $endpoint = WebhookEndpoint::where('organization_id', $organization->id)->findOrFail($endpointId);
        Audit::record($organization, 'webhook.deleted', $endpoint, [], $endpoint->url);
        $endpoint->delete();

        return back()->with('status', __('Webhook deleted.'));
    }

    /** Send a "ping" so the receiver can check it gets and verifies our deliveries. */
    public function pingWebhook(Organization $organization, int $endpointId): RedirectResponse
    {
        $endpoint = WebhookEndpoint::where('organization_id', $organization->id)->findOrFail($endpointId);
        $id = (string) Str::uuid();

        $delivery = WebhookDelivery::forceCreate([
            'organization_id' => $organization->id,
            'webhook_endpoint_id' => $endpoint->id,
            'event_id' => $id,
            'event' => 'ping',
            'payload' => ['id' => $id, 'event' => 'ping', 'occurred_at' => now()->toIso8601String(), 'organization_id' => $organization->id, 'data' => null],
            'status' => 'pending',
        ]);

        DeliverWebhook::dispatch($organization->id, $delivery->id);

        return back()->with('status', __('Test message sent. Its result appears under Recent deliveries.'));
    }
}
