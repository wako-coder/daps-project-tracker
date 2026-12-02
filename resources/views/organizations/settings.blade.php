@extends('layouts.app')

@section('title', __('Settings'))

@section('content')
    <p class="crumbs">
        <a href="{{ route('organizations.index') }}">{{ __('Organizations') }}</a> /
        <a href="{{ route('organizations.show', $organization) }}">{{ $organization->name }}</a> /
        {{ __('Settings') }}
    </p>

    <h1>{{ __('Settings') }}</h1>

    <section class="card">
        <h2>{{ __('General') }}</h2>

        <form method="POST" action="{{ route('organizations.settings.update', $organization) }}" class="stack max-w-md">
            @csrf
            @method('PUT')

            <label>
                {{ __('Name') }}
                <input type="text" name="name" value="{{ old('name', $organization->name) }}" required maxlength="255">
            </label>

            <label>
                {{ __('Currency') }}
                <select name="currency">
                    @foreach ($currencies as $currency)
                        <option value="{{ $currency }}" @selected(old('currency', $organization->currency) === $currency)>{{ $currency }}</option>
                    @endforeach
                </select>
            </label>

            <label>
                {{ __('Time zone') }}
                <select name="timezone">
                    @foreach ($timezones as $timezone)
                        <option value="{{ $timezone }}" @selected(old('timezone', $organization->timezone) === $timezone)>{{ $timezone }}</option>
                    @endforeach
                </select>
            </label>

            <label>
                <span>{{ __('Language') }} <span class="muted">{{ __('(for members who have not chosen one)') }}</span></span>
                <select name="locale">
                    <option value="">{{ __('Site default') }}</option>
                    @foreach (config('tracker.locales') as $code => $name)
                        <option value="{{ $code }}" @selected(old('locale', $organization->locale) === $code)>{{ $name }}</option>
                    @endforeach
                </select>
            </label>

            <label>
                <span>{{ __('Receipts are required above (ETB)') }} <span class="muted">{{ __('An expense above this amount cannot be submitted without a receipt.') }}</span></span>
                <input type="text" name="receipt_required_above" id="receipt_required_above" inputmode="decimal" required
                       value="{{ old('receipt_required_above', \App\Support\Money::toInput($organization->receipt_required_above_santim)) }}"
                       @error('receipt_required_above') aria-invalid="true" aria-describedby="receipt_required_above-error" @enderror>
                @error('receipt_required_above')
                    <small id="receipt_required_above-error" class="danger">{{ $message }}</small>
                @enderror
            </label>

            <div><button type="submit" class="button">{{ __('Save changes') }}</button></div>
        </form>
    </section>

    <section class="card">
        <h2>{{ __('Integrations') }}</h2>
        <p class="muted">{{ __('Access tokens for the API, and webhooks that tell your other systems when something happens.') }}</p>
        <a class="button button-quiet" href="{{ route('integrations.show', $organization) }}">{{ __('Integrations') }}</a>
    </section>

    @if ($role === \App\Enums\Role::Owner)
        <section class="card">
            <h2>{{ __('Single sign-on') }}</h2>
            <p class="muted">{{ __('Let your people sign in with their company account (Google Workspace, Microsoft, Okta).') }}</p>
            <a class="button button-quiet" href="{{ route('sso.settings', $organization) }}">{{ __('Single sign-on') }}</a>
        </section>
    @endif

    @if (Route::has('budget-categories.index'))
        <section class="card">
            <h2>{{ __('Budget categories') }}</h2>
            <p class="muted">{{ __('The headings budgets and expenses are sorted under, such as Labour and Materials.') }}</p>
            <a class="button button-quiet" href="{{ route('budget-categories.index', $organization) }}">{{ __('Manage budget categories') }}</a>
        </section>
    @endif

    @if (Route::has('labels.index'))
        <section class="card">
            <h2>{{ __('Labels') }}</h2>
            <p class="muted">{{ __('Coloured tags for sorting tasks, shared by the whole organization.') }}</p>
            <a class="button button-quiet" href="{{ route('labels.index', $organization) }}">{{ __('Manage labels') }}</a>
        </section>
    @endif

    @can('own', $organization)
        <section class="card">
            <h2>{{ __('Plan and billing') }}</h2>
            <p class="muted">{{ __('See the plan, what it allows, and pay for a plan.') }}</p>
            <a class="button button-quiet" href="{{ route('billing.show', $organization) }}">{{ __('Plan and billing') }}</a>
        </section>

        <section class="card">
            <h2>{{ __('Your data') }}</h2>
            <p class="muted">{{ __('Download everything this organization has entered as one Excel file: members, projects, budgets, tasks, expenses, comments and the audit log.') }}</p>
            <a class="button button-quiet" href="{{ route('organizations.export', $organization) }}">{{ __('Download all data') }}</a>
        </section>

        <section class="card">
            <h2 class="danger">{{ __('Danger zone') }}</h2>

            <h3>{{ __('Transfer ownership') }}</h3>
            @if ($others->isEmpty())
                <p class="muted">{{ __('Add another member first; ownership can only go to a member.') }}</p>
            @else
                <p class="muted">{{ __('The new owner gets full control, including billing and deleting the organization. You become an admin.') }}</p>
                <form method="POST" action="{{ route('organizations.transfer', $organization) }}" class="inline-form">
                    @csrf
                    <label>
                        {{ __('New owner') }}
                        <select name="user_id" required>
                            @foreach ($others as $member)
                                <option value="{{ $member->id }}">{{ $member->name }} ({{ $member->email }})</option>
                            @endforeach
                        </select>
                    </label>
                    <label>
                        {{ __('Your password') }}
                        <input type="password" name="password" required autocomplete="current-password">
                    </label>
                    <button type="submit" class="button button-danger">{{ __('Transfer ownership') }}</button>
                </form>
            @endif

            <h3>{{ __('Delete this organization') }}</h3>
            <p class="muted">{{ __('Everyone loses access immediately. The data is kept for 30 days and then erased.') }}</p>
            <form method="POST" action="{{ route('organizations.destroy', $organization) }}" class="inline-form">
                @csrf
                @method('DELETE')
                <label>
                    {{ __('Type the organization\'s name') }}
                    <input type="text" name="confirm_name" required autocomplete="off">
                </label>
                <label>
                    {{ __('Your password') }}
                    <input type="password" name="password" required autocomplete="current-password">
                </label>
                <button type="submit" class="button button-danger">{{ __('Delete organization') }}</button>
            </form>
        </section>
    @endcan
@endsection
