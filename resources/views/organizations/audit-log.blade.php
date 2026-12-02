@extends('layouts.app')

@section('title', __('Audit log'))

@section('content')
    <p class="crumbs">
        <a href="{{ route('organizations.index') }}">{{ __('Organizations') }}</a> /
        <a href="{{ route('organizations.show', $organization) }}">{{ $organization->name }}</a> /
        {{ __('Audit log') }}
    </p>

    <div class="heading-row">
        <h1>{{ __('Audit log') }}</h1>
        <a class="button button-quiet" href="{{ request()->fullUrlWithQuery(['export' => 'csv', 'page' => null]) }}">{{ __('Export CSV') }}</a>
    </div>

    <section class="card">
        <form method="GET" class="inline-form mb-4">
            <label>
                {{ __('Who') }}
                <select name="actor">
                    <option value="">{{ __('Anyone') }}</option>
                    @foreach ($members as $member)
                        <option value="{{ $member->id }}" @selected((int) ($filters['actor'] ?? 0) === $member->id)>{{ $member->name }}</option>
                    @endforeach
                </select>
            </label>
            <label>
                {{ __('What') }}
                <select name="action">
                    <option value="">{{ __('Everything') }}</option>
                    @foreach ($groups as $group => $name)
                        <option value="{{ $group }}." @selected(($filters['action'] ?? '') === $group.'.')>{{ $name }}</option>
                    @endforeach
                </select>
            </label>
            <label>
                {{ __('From') }}
                <input type="date" name="from" value="{{ $filters['from'] ?? '' }}">
            </label>
            <label>
                {{ __('To') }}
                <input type="date" name="to" value="{{ $filters['to'] ?? '' }}">
            </label>
            <button type="submit" class="button button-quiet">{{ __('Filter') }}</button>
        </form>

        @if ($events->isEmpty())
            <p class="empty">{{ __('Nothing recorded for this filter.') }}</p>
        @else
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>{{ __('When') }}</th>
                            <th>{{ __('Who') }}</th>
                            <th>{{ __('Action') }}</th>
                            <th>{{ __('Subject') }}</th>
                            <th>{{ __('Details') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($events as $event)
                            <tr>
                                <td class="whitespace-nowrap"><time datetime="{{ $event->created_at->toIso8601String() }}">{{ \App\Support\Dates::format($event->created_at->timezone(auth()->user()->timezone), time: true) }}</time></td>
                                <td>{{ $event->actor?->name ?? __('System') }}</td>
                                <td><code>{{ $event->action }}</code></td>
                                <td>{{ $event->subject_label }}</td>
                                <td class="muted text-sm">{{ \App\Http\Controllers\Organizations\AuditLogController::describe($event) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="mt-4">{{ $events->links('partials.pagination') }}</div>
        @endif
    </section>
@endsection
