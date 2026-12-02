@extends('layouts.app')

@section('title', __('Plan and billing'))

@section('content')
    @php($money = \App\Support\Money::class)
    @php($subscription = $limits->subscription())
    @php($current = $limits->limits())

    <p class="crumbs">
        <a href="{{ route('organizations.index') }}">{{ __('Organizations') }}</a> /
        <a href="{{ route('organizations.show', $organization) }}">{{ $organization->name }}</a> /
        <a href="{{ route('organizations.settings', $organization) }}">{{ __('Settings') }}</a> /
        {{ __('Plan and billing') }}
    </p>

    <h1>{{ __('Plan and billing') }}</h1>

    <section class="card">
        <h2>{{ __('Current plan') }}</h2>

        <dl class="stats">
            <div>
                <dt>{{ __('Plan') }}</dt>
                <dd>{{ $limits->name() }}</dd>
            </div>
            <div>
                <dt>{{ __('Status') }}</dt>
                <dd>
                    @switch($limits->state())
                        @case('trial') {{ __('Free trial until :date', ['date' => \App\Support\Dates::format($subscription->trial_ends_at->timezone($organization->timezone))]) }} @break
                        @case('active') {{ __('Paid until :date', ['date' => \App\Support\Dates::format($subscription->current_period_end->timezone($organization->timezone))]) }} @break
                        @case('grace') <span class="danger">{{ __('Payment overdue since :date', ['date' => \App\Support\Dates::format($subscription->current_period_end->timezone($organization->timezone))]) }}</span> @break
                        @default {{ __('No paid plan') }}
                    @endswitch
                </dd>
            </div>
        </dl>

        @if ($limits->state() === 'grace')
            <p class="notice notice-error">{{ __('The paid period has ended. The plan stays on for a few more days; after that the organization moves to the Free plan. Nothing is deleted.') }}</p>
        @endif

        <h3>{{ __('What you are using') }}</h3>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th></th>
                        <th class="num">{{ __('In use') }}</th>
                        <th class="num">{{ __('Allowed') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td>{{ __('Members (invitations included)') }}</td>
                        <td class="num">{{ $usage['members'] }}</td>
                        <td class="num">{{ $current['members'] ?? __('No limit') }}</td>
                    </tr>
                    <tr>
                        <td>{{ __('Active projects') }}</td>
                        <td class="num">{{ $usage['active_projects'] }}</td>
                        <td class="num">{{ $current['active_projects'] ?? __('No limit') }}</td>
                    </tr>
                    <tr>
                        <td>{{ __('File storage') }}</td>
                        <td class="num">{{ \App\Support\Collaboration\AttachmentStore::readableSize($usage['storage_bytes']) }}</td>
                        <td class="num">{{ \App\Support\Collaboration\AttachmentStore::readableSize($current['storage_mb'] * 1024 * 1024) }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </section>

    @if ($pending)
        <section class="card">
            <h2>{{ __('Payment waiting') }}</h2>
            <p>{{ __('You asked for the :plan plan for :period. It starts as soon as we receive the payment.', ['period' => trans_choice(':count month|:count months', $pending->months), 'plan' => __($plans[$pending->plan]['name'])]) }}</p>

            <dl class="stats">
                <div>
                    <dt>{{ __('Amount') }}</dt>
                    <dd>{{ $money::format($pending->amount_santim) }}</dd>
                </div>
                <div>
                    <dt>{{ __('Reference to quote') }}</dt>
                    <dd><code class="copyable">{{ $pending->provider_reference }}</code></dd>
                </div>
            </dl>

            @if ($bank['account_number'])
                <p>{{ __('Pay by bank transfer to:') }} <strong>{{ $bank['account_name'] }}</strong>, {{ $bank['bank'] }}, {{ __('account') }} <strong>{{ $bank['account_number'] }}</strong>.</p>
            @else
                <p class="muted">{{ __('We will send you the bank details by email.') }}</p>
            @endif
        </section>
    @endif

    <section class="card">
        <h2>{{ __('Plans') }}</h2>
        @if (\App\Support\Billing\Chapa::enabled())
            <p class="muted text-sm">{{ __('Pay with Chapa by telebirr, CBE Birr, M-Pesa or card, and the plan starts as soon as Chapa confirms the payment. Or pay by bank transfer and quote the reference we give you.') }}</p>
            @if (\App\Support\Billing\Chapa::testMode())
                <p class="notice notice-error">{{ __('Chapa is in test mode: no real money moves. Use the test numbers on Chapa\'s checkout page.') }}</p>
            @endif
        @endif

        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>{{ __('Plan') }}</th>
                        <th class="num">{{ __('Members') }}</th>
                        <th class="num">{{ __('Active projects') }}</th>
                        <th class="num">{{ __('File storage') }}</th>
                        <th>{{ __('Includes') }}</th>
                        <th class="num">{{ __('Price per month') }}</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($plans as $key => $plan)
                        <tr>
                            <td><strong>{{ __($plan['name']) }}</strong> @if ($limits->plan() === $key)<span class="badge badge-done">{{ __('Current') }}</span>@endif</td>
                            <td class="num">{{ $plan['members'] ?? __('No limit') }}</td>
                            <td class="num">{{ $plan['active_projects'] ?? __('No limit') }}</td>
                            <td class="num">{{ \App\Support\Collaboration\AttachmentStore::readableSize($plan['storage_mb'] * 1024 * 1024) }}</td>
                            <td class="text-sm">
                                {{ collect(\App\Support\Billing\PlanLimits::FEATURES)->filter(fn ($feature) => $plan[$feature] ?? false)->map(fn ($feature) => \App\Support\Billing\PlanLimits::featureName($feature))->implode(', ') ?: '—' }}
                            </td>
                            <td class="num">{{ $key === 'free' ? __('Free') : ($plan['price_santim'] > 0 ? $money::format($plan['price_santim']) : __('On request')) }}</td>
                            <td class="actions">
                                @if ($key !== 'free' && $plan['price_santim'] > 0)
                                    <form method="POST" action="{{ route('billing.request', $organization) }}" class="inline-form">
                                        @csrf
                                        <input type="hidden" name="plan" value="{{ $key }}">
                                        <label>
                                            <span class="sr-only">{{ __('Months of :plan', ['plan' => __($plan['name'])]) }}</span>
                                            <select name="months">
                                                @foreach ([1, 3, 6, 12] as $months)
                                                    <option value="{{ $months }}">{{ trans_choice(':count month|:count months', $months) }}</option>
                                                @endforeach
                                            </select>
                                        </label>
                                        @if (\App\Support\Billing\Chapa::enabled())
                                            <button type="submit" class="button" formaction="{{ route('billing.chapa.start', $organization) }}">{{ __('Pay with Chapa') }}</button>
                                        @endif
                                        <button type="submit" class="button button-quiet">{{ \App\Support\Billing\Chapa::enabled() ? __('Bank transfer') : __('Request') }}</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>

    <section class="card">
        <h2>{{ __('Payments') }}</h2>

        @if ($payments->isEmpty())
            <p class="empty">{{ __('No payments yet.') }}</p>
        @else
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>{{ __('Date') }}</th>
                            <th>{{ __('Reference') }}</th>
                            <th>{{ __('Plan') }}</th>
                            <th>{{ __('Status') }}</th>
                            <th class="num">{{ __('Amount') }}</th>
                            <th>{{ __('Invoice') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($payments as $payment)
                            <tr>
                                <td class="whitespace-nowrap">{{ \App\Support\Dates::format($payment->created_at->timezone(auth()->user()->timezone)) }}</td>
                                <td><code>{{ $payment->provider_reference }}</code></td>
                                <td>{{ __($plans[$payment->plan]['name'] ?? $payment->plan) }} · {{ trans_choice(':count month|:count months', $payment->months) }}</td>
                                <td>
                                    @switch($payment->status)
                                        @case('succeeded') <span class="badge badge-done">{{ __('Paid') }}</span> @break
                                        @case('pending') <span class="badge">{{ __('Waiting') }}</span> @break
                                        @default <span class="badge">{{ __('Cancelled') }}</span>
                                    @endswitch
                                </td>
                                <td class="num">{{ $money::format($payment->amount_santim) }}</td>
                                <td>
                                    @if ($payment->invoice)
                                        <a href="{{ route('billing.invoice', [$organization, $payment->invoice]) }}">{{ $payment->invoice->number }}</a>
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
