@extends('layouts.app')

@section('title', __('Project budgets you can trust'))

@section('content')
    @php($money = \App\Support\Money::class)

    <section class="py-8 text-center">
        <h1 class="mx-auto max-w-2xl text-3xl">{{ __('Know where every birr of a project has gone') }}</h1>
        <p class="mx-auto max-w-xl text-lg text-muted">{{ __('Plan the work, set the budget by category, record expenses with receipts, and approve them. See spent against budget at any moment.') }}</p>
        <p class="actions justify-center">
            <a class="button" href="{{ route('register') }}">{{ __('Start a free trial') }}</a>
            <a class="button button-quiet" href="{{ route('login') }}">{{ __('Log in') }}</a>
        </p>
        <p class="muted text-sm">{{ __(':days days free. No card needed.', ['days' => config('plans.trial_days')]) }}</p>
    </section>

    <ul class="tiles" aria-label="{{ __('What it does') }}">
        <li class="tile">
            <strong>{{ __('Budgets by category') }}</strong>
            <span class="muted">{{ __('Labour, materials, transport and your own headings. Every change is a numbered revision with a reason.') }}</span>
        </li>
        <li class="tile">
            <strong>{{ __('Expenses with approval') }}</strong>
            <span class="muted">{{ __('Anyone on the team records an expense and attaches the receipt. A manager approves it. Nobody approves their own.') }}</span>
        </li>
        <li class="tile">
            <strong>{{ __('Tasks and deadlines') }}</strong>
            <span class="muted">{{ __('Assign work, follow it on a board or a calendar, and get reminded before it is late.') }}</span>
        </li>
        <li class="tile">
            <strong>{{ __('Reports for your client or donor') }}</strong>
            <span class="muted">{{ __('Budget, spending and progress as PDF or Excel, in English and Amharic.') }}</span>
        </li>
        <li class="tile">
            <strong>{{ __('A record of who did what') }}</strong>
            <span class="muted">{{ __('Every change to members, budgets and expenses is logged and cannot be edited afterwards.') }}</span>
        </li>
        <li class="tile">
            <strong>{{ __('Your data stays yours') }}</strong>
            <span class="muted">{{ __('Each organization is kept apart from every other. Download everything whenever you like.') }}</span>
        </li>
    </ul>

    <section class="card" id="pricing">
        <h2>{{ __('Plans') }}</h2>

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
                    </tr>
                </thead>
                <tbody>
                    @foreach (config('plans.plans') as $key => $plan)
                        <tr>
                            <td><strong>{{ __($plan['name']) }}</strong></td>
                            <td class="num">{{ $plan['members'] ?? __('No limit') }}</td>
                            <td class="num">{{ $plan['active_projects'] ?? __('No limit') }}</td>
                            <td class="num">{{ \App\Support\Collaboration\AttachmentStore::readableSize($plan['storage_mb'] * 1024 * 1024) }}</td>
                            <td class="text-sm">{{ collect([$plan['exports'] ? __('Report exports') : null, $plan['viewers'] ? __('Viewer role') : null, $plan['audit_export'] ? __('Audit log export') : null, ($plan['api'] ?? false) ? __('API and webhooks') : null])->filter()->implode(', ') ?: '—' }}</td>
                            <td class="num">{{ $key === 'free' ? __('Free') : ($plan['price_santim'] > 0 ? $money::format($plan['price_santim']) : __('On request')) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>

    <footer class="mt-8 flex flex-wrap gap-4 border-t border-line pt-4 text-sm text-muted">
        <a href="{{ route('legal.terms') }}">{{ __('Terms of service') }}</a>
        <a href="{{ route('legal.privacy') }}">{{ __('Privacy policy') }}</a>
        <a href="{{ route('developers') }}">{{ __('API documentation') }}</a>
    </footer>
@endsection
