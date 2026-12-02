<?php

namespace App\Support\Billing;

use App\Models\Organization;
use App\Models\Payment;
use App\Models\User;
use App\Support\Demo\DemoAccount;
use App\Support\Tenant;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Paying by Chapa (telebirr, CBE Birr, M-Pesa, cards) through its hosted checkout.
 *
 * A plan is never started on what the browser, the callback or the webhook
 * says: every one of them only names the payment, and settle() asks Chapa's
 * verify API and checks status, amount, currency and reference before
 * Billing::confirm(), which applies a payment at most once.
 *
 * Off unless CHAPA_SECRET_KEY is set. A test key (CHASECK_TEST-...) takes
 * test payments only.
 */
class Chapa
{
    private const API = 'https://api.chapa.co/v1';

    public static function enabled(): bool
    {
        return filled(config('services.chapa.secret_key'));
    }

    public static function testMode(): bool
    {
        return str_contains((string) config('services.chapa.secret_key'), '_TEST');
    }

    /** Ask Chapa for a checkout page for the payment; returns its address. */
    public static function checkout(Payment $payment, Organization $organization, User $payer): string
    {
        $name = trim((string) $payer->name);

        $request = [
            'amount' => number_format($payment->amount_santim / 100, 2, '.', ''),
            'currency' => 'ETB',
            'email' => $payer->email,
            'first_name' => Str::limit(Str::before($name, ' ') ?: $name, 50, ''),
            'last_name' => Str::limit(Str::after($name, ' ') !== $name ? Str::after($name, ' ') : '-', 50, ''),
            'tx_ref' => $payment->provider_reference,
            'callback_url' => route('chapa.callback'),
            'return_url' => route('billing.chapa.return', [$organization, 'tx_ref' => $payment->provider_reference]),
            'customization' => [
                'title' => 'Hojiko',
                // Letters, digits and spaces only: Chapa refuses some punctuation here.
                'description' => preg_replace('/[^A-Za-z0-9 ]/', '', ucfirst($payment->plan).' plan '.$payment->months.' months'),
            ],
            'meta' => ['hide_receipt' => false],
        ];

        // The demo's people have no real address (App\Support\Demo\DemoAccount); Chapa does not need one.
        if (DemoAccount::isDemo($payer)) {
            unset($request['email']);
        }

        $response = Http::withToken((string) config('services.chapa.secret_key'))
            ->acceptJson()->asJson()->timeout(20)
            ->post(self::API.'/transaction/initialize', $request);

        $url = $response->json('data.checkout_url');

        if (! $response->successful() || ! is_string($url) || ! str_starts_with($url, 'https://')) {
            Log::warning('Chapa did not start a checkout.', ['status' => $response->status(), 'message' => $response->json('message')]);

            throw new RuntimeException(__('Chapa could not start the payment. Please try again, or pay by bank transfer.'));
        }

        return $url;
    }

    /**
     * Ask Chapa whether the payment with this reference went through, and if
     * it did, start the plan. Safe to call any number of times.
     *
     * @return string|null the payment's status afterwards (succeeded, pending, failed), or null if no such payment
     */
    public static function settle(string $txRef): ?string
    {
        // Found by its reference across organizations, then handled inside its own.
        $found = Tenant::bypass(fn () => Payment::where('provider', 'chapa')->where('provider_reference', $txRef)->first(['id', 'organization_id']));

        if ($found === null) {
            return null;
        }

        return Tenant::run($found->organization_id, function () use ($found, $txRef) {
            $payment = Payment::findOrFail($found->id);

            if ($payment->status !== 'pending') {
                return $payment->status;
            }

            try {
                $response = Http::withToken((string) config('services.chapa.secret_key'))->acceptJson()->timeout(20)
                    ->get(self::API.'/transaction/verify/'.rawurlencode($txRef));
            } catch (Throwable $e) {
                Log::warning('Chapa verify could not be reached.', ['tx_ref' => $txRef, 'error' => $e->getMessage()]);

                return 'pending';
            }

            $data = (array) $response->json('data', []);

            if (! $response->successful() || ($data['status'] ?? null) !== 'success') {
                // Not paid (yet): Chapa answers 404 "Payment not paid yet" until it is.
                return 'pending';
            }

            $paid = (int) round(((float) ($data['amount'] ?? 0)) * 100);
            if (($data['tx_ref'] ?? null) !== $txRef || ($data['currency'] ?? null) !== 'ETB' || $paid !== (int) $payment->amount_santim) {
                Log::error('Chapa verify did not match the payment.', ['tx_ref' => $txRef, 'amount' => $data['amount'] ?? null, 'currency' => $data['currency'] ?? null]);
                $payment->forceFill(['note' => 'Chapa reported a different amount, currency or reference; not applied.'])->save();

                return 'pending';
            }

            $payment->forceFill(['raw' => array_intersect_key($data, array_flip(['reference', 'tx_ref', 'amount', 'charge', 'currency', 'method', 'mode', 'status', 'created_at']))])->save();
            Billing::confirm($payment);

            return 'succeeded';
        });
    }

    /**
     * Whether a webhook really comes from Chapa: either header may carry the
     * signature, and one valid header is enough (Chapa's documentation).
     */
    public static function validSignature(string $rawBody, ?string $payloadSignature, ?string $secretSignature): bool
    {
        $secret = (string) config('services.chapa.webhook_secret');

        if ($secret === '') {
            return false;
        }

        $candidates = [hash_hmac('sha256', $rawBody, $secret)];
        // Chapa's own example signs the body as re-serialised JSON.
        $decoded = json_decode($rawBody, true);
        if (is_array($decoded)) {
            $candidates[] = hash_hmac('sha256', json_encode($decoded, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), $secret);
            $candidates[] = hash_hmac('sha256', json_encode($decoded), $secret);
        }

        foreach ($candidates as $expected) {
            if (is_string($payloadSignature) && hash_equals($expected, strtolower(trim($payloadSignature)))) {
                return true;
            }
        }

        return is_string($secretSignature) && hash_equals(hash_hmac('sha256', $secret, $secret), strtolower(trim($secretSignature)));
    }
}
