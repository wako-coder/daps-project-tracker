<?php

namespace App\Http\Controllers\Billing;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\Organization;
use App\Reports\PdfRenderer;
use App\Support\Billing\Billing;
use App\Support\Billing\PlanLimits;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** The organization's plan and payments. Owner only (see routes/tenant/billing.php). */
class BillingController extends Controller
{
    public function show(Organization $organization): View
    {
        $limits = PlanLimits::for($organization);

        return view('billing.show', [
            'organization' => $organization,
            'limits' => $limits,
            'usage' => $limits->usage(),
            'plans' => config('plans.plans'),
            'pending' => $organization->payments()->where('status', 'pending')->first(),
            'payments' => $organization->payments()->with('invoice')->paginate(25),
            'bank' => config('plans.bank_transfer'),
        ]);
    }

    /** Ask to pay for a plan by bank transfer. The plan starts when the payment is confirmed. */
    public function request(Request $request, Organization $organization): RedirectResponse
    {
        $data = $request->validate([
            'plan' => ['required', Rule::in(array_keys(config('plans.plans')))],
            'months' => ['required', 'integer', 'between:1,24'],
        ]);

        $payment = Billing::request($organization, $data['plan'], (int) $data['months'], $request->user());

        return back()->with('status', __('Request recorded. Pay by bank transfer and quote the reference :reference.', ['reference' => $payment->provider_reference]));
    }

    /** $invoice is resolved through the organization, so another organization's number is a 404. */
    public function invoice(Request $request, Organization $organization, Invoice $invoice): Response
    {
        $pdf = PdfRenderer::render('billing.invoice-pdf', [
            'organization' => $organization,
            'invoice' => $invoice,
            'payment' => $invoice->payment,
            'title' => __('Invoice :number', ['number' => $invoice->number]),
            'producedOn' => now()->timezone($organization->timezone)->toDateString(),
            'producedBy' => $request->user()->name,
        ]);

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$invoice->number.'.pdf"',
        ]);
    }
}
