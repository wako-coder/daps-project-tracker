<?php

namespace App\Jobs;

use App\Models\WebhookDelivery;
use App\Support\Integrations\Webhooks;
use App\Support\Tenant;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Sends one webhook delivery. Retried with growing waits; after the last try
 * the delivery is marked failed. Runs outside any request, so it sets the
 * tenant itself from the ids it was given.
 */
class DeliverWebhook implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 4;

    public int $timeout = 30;

    public function __construct(public int $organizationId, public int $deliveryId) {}

    /** @return list<int> seconds to wait before each retry */
    public function backoff(): array
    {
        return [60, 300, 1800];
    }

    public function handle(): void
    {
        Tenant::run($this->organizationId, function () {
            $delivery = WebhookDelivery::with('endpoint')->find($this->deliveryId);

            if ($delivery === null || $delivery->status === 'delivered' || $delivery->endpoint === null || ! $delivery->endpoint->active) {
                return;
            }

            $delivery->increment('attempts');
            $url = $delivery->endpoint->url;

            // Checked again at sending time: the address may point somewhere else now.
            if (! Webhooks::isSafeUrl($url)) {
                $delivery->forceFill(['status' => 'failed', 'error' => 'The address is not a public https address.'])->save();

                return;
            }

            // A chat channel (Slack, Teams) gets a readable message; other systems get the signed payload.
            $body = json_encode($delivery->endpoint->format === 'json' ? $delivery->payload : ['text' => Webhooks::message($delivery->payload)], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            $timestamp = now()->timestamp;

            try {
                $response = Http::timeout(10)->withoutRedirecting()->withHeaders([
                    'Content-Type' => 'application/json',
                    'User-Agent' => 'ProjectTracker-Webhooks/1',
                    'X-Tracker-Event' => $delivery->event,
                    'X-Tracker-Delivery' => $delivery->event_id,
                    'X-Tracker-Signature' => Webhooks::signature($delivery->endpoint->secret, $timestamp, $body),
                ])->withBody($body, 'application/json')->post($url);
            } catch (Throwable $exception) {
                $this->retryOrFail($delivery, null, class_basename($exception));

                return;
            }

            if ($response->successful()) {
                $delivery->forceFill(['status' => 'delivered', 'response_status' => $response->status(), 'error' => null, 'delivered_at' => now()])->save();

                return;
            }

            $this->retryOrFail($delivery, $response->status(), 'The receiver answered '.$response->status().'.');
        });
    }

    private function retryOrFail(WebhookDelivery $delivery, ?int $status, string $error): void
    {
        $last = $this->attempts() >= $this->tries;
        $delivery->forceFill(['status' => $last ? 'failed' : 'pending', 'response_status' => $status, 'error' => $error])->save();

        if (! $last) {
            $this->release($this->backoff()[$this->attempts() - 1] ?? 1800);
        }
    }
}
