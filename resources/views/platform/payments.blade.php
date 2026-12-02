@extends('layouts.app')

@section('title', __('Payments'))

@section('content')
    <p class="crumbs"><a href="{{ route('platform.organizations') }}">{{ __('Service admin') }}</a> / {{ __('Payments') }}</p>

    <h1>{{ __('Payments') }}</h1>

    <section class="card">
        @if ($payments->isEmpty())
            <p class="empty">{{ __('No payments yet.') }}</p>
        @else
            <p class="muted">{{ __('Confirm a payment only after the money has arrived in the bank account with this reference.') }}</p>

            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>{{ __('Date') }}</th>
                            <th>{{ __('Organization') }}</th>
                            <th>{{ __('Requested by') }}</th>
                            <th>{{ __('Reference') }}</th>
                            <th>{{ __('Plan') }}</th>
                            <th class="num">{{ __('Amount') }}</th>
                            <th>{{ __('Status') }}</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($payments as $payment)
                            <tr>
                                <td class="whitespace-nowrap">{{ \App\Support\Dates::format($payment->created_at->timezone(auth()->user()->timezone)) }}</td>
                                <td>{{ $payment->organization?->name }}</td>
                                <td>{{ $payment->requester?->email }}</td>
                                <td><code>{{ $payment->provider_reference }}</code></td>
                                <td>{{ $payment->plan }} · {{ trans_choice(':count month|:count months', $payment->months) }}</td>
                                <td class="num">{{ \App\Support\Money::format($payment->amount_santim) }}</td>
                                <td>{{ $payment->status }}</td>
                                <td class="actions">
                                    @if ($payment->isPending())
                                        <form method="POST" action="{{ route('platform.payments.confirm', $payment->id) }}"
                                              onsubmit="return confirm(@js(__('Confirm that this payment has been received?')))">
                                            @csrf
                                            <button type="submit" class="button button-quiet">{{ __('Mark as received') }}</button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="mt-4">{{ $payments->links('partials.pagination') }}</div>
        @endif
    </section>
@endsection
