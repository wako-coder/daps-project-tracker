@extends('layouts.app')

@section('title', __('Your account'))

@section('content')
    <h1>{{ __('Your account') }}</h1>

    @if (in_array(session('status'), ['profile-information-updated', 'password-updated', 'two-factor-authentication-enabled', 'two-factor-authentication-confirmed', 'two-factor-authentication-disabled', 'recovery-codes-generated'], true))
        <p class="notice notice-ok" role="status">{{ __('Saved.') }}</p>
    @endif

    @foreach (['updateProfileInformation', 'updatePassword', 'confirmTwoFactorAuthentication', 'logoutOtherSessions', 'deleteAccount'] as $bag)
        @if ($errors->getBag($bag)->any())
            <div class="notice notice-error" role="alert">
                <ul>
                    @foreach ($errors->getBag($bag)->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif
    @endforeach

    <section class="card">
        <h2>{{ __('Profile') }}</h2>

        <form method="POST" action="{{ route('user-profile-information.update') }}" class="stack max-w-md">
            @csrf
            @method('PUT')

            <label>
                {{ __('Name') }}
                <input type="text" name="name" value="{{ old('name', $user->name) }}" required maxlength="255" autocomplete="name">
            </label>

            <label>
                {{ __('Email') }}
                <input type="email" name="email" value="{{ old('email', $user->email) }}" required autocomplete="username">
                @unless ($user->hasVerifiedEmail())
                    <small class="danger">{{ __('This address is not verified yet.') }}</small>
                @endunless
            </label>

            <label>
                {{ __('Language') }}
                <select name="locale">
                    @foreach (config('tracker.locales') as $code => $name)
                        <option value="{{ $code }}" @selected(old('locale', $user->locale ?? app()->getLocale()) === $code)>{{ $name }}</option>
                    @endforeach
                </select>
            </label>

            <label>
                {{ __('Calendar') }}
                <select name="calendar">
                    <option value="gregorian" @selected(old('calendar', $user->calendar) === 'gregorian')>{{ __('Gregorian (4 Jan 2027)') }}</option>
                    <option value="ethiopian" @selected(old('calendar', $user->calendar) === 'ethiopian')>{{ __('Ethiopian (Tahsas 26, 2019 E.C.)') }}</option>
                </select>
            </label>

            <label>
                {{ __('Time zone') }}
                <select name="timezone">
                    @foreach ($timezones as $timezone)
                        <option value="{{ $timezone }}" @selected(old('timezone', $user->timezone) === $timezone)>{{ $timezone }}</option>
                    @endforeach
                </select>
            </label>

            <div><button type="submit" class="button">{{ __('Save changes') }}</button></div>
        </form>
    </section>

    <section class="card">
        <h2>{{ __('Password') }}</h2>

        <form method="POST" action="{{ route('user-password.update') }}" class="stack max-w-md">
            @csrf
            @method('PUT')

            <label>
                {{ __('Current password') }}
                <input type="password" name="current_password" required autocomplete="current-password">
            </label>

            <label>
                <span>{{ __('New password') }} <span class="muted">{{ __('(at least 8 characters)') }}</span></span>
                <input type="password" name="password" required autocomplete="new-password">
            </label>

            <label>
                {{ __('Confirm password') }}
                <input type="password" name="password_confirmation" required autocomplete="new-password">
            </label>

            <div><button type="submit" class="button">{{ __('Change password') }}</button></div>
        </form>
    </section>

    <section class="card">
        <h2>{{ __('Two-factor login') }}</h2>

        @if ($user->hasTwoFactorEnabled())
            <p><span class="badge badge-done">{{ __('On') }}</span> {{ __('Logging in needs a code from your authenticator app.') }}</p>

            <h3>{{ __('Recovery codes') }}</h3>
            <p class="muted">{{ __('Each code works once if you lose your phone. Keep them somewhere safe.') }}</p>
            <ul class="mb-4 grid max-w-md grid-cols-2 gap-1 font-mono text-sm">
                @foreach ($user->recoveryCodes() as $code)
                    <li>{{ $code }}</li>
                @endforeach
            </ul>

            <div class="actions">
                <form method="POST" action="{{ route('two-factor.regenerate-recovery-codes') }}">
                    @csrf
                    <button type="submit" class="button button-quiet">{{ __('Make new recovery codes') }}</button>
                </form>
                <form method="POST" action="{{ route('two-factor.disable') }}">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="button button-danger">{{ __('Turn off') }}</button>
                </form>
            </div>
        @elseif ($user->two_factor_secret)
            <p>{{ __('Scan this code with your authenticator app, then enter the 6-digit code it shows.') }}</p>

            <div class="mb-4 inline-block rounded bg-white p-3">{!! $user->twoFactorQrCodeSvg() !!}</div>

            <form method="POST" action="{{ route('two-factor.confirm') }}" class="inline-form">
                @csrf
                <label>
                    {{ __('Code') }}
                    <input type="text" name="code" inputmode="numeric" autocomplete="one-time-code" required>
                </label>
                <button type="submit" class="button">{{ __('Confirm') }}</button>
            </form>

            <form method="POST" action="{{ route('two-factor.disable') }}" class="mt-3">
                @csrf
                @method('DELETE')
                <button type="submit" class="link-button">{{ __('Cancel') }}</button>
            </form>
        @else
            <p class="muted">{{ __('Add a second step to logging in: a code from an authenticator app on your phone.') }}</p>

            <form method="POST" action="{{ route('two-factor.enable') }}">
                @csrf
                <button type="submit" class="button">{{ __('Turn on') }}</button>
            </form>
        @endif
    </section>

    @includeIf('notifications.partials.preferences')
    @include('account.connections')

    <section class="card">
        <h2>{{ __('Tour') }}</h2>
        <p class="muted text-sm">{{ __('The short tour of the screen that new people see on their first visit.') }}</p>
        <form method="POST" action="{{ route('tour.restart') }}">
            @csrf
            <button type="submit" class="button button-quiet">{{ __('Show the tour again') }}</button>
        </form>
    </section>

    @if ($sessions !== [])
        <section class="card">
            <h2>{{ __('Where you are signed in') }}</h2>

            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>{{ __('Browser') }}</th>
                            <th>{{ __('IP address') }}</th>
                            <th>{{ __('Last active') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($sessions as $session)
                            <tr>
                                <td>{{ Str::limit($session->agent, 70) }} @if ($session->current)<span class="badge badge-done">{{ __('This device') }}</span>@endif</td>
                                <td>{{ $session->ip }}</td>
                                <td>{{ $session->last_active }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <h3>{{ __('Sign out everywhere else') }}</h3>
            <form method="POST" action="{{ route('profile.sessions.destroy') }}" class="inline-form">
                @csrf
                @method('DELETE')
                <label>
                    {{ __('Password') }}
                    <input type="password" name="password" required autocomplete="current-password">
                </label>
                <button type="submit" class="button button-quiet">{{ __('Sign out other devices') }}</button>
            </form>
        </section>
    @endif

    <section class="card">
        <h2 class="danger">{{ __('Delete your account') }}</h2>
        <p class="muted">{{ __('Your login is removed and you leave every organization. Work you did stays with its organization, without your name. This cannot be undone.') }}</p>

        <form method="POST" action="{{ route('account.destroy') }}" class="inline-form"
              onsubmit="return confirm(@js(__('Delete your account for good?')))">
            @csrf
            @method('DELETE')
            <label>
                {{ __('Your password') }}
                <input type="password" name="password" required autocomplete="current-password">
            </label>
            <button type="submit" class="button button-danger">{{ __('Delete my account') }}</button>
        </form>
    </section>
@endsection
