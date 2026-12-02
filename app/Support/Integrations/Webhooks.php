<?php

namespace App\Support\Integrations;

use App\Jobs\DeliverWebhook;
use App\Models\AuditEvent;
use App\Models\Organization;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Turns entries of the audit log into webhook deliveries.
 *
 * Every change worth telling another system about is already written to the
 * audit log, so webhooks are fed from there: one place, and the payload says
 * exactly what the log says.
 */
final class Webhooks
{
    /** The events an endpoint can subscribe to. */
    public const EVENTS = [
        'project.created', 'project.updated', 'project.deleted',
        'task.created', 'task.updated', 'task.deleted',
        'expense.submitted', 'expense.approved', 'expense.rejected', 'expense.paid', 'expense.corrected',
        'budget.revised',
        'member.added', 'member.removed',
    ];

    /** Queue a delivery to every endpoint of the organization that wants this event. */
    public static function dispatch(AuditEvent $event): void
    {
        if (! in_array($event->action, self::EVENTS, true)) {
            return;
        }

        $endpoints = WebhookEndpoint::where('organization_id', $event->organization_id)->where('active', true)->get()
            ->filter(fn (WebhookEndpoint $endpoint) => $endpoint->wants($event->action));

        if ($endpoints->isEmpty()) {
            return;
        }

        $payload = self::payload($event);

        foreach ($endpoints as $endpoint) {
            $delivery = WebhookDelivery::forceCreate([
                'organization_id' => $event->organization_id,
                'webhook_endpoint_id' => $endpoint->getKey(),
                'event_id' => $payload['id'],
                'event' => $event->action,
                'payload' => $payload,
                'status' => 'pending',
            ]);

            // Sent once the change itself is saved, never for a change that is rolled back.
            DB::afterCommit(fn () => DeliverWebhook::dispatch($delivery->organization_id, $delivery->getKey()));
        }
    }

    /** @return array<string, mixed> */
    public static function payload(AuditEvent $event): array
    {
        return [
            'id' => (string) Str::uuid(),
            'event' => $event->action,
            'occurred_at' => $event->created_at?->toIso8601String() ?? now()->toIso8601String(),
            'organization_id' => $event->organization_id,
            'data' => [
                'subject_type' => $event->subject_type,
                'subject_id' => $event->subject_id,
                'label' => $event->subject_label,
                'project_id' => $event->project_id,
                'changes' => $event->changes,
            ],
        ];
    }

    /**
     * A one-line message for a chat channel, e.g.
     * "Gondar Builders · task.updated · Pour slab (status: todo → done)".
     *
     * @param  array<string, mixed>  $payload
     */
    public static function message(array $payload): string
    {
        $data = $payload['data'] ?? [];
        $changes = collect($data['changes'] ?? [])
            ->except(['via_api_token', 'via_automation'])
            ->map(fn ($value, $field) => is_array($value) && array_is_list($value) && count($value) === 2
                ? "{$field}: ".($value[0] ?? '—').' → '.($value[1] ?? '—')
                : "{$field}: ".(is_scalar($value) ? $value : json_encode($value)))
            ->take(5)->implode(', ');

        $organization = Organization::find($payload['organization_id'] ?? 0)?->name;
        $link = isset($data['project_id']) ? ' '.url("/orgs/{$payload['organization_id']}/projects/{$data['project_id']}") : '';

        return trim(implode(' · ', array_filter([$organization, $payload['event'] ?? null, $data['label'] ?? null])).($changes !== '' ? " ({$changes})" : '').$link);
    }

    /** The signature header value: HMAC-SHA256 of "timestamp.body" with the endpoint's secret. */
    public static function signature(string $secret, int $timestamp, string $body): string
    {
        return 't='.$timestamp.',v1='.hash_hmac('sha256', $timestamp.'.'.$body, $secret);
    }

    /**
     * Whether a URL may be called: https only, and its host must not resolve
     * to this machine or a private network (so a webhook cannot be used to
     * reach our own internal services).
     */
    public static function isSafeUrl(string $url): bool
    {
        $parts = parse_url($url);

        if (($parts['scheme'] ?? null) !== 'https' || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }

        $host = trim($parts['host'], '[]');
        $addresses = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : (self::$resolver ?? self::lookUp(...))($host);

        if ($addresses === []) {
            return false;
        }

        foreach ($addresses as $address) {
            if (! filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                return false;
            }
        }

        return true;
    }

    /** @var (\Closure(string): list<string>)|null replaces the DNS lookup in tests */
    private static ?\Closure $resolver = null;

    /** @param  (\Closure(string): list<string>)|null  $resolver */
    public static function resolveHostsUsing(?\Closure $resolver): void
    {
        self::$resolver = $resolver;
    }

    /** @return list<string> the addresses a host name points to */
    private static function lookUp(string $host): array
    {
        return array_merge(
            array_column(@dns_get_record($host, DNS_A) ?: [], 'ip'),
            array_column(@dns_get_record($host, DNS_AAAA) ?: [], 'ipv6'),
        );
    }
}
