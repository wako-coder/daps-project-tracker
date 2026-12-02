<?php

namespace App\Http\Controllers\Billing;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Models\Payment;
use App\Support\Billing\Billing;
use App\Support\Billing\Chapa;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/** Paying for a plan with Chapa. See App\Support\Billing\Chapa. */
class ChapaController extends Controller
{
    /** The owner chooses a plan and goes to Chapa's checkout. */
    public function start(Request $request, Organization $organization): RedirectResponse
    {
        abort_unless(Chapa::enabled(), 404);

        $data = $request->validate([
            'plan' => ['required', Rule::in(array_keys(config('plans.plans')))],
            'months' => ['required', 'integer', 'between:1,24'],
        ]);

        $payment = Billing::request($organization, $data['plan'], (int) $data['months'], $request->user(), 'chapa');

        try {
            return redirect()->away(Chapa::checkout($payment, $organization, $request->user()));
        } catch (RuntimeException $e) {
            $payment->forceFill(['status' => 'failed', 'note' => 'Chapa did not start the checkout.'])->save();

            throw ValidationException::withMessages(['plan' => $e->getMessage()]);
        }
    }

    /** Back from Chapa's checkout: check with Chapa before saying anything. */
    public function return(Request $request, Organization $organization): RedirectResponse
    {
        $txRef = (string) $request->query('tx_ref');
        $payment = Payment::where('provider', 'chapa')->where('provider_reference', $txRef)->first();
        abort_if($payment === null, 404);

        $status = Chapa::settle($txRef);

        return redirect()->route('billing.show', $organization)->with('status', match ($status) {
            'succeeded' => __('Payment received. Your :plan plan is active.', ['plan' => __(config("plans.plans.{$payment->plan}.name"))]),
            default => __('Chapa has not confirmed the payment yet. If you paid, the plan starts as soon as it does; this page shows it.'),
        });
    }

    /** Chapa calls this after a payment (GET, with trx_ref). Only a name for settle(), never trusted itself. */
    public function callback(Request $request): JsonResponse
    {
        $txRef = (string) ($request->input('trx_ref') ?? $request->input('tx_ref') ?? '');

        if ($txRef !== '') {
            Chapa::settle($txRef);
        }

        return response()->json(['ok' => true]);
    }

    /** Chapa's webhook: signed, and still checked with the verify API before anything happens. */
    public function webhook(Request $request): JsonResponse
    {
        if (! Chapa::validSignature($request->getContent(), $request->header('x-chapa-signature'), $request->header('chapa-signature'))) {
            return response()->json(['ok' => false], 401);
        }

        if (in_array($request->input('event'), ['charge.success', 'charge.failed', 'charge.cancelled'], true) && is_string($request->input('tx_ref'))) {
            Chapa::settle($request->input('tx_ref'));
        }

        return response()->json(['ok' => true]);
    }
}
