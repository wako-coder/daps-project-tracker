@extends('layouts.app')

@section('title', __('Budget history of :project', ['project' => $project->name]))

@section('content')
    @php($money = \App\Support\Money::class)
    @php($timezone = auth()->user()->timezone)

    <p class="crumbs">
        <a href="{{ route('organizations.index') }}">{{ __('Organizations') }}</a> /
        <a href="{{ route('organizations.show', $organization) }}">{{ $organization->name }}</a> /
        <a href="{{ route('projects.index', $organization) }}">{{ __('Projects') }}</a> /
        <a href="{{ route('projects.show', [$organization, $project]) }}">{{ $project->name }}</a> /
        <a href="{{ route('budget.show', [$organization, $project]) }}">{{ __('Budget') }}</a> /
        {{ __('History') }}
    </p>

    @include('projects.partials.header')

    <div class="heading-row">
        <h1>
            {{ __('Budget history') }}
            <span class="text-base font-normal text-muted">{{ $project->name }}</span>
        </h1>
        @if ($role->canManage())
            <div class="actions">
                <a class="button" href="{{ route('budget.edit', [$organization, $project]) }}">{{ __('Revise budget') }}</a>
            </div>
        @endif
    </div>

    <section class="card">
        <h2>{{ __('Baseline vs current') }}</h2>

        @if (! $baseline || ! $current || $current->is($baseline))
            <p class="empty">{{ __('The budget has not been revised since the baseline.') }}</p>
        @else
            <p class="muted">{{ __('The first budget compared with revision :version, the one in force now.', ['version' => $current->version]) }}</p>

            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th scope="col">{{ __('Category') }}</th>
                            <th scope="col" class="num">{{ __('Baseline') }}</th>
                            <th scope="col" class="num">{{ __('Current') }}</th>
                            <th scope="col" class="num">{{ __('Difference') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($comparison as $row)
                            <tr>
                                <th scope="row" class="text-left font-normal">{{ $row['category'] }}</th>
                                <td class="num">{{ $money::format($row['old']) }}</td>
                                <td class="num">{{ $money::format($row['new']) }}</td>
                                <td class="num">@include('budget.partials.difference', ['difference' => $row['difference']])</td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr class="font-bold">
                            <th scope="row" class="text-left">{{ __('Total') }}</th>
                            <td class="num">{{ $money::format($baseline->total_santim) }}</td>
                            <td class="num">{{ $money::format($current->total_santim) }}</td>
                            <td class="num">@include('budget.partials.difference', ['difference' => $current->total_santim - $baseline->total_santim])</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        @endif
    </section>

    <section class="card">
        <h2>{{ __('Revisions') }}</h2>

        @if ($revisions->isEmpty())
            <p class="empty">{{ __('No budget has been recorded for this project yet.') }}</p>
        @else
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th scope="col">{{ __('Version') }}</th>
                            <th scope="col">{{ __('When') }}</th>
                            <th scope="col">{{ __('Who') }}</th>
                            <th scope="col">{{ __('Reason') }}</th>
                            <th scope="col" class="num">{{ __('Total') }}</th>
                            <th scope="col">{{ __('Changes by category') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($revisions as $revision)
                            @php($before = $earlier->get($revision->version - 1))
                            <tr class="align-top">
                                <th scope="row" class="whitespace-nowrap text-left">
                                    @if ($revision->isBaseline())
                                        {{ __('Baseline') }}
                                    @else
                                        {{ __('Revision :version', ['version' => $revision->version]) }}
                                    @endif
                                    @if ($current && $revision->is($current))
                                        <x-badge tone="ok">{{ __('Current') }}</x-badge>
                                    @endif
                                </th>
                                <td class="whitespace-nowrap"><time datetime="{{ $revision->created_at->toIso8601String() }}">{{ \App\Support\Dates::format($revision->created_at->timezone($timezone), time: true) }}</time></td>
                                <td>{{ $revision->author?->name ?? __('System') }}</td>
                                <td>
                                    @if ($revision->reason)
                                        {{ $revision->reason }}
                                    @else
                                        <span class="muted">{{ __('No reason given') }}</span>
                                    @endif
                                </td>
                                <td class="num">
                                    {{ $money::format($revision->total_santim) }}
                                    @if ($before)
                                        <br><small>@include('budget.partials.difference', ['difference' => $revision->total_santim - $before->total_santim])</small>
                                    @endif
                                </td>
                                <td>
                                    @php($changes = $revision->differencesFrom($before))
                                    @if ($revision->isBaseline())
                                        @if ($changes === [])
                                            <span class="muted">{{ __('No budget') }}</span>
                                        @else
                                            <ul class="m-0 list-none p-0 text-sm">
                                                @foreach ($changes as $change)
                                                    <li>{{ $change['category'] }}: <span class="whitespace-nowrap">{{ $money::format($change['new']) }}</span></li>
                                                @endforeach
                                            </ul>
                                        @endif
                                    @elseif ($changes === [])
                                        <span class="muted">{{ __('No amounts changed') }}</span>
                                    @else
                                        <ul class="m-0 list-none p-0 text-sm">
                                            @foreach ($changes as $change)
                                                <li class="mb-1">
                                                    {{ $change['category'] }}:
                                                    <span class="whitespace-nowrap">{{ $money::format($change['old']) }} → {{ $money::format($change['new']) }}</span>
                                                    <span class="whitespace-nowrap">(@include('budget.partials.difference', ['difference' => $change['difference']]))</span>
                                                </li>
                                            @endforeach
                                        </ul>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="mt-4">{{ $revisions->links('partials.pagination') }}</div>
        @endif
    </section>
@endsection
