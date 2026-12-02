<?php

namespace App\Support\Billing;

use App\Models\Invoice;
use App\Models\Organization;
use App\Models\Payment;
use App\Models\Subscription;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The only way subscriptions, payments and invoices change.
 *
 * Paying is by bank transfer for now: the owner asks for a plan and gets a
 * reference to quote; when the money arrives, the service's staff confirm it
 * and the plan starts. A card or mobile-money provider can be added later by
 * creating the payment with its own provider name and calling confirm() from
 * its verified webhook: confirm() is safe to call twice for the same payment.
 */
final class Billing
{
    /** Start the trial every new organization gets. */
    public static function startTrial(Organization $organization): Subscription
    {
        return Subscription::firstOrCreate(
            ['organization_id' => $organization->getKey()],
            ['plan' => config('plans.trial_plan'), 'status' => 'trialing', 'trial_ends_at' => now()->addDays((int) config('plans.trial_days'))],
        );
    }

    /** The owner asks to pay for $months of $plan, by bank transfer or through a provider such as Chapa. */
    public static function request(Organization $organization, string $plan, int $months, User $by, string $provider = 'bank_transfer'): Payment
    {
        $price = (int) config("plans.plans.{$plan}.price_santim");

        if ($plan === 'free' || $price <= 0) {
            throw ValidationException::withMessages(['plan' => __('That plan cannot be bought online yet. Please contact us.')]);
        }

        if ($months < 1 || $months > 24) {
            throw ValidationException::withMessages(['months' => __('Choose between 1 and 24 months.')]);
        }

        return DB::transaction(function () use ($organization, $plan, $months, $price, $by, $provider) {
            // One open request at a time: asking again replaces the earlier one.
            Payment::where('organization_id', $organization->getKey())->where('status', 'pending')->update(['status' => 'failed', 'note' => 'Replaced by a newer request']);

            $payment = Payment::forceCreate([
                'organization_id' => $organization->getKey(),
                'provider' => $provider,
                'provider_reference' => 'PT-'.$organization->getKey().'-'.Str::upper(Str::random(8)),
                'plan' => $plan,
                'months' => $months,
                'amount_santim' => $price * $months,
                'currency' => 'ETB',
                'status' => 'pending',
                'requested_by' => $by->getKey(),
            ]);

            Audit::record($organization, 'billing.payment_requested', null, ['plan' => $plan, 'months' => $months, 'amount_santim' => $payment->amount_santim, 'provider' => $provider], $payment->provider_reference);

            return $payment;
        });
    }

    /**
     * The money has arrived: start or extend the plan and issue the invoice.
     * Calling it again for a payment already confirmed changes nothing.
     */
    public static function confirm(Payment $payment, ?User $recordedBy = null): Payment
    {
        return DB::transaction(function () use ($payment, $recordedBy) {
            $locked = Payment::whereKey($payment->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status === 'succeeded') {
                return $locked;
            }

            if ($locked->status !== 'pending') {
                throw ValidationException::withMessages(['payment' => __('Only a payment that is still waiting can be confirmed.')]);
            }

            $subscription = Subscription::where('organization_id', $locked->organization_id)->lockForUpdate()->first()
                ?? Subscription::forceCreate(['organization_id' => $locked->organization_id, 'plan' => $locked->plan, 'status' => 'active']);

            // More months of the plan already running are added to its end; anything else starts today.
            $running = $subscription->plan === $locked->plan && $subscription->status === 'active' && $subscription->current_period_end?->isFuture();
            $start = $running ? $subscription->current_period_end->copy() : now();
            $end = $start->copy()->addMonthsNoOverflow($locked->months);

            $subscription->forceFill([
                'plan' => $locked->plan,
                'status' => 'active',
                'trial_ends_at' => null,
                'current_period_start' => $running ? $subscription->current_period_start : $start,
                'current_period_end' => $end,
                'canceled_at' => null,
            ])->save();

            $locked->forceFill(['status' => 'succeeded', 'paid_at' => now(), 'recorded_by' => $recordedBy?->getKey()])->save();

            Invoice::forceCreate([
                'organization_id' => $locked->organization_id,
                'payment_id' => $locked->getKey(),
                'number' => sprintf('INV-%s-%06d', now()->format('Y'), DB::scalar("select nextval('invoice_number_seq')")),
                'amount_santim' => $locked->amount_santim,
                'currency' => $locked->currency,
                'plan' => $locked->plan,
                'period_start' => $start->toDateString(),
                'period_end' => $end->toDateString(),
                'issued_at' => now(),
            ]);

            Audit::record($locked->organization_id, 'billing.payment_received', null, ['plan' => $locked->plan, 'months' => $locked->months, 'amount_santim' => $locked->amount_santim, 'paid_until' => $end->toDateString()], $locked->provider_reference);

            return $locked;
        });
    }

    /**
     * Move subscriptions on when their time is up. Run daily; safe to run again.
     *
     * @return int how many subscriptions changed
     */
    public static function expire(Organization $organization): int
    {
        $subscription = Subscription::where('organization_id', $organization->getKey())->first();

        if ($subscription === null) {
            return 0;
        }

        $next = match (true) {
            $subscription->status === 'trialing' && $subscription->trial_ends_at?->isPast() => 'canceled',
            $subscription->status === 'active' && $subscription->current_period_end?->isPast() => 'past_due',
            $subscription->status === 'past_due' && $subscription->current_period_end?->copy()->addDays((int) config('plans.grace_days'))->isPast() => 'canceled',
            default => null,
        };

        if ($next === null) {
            return 0;
        }

        $subscription->forceFill(['status' => $next, 'canceled_at' => $next === 'canceled' ? now() : null])->save();
        Audit::record($organization, 'billing.subscription_'.$next, null, ['plan' => $subscription->plan], $organization->name);

        return 1;
    }
}
