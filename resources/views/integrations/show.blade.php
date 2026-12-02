@extends('layouts.app')

@section('title', __('Integrations'))

@section('content')
    <p class="crumbs">
        <a href="{{ route('organizations.index') }}">{{ __('Organizations') }}</a> /
        <a href="{{ route('organizations.show', $organization) }}">{{ $organization->name }}</a> /
        <a href="{{ route('organizations.settings', $organization) }}">{{ __('Settings') }}</a> /
        {{ __('Integrations') }}
    </p>

    <div class="heading-row">
        <h1>{{ __('Integrations') }}</h1>
        <a class="button button-quiet" href="{{ route('developers') }}">{{ __('API documentation') }}</a>
    </div>

    @if (session('new_secret'))
        <div class="notice notice-ok" role="status">
            <code class="copyable">{{ session('new_secret') }}</code>
        </div>
    @endif

    @unless ($allowed)
        <p class="notice notice-error">{{ __('The API and webhooks are part of the Business plan.') }}
            @can('own', $organization)<a href="{{ route('billing.show', $organization) }}">{{ __('Plan and billing') }}</a>@endcan
        </p>
    @endunless

    <section class="card">
        <h2>{{ __('Access tokens') }}</h2>
        <p class="muted">{{ __('A token lets another system read this organization\'s projects, tasks and expenses, and with write access create and update tasks. Treat it like a password.') }}</p>

        @if ($tokens->isEmpty())
            <p class="empty">{{ __('No access tokens yet.') }}</p>
        @else
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>{{ __('Name') }}</th>
                            <th>{{ __('Token') }}</th>
                            <th>{{ __('Access') }}</th>
                            <th>{{ __('Created by') }}</th>
                            <th>{{ __('Last used') }}</th>
                            <th>{{ __('Expires') }}</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($tokens as $token)
                            <tr>
                                <td>{{ $token->name }}</td>
                                <td><code>{{ $token->prefix }}…</code></td>
                                <td>{{ $token->ability === 'write' ? __('Read and write') : __('Read only') }}</td>
                                <td>{{ $token->creator?->name ?? '—' }}</td>
                                <td>{{ $token->last_used_at?->diffForHumans() ?? __('Never') }}</td>
                                <td>{{ \App\Support\Dates::format($token->expires_at?->timezone(auth()->user()->timezone)) ?? __('Never') }}</td>
                                <td class="actions">
                                    @if ($token->revoked_at)
                                        <span class="badge">{{ __('Revoked') }}</span>
                                    @elseif (! $token->isUsable())
                                        <span class="badge">{{ __('Expired') }}</span>
                                    @else
                                        <form method="POST" action="{{ route('integrations.tokens.revoke', [$organization, $token->id]) }}"
                                              onsubmit="return confirm(@js(__('Revoke this token? Systems using it stop working at once.')))">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="link-button danger">{{ __('Revoke') }}</button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        @if ($allowed)
            <h3>{{ __('New access token') }}</h3>
            <form method="POST" action="{{ route('integrations.tokens.store', $organization) }}" class="inline-form">
                @csrf
                <label class="grow">
                    {{ __('Name') }}
                    <input type="text" name="name" required maxlength="80" placeholder="{{ __('e.g. Accounting system') }}">
                </label>
                <label>
                    {{ __('Access') }}
                    <select name="ability">
                        <option value="read">{{ __('Read only') }}</option>
                        <option value="write">{{ __('Read and write') }}</option>
                    </select>
                </label>
                <label>
                    {{ __('Expires') }}
                    <select name="expires_in_days">
                        <option value="90">{{ trans_choice(':count day|:count days', 90) }}</option>
                        <option value="30">{{ trans_choice(':count day|:count days', 30) }}</option>
                        <option value="365">{{ trans_choice(':count day|:count days', 365) }}</option>
                        <option value="">{{ __('Never') }}</option>
                    </select>
                </label>
                <button type="submit" class="button">{{ __('Create token') }}</button>
            </form>
        @endif
    </section>

    <section class="card">
        <h2>{{ __('Webhooks') }}</h2>
        <p class="muted">{{ __('We send a signed message to your address when something you choose happens, such as an expense being approved.') }}</p>

        @if ($endpoints->isEmpty())
            <p class="empty">{{ __('No webhooks yet.') }}</p>
        @else
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>{{ __('Address') }}</th>
                            <th>{{ __('Events') }}</th>
                            <th>{{ __('Status') }}</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($endpoints as $endpoint)
                            <tr>
                                <td class="break-all">{{ $endpoint->url }}@if ($endpoint->format !== 'json') <span class="badge">{{ ['slack' => 'Slack', 'teams' => 'Teams'][$endpoint->format] }}</span>@endif</td>
                                <td class="text-sm">{{ implode(', ', $endpoint->events) }}</td>
                                <td><span class="badge {{ $endpoint->active ? 'badge-done' : '' }}">{{ $endpoint->active ? __('On') : __('Off') }}</span></td>
                                <td class="actions">
                                    <form method="POST" action="{{ route('integrations.webhooks.ping', [$organization, $endpoint->id]) }}">
                                        @csrf
                                        <button type="submit" class="link-button">{{ __('Send test') }}</button>
                                    </form>
                                    <form method="POST" action="{{ route('integrations.webhooks.toggle', [$organization, $endpoint->id]) }}">
                                        @csrf
                                        <button type="submit" class="link-button">{{ $endpoint->active ? __('Turn off') : __('Turn on') }}</button>
                                    </form>
                                    <form method="POST" action="{{ route('integrations.webhooks.destroy', [$organization, $endpoint->id]) }}"
                                          onsubmit="return confirm(@js(__('Delete this webhook?')))">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="link-button danger">{{ __('Delete') }}</button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        @if ($allowed)
            <h3>{{ __('Add a webhook') }}</h3>
            <form method="POST" action="{{ route('integrations.webhooks.store', $organization) }}" class="stack">
                @csrf
                <label>
                    {{ __('Address (https)') }}
                    <input type="url" name="url" required maxlength="500" placeholder="https://example.com/hooks/tracker">
                </label>
                <label>
                    {{ __('Send as') }}
                    <select name="format">
                        <option value="json">{{ __('Signed JSON, for your own systems') }}</option>
                        <option value="slack">{{ __('A message to a Slack channel (incoming webhook)') }}</option>
                        <option value="teams">{{ __('A message to a Microsoft Teams channel (workflow webhook)') }}</option>
                    </select>
                </label>
                <fieldset class="m-0 border-0 p-0">
                    <legend class="mb-2 text-sm font-semibold">{{ __('Events') }}</legend>
                    <div class="grid gap-1 sm:grid-cols-3">
                        @foreach ($events as $event)
                            <label class="flex-row items-center gap-2 font-normal">
                                <input type="checkbox" name="events[]" value="{{ $event }}"> <code>{{ $event }}</code>
                            </label>
                        @endforeach
                    </div>
                </fieldset>
                <div><button type="submit" class="button">{{ __('Add webhook') }}</button></div>
            </form>
        @endif

        <h3>{{ __('Recent deliveries') }}</h3>
        @if ($deliveries->isEmpty())
            <p class="empty">{{ __('Nothing sent yet.') }}</p>
        @else
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>{{ __('When') }}</th>
                            <th>{{ __('Event') }}</th>
                            <th>{{ __('Address') }}</th>
                            <th>{{ __('Status') }}</th>
                            <th class="num">{{ __('Tries') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($deliveries as $delivery)
                            <tr>
                                <td class="whitespace-nowrap">{{ \App\Support\Dates::format($delivery->created_at->timezone(auth()->user()->timezone), year: false, time: true) }}</td>
                                <td><code>{{ $delivery->event }}</code></td>
                                <td class="break-all text-sm">{{ $delivery->endpoint?->url }}</td>
                                <td>
                                    {{ ['delivered' => __('Delivered'), 'pending' => __('Waiting'), 'failed' => __('Failed')][$delivery->status] }}
                                    @if ($delivery->error)<span class="muted text-sm">· {{ $delivery->error }}</span>@endif
                                </td>
                                <td class="num">{{ $delivery->attempts }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
@endsection
