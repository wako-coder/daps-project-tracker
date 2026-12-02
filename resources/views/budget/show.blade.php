@extends('layouts.app')

@section('title', __('Budget of :project', ['project' => $project->name]))

@section('content')
    @php($money = \App\Support\Money::class)

    <p class="crumbs">
        <a href="{{ route('organizations.index') }}">{{ __('Organizations') }}</a> /
        <a href="{{ route('organizations.show', $organization) }}">{{ $organization->name }}</a> /
        <a href="{{ route('projects.index', $organization) }}">{{ __('Projects') }}</a> /
        <a href="{{ route('projects.show', [$organization, $project]) }}">{{ $project->name }}</a> /
        {{ __('Budget') }}
    </p>

    <div class="heading-row">
        <h1>
            {{ __('Budget') }}
            <span class="text-base font-normal text-muted">{{ $project->name }}</span>
            @if ($figures->isOverspent())
                <x-badge tone="danger">{{ __('Over budget') }}</x-badge>
            @endif
        </h1>
        <div class="actions">
            @if ($role->canManage())
                <a class="button" href="{{ route('budget.edit', [$organization, $project]) }}">{{ __('Revise budget') }}</a>
            @endif
            <a class="button button-quiet" href="{{ route('budget.history', [$organization, $project]) }}">{{ __('Revision history') }}</a>
            @if (Route::has('expenses.project'))
                <a class="button button-quiet" href="{{ route('expenses.project', [$organization, $project]) }}">{{ __('Expenses') }}</a>
            @endif
        </div>
    </div>

    <section class="card">
        <dl class="stats">
            <div>
                <dt>{{ __('Budget') }}</dt>
                <dd>{{ $money::format($figures->budget) }}</dd>
            </div>
            <div>
                <dt>{{ __('Spent') }} <small>{{ __('(approved expenses)') }}</small></dt>
                <dd>{{ $money::format($figures->actual) }}</dd>
            </div>
            <div>
                <dt>{{ __('Waiting for approval') }}</dt>
                <dd>{{ $money::format($figures->pending) }}</dd>
            </div>
            <div>
                <dt>{{ __('Remaining') }}</dt>
                <dd class="{{ $figures->remaining() < 0 ? 'danger' : '' }}">{{ $money::format($figures->remaining()) }}</dd>
            </div>
            <div>
                <dt>{{ __('Planned') }} <small>{{ __('(all tasks)') }}</small></dt>
                <dd class="{{ $figures->planned > $figures->budget ? 'danger' : '' }}">{{ $money::format($figures->planned) }}</dd>
            </div>
            <div>
                <dt>{{ __('Forecast') }} <small>{{ __('(spent plus tasks not done)') }}</small></dt>
                <dd class="{{ $figures->forecast() > $figures->budget ? 'danger' : '' }}">{{ $money::format($figures->forecast()) }}</dd>
            </div>
        </dl>

        <div class="bar {{ $figures->isOverspent() ? 'bar-over' : '' }}" role="img"
             aria-label="{{ __(':percent% of budget spent', ['percent' => $figures->percentUsed()]) }}">
            <span style="width: {{ min(100, $figures->percentUsed()) }}%"></span>
        </div>
        <small class="muted">
            {{ __(':percent% of budget spent', ['percent' => $figures->percentUsed()]) }}
            @if ($figures->isOverspent())
                · <strong class="danger">{{ __('Over budget by :amount', ['amount' => $money::format(-$figures->remaining())]) }}</strong>
            @endif
        </small>

        @if ($revision)
            <p class="mb-0 mt-4">
                @php($changedOn = \App\Support\Dates::format($revision->created_at->timezone(auth()->user()->timezone), time: true))
                @if ($revision->isBaseline())
                    {{ $revision->author
                        ? __('Baseline budget, set on :date by :name.', ['date' => $changedOn, 'name' => $revision->author->name])
                        : __('Baseline budget, set on :date.', ['date' => $changedOn]) }}
                @else
                    {{ $revision->author
                        ? __('Revision :version, changed on :date by :name.', ['version' => $revision->version, 'date' => $changedOn, 'name' => $revision->author->name])
                        : __('Revision :version, changed on :date.', ['version' => $revision->version, 'date' => $changedOn]) }}
                @endif
                <a href="{{ route('budget.history', [$organization, $project]) }}">{{ __('See every revision') }}</a>
            </p>
        @endif
    </section>

    <section class="card">
        <h2>{{ __('By category') }}</h2>

        @if ($rows === [])
            <p class="empty">{{ __('No budget and no expenses yet.') }}</p>
        @else
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th scope="col">{{ __('Category') }}</th>
                            <th scope="col" class="num">{{ __('Budgeted') }}</th>
                            <th scope="col" class="num">{{ __('Spent') }}</th>
                            <th scope="col" class="num">{{ __('Waiting for approval') }}</th>
                            <th scope="col" class="num">{{ __('Remaining') }}</th>
                            <th scope="col">{{ __('Share spent') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $row)
                            <tr>
                                <th scope="row" class="text-left font-normal">{{ $row['category'] }}</th>
                                <td class="num">{{ $money::format($row['budget']) }}</td>
                                <td class="num">{{ $money::format($row['actual']) }}</td>
                                <td class="num">{{ $money::format($row['pending']) }}</td>
                                <td class="num {{ $row['remaining'] < 0 ? 'danger' : '' }}">{{ $money::format($row['remaining']) }}</td>
                                <td>
                                    <div class="bar {{ $row['over'] ? 'bar-over' : '' }}" role="img"
                                         aria-label="{{ __(':percent% of this category spent', ['percent' => $row['percent']]) }}">
                                        <span style="width: {{ min(100, $row['percent']) }}%"></span>
                                    </div>
                                    <small class="muted">
                                        @if ($row['budget'] > 0)
                                            {{ __(':percent% spent', ['percent' => $row['percent']]) }}
                                        @elseif ($row['actual'] > 0)
                                            {{ __('No budget') }}
                                        @else
                                            {{ __(':percent% spent', ['percent' => 0]) }}
                                        @endif
                                        @if ($row['over'])
                                            · <strong class="danger">{{ __('Overspent') }}</strong>
                                        @endif
                                    </small>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr class="font-bold">
                            <th scope="row" class="text-left">{{ __('Total') }}</th>
                            <td class="num">{{ $money::format($totals['budget']) }}</td>
                            <td class="num">{{ $money::format($totals['actual']) }}</td>
                            <td class="num">{{ $money::format($totals['pending']) }}</td>
                            <td class="num {{ $totals['remaining'] < 0 ? 'danger' : '' }}">{{ $money::format($totals['remaining']) }}</td>
                            <td>
                                <small class="muted">{{ __(':percent% of budget spent', ['percent' => $figures->percentUsed()]) }}</small>
                            </td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        @endif
    </section>
@endsection
