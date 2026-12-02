@extends('reports.pdf.layout')

@section('content')
    <h1>{{ $title }}</h1>

    <dl class="stats">
        <div>
            <dt>{{ __('Billed to') }}</dt>
            <dd>{{ $organization->name }}</dd>
        </div>
        <div>
            <dt>{{ __('Invoice date') }}</dt>
            <dd>{{ \App\Support\Dates::format($invoice->issued_at->timezone($organization->timezone)) }}</dd>
        </div>
        <div>
            <dt>{{ __('Payment reference') }}</dt>
            <dd>{{ $payment->provider_reference }}</dd>
        </div>
    </dl>

    <table>
        <thead>
            <tr>
                <th>{{ __('Description') }}</th>
                <th>{{ __('Period') }}</th>
                <th class="num">{{ __('Amount') }}</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td>{{ __('Project Tracker, :plan plan', ['plan' => __(config('plans.plans.'.$invoice->plan.'.name', $invoice->plan))]) }} · {{ trans_choice(':count month|:count months', $payment->months) }}</td>
                <td>{{ \App\Support\Dates::format($invoice->period_start) }} – {{ \App\Support\Dates::format($invoice->period_end) }}</td>
                <td class="num">{{ \App\Support\Money::format($invoice->amount_santim) }}</td>
            </tr>
            <tr class="total">
                <td colspan="2">{{ __('Total paid') }}</td>
                <td class="num">{{ \App\Support\Money::format($invoice->amount_santim) }}</td>
            </tr>
        </tbody>
    </table>

    <p class="muted">{{ __('Paid in full. Thank you.') }}</p>
@endsection
