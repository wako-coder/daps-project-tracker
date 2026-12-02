@extends('layouts.app')

@section('title', __('Time on :project', ['project' => $project->name]))

@section('content')
    @php($money = \App\Support\Money::class)
    @php($hours = fn ($minutes) => \App\Models\TimeEntry::hours((int) $minutes))

    <p class="crumbs">
        <a href="{{ route('organizations.index') }}">{{ __('Organizations') }}</a> /
        <a href="{{ route('organizations.show', $organization) }}">{{ $organization->name }}</a> /
        <a href="{{ route('projects.show', [$organization, $project]) }}">{{ $project->name }}</a> /
        {{ __('Time') }}
    </p>

    @include('projects.partials.header')

    <h1>{{ __('Time on :project', ['project' => $project->name]) }}</h1>

    <section class="card">
        <dl class="stats">
            <div><dt>{{ __('Hours logged') }}</dt><dd>{{ $hours($totals->minutes) }}</dd></div>
            <div><dt>{{ __('Labour cost of those hours') }}</dt><dd>{{ $money::format((int) $totals->cost) }}</dd></div>
            <div><dt>{{ __('Labour budget') }}</dt><dd>{{ $money::format($labourBudget) }}</dd></div>
            <div><dt>{{ __('Labour budget left') }}</dt><dd class="{{ $labourBudget - $totals->cost < 0 ? 'danger' : '' }}">{{ $money::format($labourBudget - (int) $totals->cost) }}</dd></div>
        </dl>
        <p class="muted text-sm">{{ __('The cost of time is worked out from each person\'s hourly rate. It is shown beside the budget, not counted as spending: wages paid are recorded as expenses.') }}</p>

        @if ($byPerson->isNotEmpty())
            <div class="table-wrap">
                <table>
                    <thead><tr><th>{{ __('Person') }}</th><th class="num">{{ __('Hours') }}</th><th class="num">{{ __('Cost') }}</th></tr></thead>
                    <tbody>
                        @foreach ($byPerson as $row)
                            <tr><td>{{ $row->name ?? __('Deleted user') }}</td><td class="num">{{ $hours($row->minutes) }}</td><td class="num">{{ $money::format((int) $row->cost) }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    @if ($role->canWrite())
        <section class="card">
            <h2>{{ __('Log time') }}</h2>
            @unless ($myRate)
                <p class="muted text-sm">{{ __('You have no hourly rate yet, so your time is logged without a cost. An admin sets rates on the organization page.') }}</p>
            @endunless
            @include('time.partials.form')
        </section>
    @endif

    <section class="card">
        <h2>{{ __('Entries') }}</h2>

        @if ($entries->isEmpty())
            <p class="empty">{{ __('No time logged on this project yet.') }}</p>
        @else
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr><th>{{ __('Date') }}</th><th>{{ __('Person') }}</th><th>{{ __('Task') }}</th><th>{{ __('Note') }}</th><th class="num">{{ __('Hours') }}</th><th class="num">{{ __('Cost') }}</th><th></th></tr>
                    </thead>
                    <tbody>
                        @foreach ($entries as $entry)
                            <tr>
                                <td class="whitespace-nowrap">{{ \App\Support\Dates::format($entry->spent_on) }}</td>
                                <td>{{ $entry->user?->name ?? __('Deleted user') }}</td>
                                <td>@if ($entry->task)<a href="{{ route('tasks.show', [$organization, $project, $entry->task]) }}">{{ $entry->task->reference() }}</a>@else — @endif</td>
                                <td class="text-sm">{{ $entry->note }}</td>
                                <td class="num">{{ $hours($entry->minutes) }}</td>
                                <td class="num">{{ $money::format($entry->cost_santim) }}</td>
                                <td class="actions">
                                    @if ($role->canWrite() && ($entry->user_id === auth()->id() || $role->canManage()))
                                        <form method="POST" action="{{ route('time.destroy', [$organization, $project, $entry->id]) }}"
                                              onsubmit="return confirm(@js(__('Delete this time entry?')))">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="link-button danger">{{ __('Delete') }}</button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="mt-4">{{ $entries->links('partials.pagination') }}</div>
        @endif
    </section>
@endsection
