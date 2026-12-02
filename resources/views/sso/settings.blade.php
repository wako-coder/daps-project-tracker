@extends('layouts.app')

@section('title', __('Single sign-on'))

@section('content')
    <p class="crumbs">
        <a href="{{ route('organizations.index') }}">{{ __('Organizations') }}</a> /
        <a href="{{ route('organizations.show', $organization) }}">{{ $organization->name }}</a> /
        {{ __('Single sign-on') }}
    </p>

    <h1>{{ __('Single sign-on') }}</h1>

    <section class="card">
        <h2>{{ __('1. Your email domains') }}</h2>
        <p class="muted text-sm">{{ __('People sign in this way only with addresses in a domain you have proven you own. Add the domain, put the TXT record shown into its DNS, then press Verify.') }}</p>

        @if ($domains->isNotEmpty())
            <div class="table-wrap">
                <table>
                    <thead><tr><th>{{ __('Domain') }}</th><th>{{ __('Status') }}</th><th></th></tr></thead>
                    <tbody>
                        @foreach ($domains as $domain)
                            <tr>
                                <td><strong>{{ $domain->domain }}</strong></td>
                                <td>
                                    @if ($domain->verified_at)
                                        <span class="badge badge-done">{{ __('Verified') }}</span>
                                    @else
                                        <span class="badge">{{ __('Not verified') }}</span>
                                        <span class="muted block text-sm">{{ __('TXT record:') }} <code class="break-all">{{ $domain->record() }}</code></span>
                                    @endif
                                </td>
                                <td class="actions">
                                    @unless ($domain->verified_at)
                                        <form method="POST" action="{{ route('sso.domains.verify', [$organization, $domain->id]) }}">
                                            @csrf
                                            <button type="submit" class="link-button">{{ __('Verify') }}</button>
                                        </form>
                                    @endunless
                                    <form method="POST" action="{{ route('sso.domains.destroy', [$organization, $domain->id]) }}" onsubmit="return confirm(@js(__('Remove this domain? People of it can no longer sign in this way.')))">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="link-button danger">{{ __('Remove') }}</button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        <form method="POST" action="{{ route('sso.domains.store', $organization) }}" class="inline-form mt-3">
            @csrf
            <label>{{ __('Domain') }} <input type="text" name="domain" placeholder="gondarbuilders.com" maxlength="253" required></label>
            <button type="submit" class="button button-quiet">{{ __('Add domain') }}</button>
        </form>
    </section>

    <section class="card">
        <h2>{{ __('2. Your identity provider') }}</h2>
        <p class="muted text-sm">{{ __('Create an "OpenID Connect" web application in Google Workspace, Microsoft Entra ID, Okta or similar, with this redirect address, then copy its details here.') }}</p>
        <p><input type="text" readonly value="{{ $callback }}" class="w-full font-mono text-sm" onclick="this.select()" aria-label="{{ __('Redirect address') }}"></p>

        <form method="POST" action="{{ route('sso.save', $organization) }}" class="stack">
            @csrf
            @method('PUT')
            <label>
                {{ __('Issuer') }}
                <input type="url" name="issuer" value="{{ old('issuer', $connection?->issuer) }}" required maxlength="500" placeholder="https://accounts.google.com">
                <small class="muted">{{ __('Google: https://accounts.google.com. Microsoft: https://login.microsoftonline.com/<tenant id>/v2.0. Okta: https://<your domain>.okta.com') }}</small>
            </label>
            <label>{{ __('Client ID') }} <input type="text" name="client_id" value="{{ old('client_id', $connection?->client_id) }}" required maxlength="500"></label>
            <label>
                <span>{{ __('Client secret') }} @if ($connection)<span class="muted">{{ __('(leave empty to keep the saved one)') }}</span>@endif</span>
                <input type="password" name="client_secret" maxlength="2000" autocomplete="off" @required(! $connection)>
            </label>
            <label>
                {{ __('Role of people joining by signing in for the first time') }}
                <select name="default_role">
                    <option value="member" @selected(old('default_role', $connection?->default_role) === 'member')>{{ __('Member') }}</option>
                    <option value="viewer" @selected(old('default_role', $connection?->default_role) === 'viewer')>{{ __('Viewer') }}</option>
                </select>
            </label>
            <label class="inline-flex flex-row items-center gap-2"><input type="checkbox" name="active" value="1" @checked($connection?->active)> {{ __('Turned on') }}</label>
            <label class="inline-flex flex-row items-center gap-2"><input type="checkbox" name="enforce" value="1" @checked($connection?->enforce)> {{ __('Require it: people of these domains cannot sign in with a password (you, the owner, still can)') }}</label>
            <div><button type="submit" class="button">{{ __('Save') }}</button></div>
        </form>

        @if ($connection?->active && $domains->whereNotNull('verified_at')->isNotEmpty())
            <p class="muted text-sm mt-3">{{ __('To try it, sign out and choose "Sign in with your company account" on the sign-in page.') }}</p>
        @endif
    </section>
@endsection
