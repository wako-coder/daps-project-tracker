@extends('layouts.app')

@section('title', __('Dashboard'))

{{--
    The organization's dashboard, and where the app opens after log-in. Top to
    bottom: a greeting, the money in five figures, first steps (while any is
    left), spending by month beside budget health, what needs doing, then the
    projects by budget used. Each block keeps a data-block name for the tests.
--}}
@section('content')
    @php($money = \App\Support\Money::class)
    @php($data = \App\Support\Organizations\DashboardData::class)
    @php($tones = ['active' => 'ok', 'completed' => 'strong'])
    @php($timezone = auth()->user()->timezone ?: config('app.timezone'))
    @php($now = now($timezone))
    @php($hour = (int) $now->format('G'))
    @php($firstName = \Illuminate\Support\Str::before(trim(auth()->user()->name), ' ') ?: auth()->user()->name)
    @php($usedPercent = $totals['budget'] > 0 ? intdiv(max(0, $totals['spent']) * 100, $totals['budget']) : 0)
    @php($overCount = $overspent->count())
    @php($forecastCount = $forecastOver->count())
    @php($onTrack = max(0, $totals['projects'] - $overCount - $forecastCount))

    <div class="mb-6 flex flex-wrap items-end justify-between gap-4">
        <div>
            <p class="muted m-0 text-sm">{{ $now->translatedFormat('l') }}, {{ \App\Support\Dates::format($now) }}</p>
            <h1 class="mb-0 mt-1">{{ $hour < 12 ? __('Good morning, :name', ['name' => $firstName]) : ($hour < 17 ? __('Good afternoon, :name', ['name' => $firstName]) : __('Good evening, :name', ['name' => $firstName])) }}</h1>
        </div>
        <div class="actions">
            @if (Route::has('expenses.index'))
                <a class="button button-quiet" href="{{ route('expenses.index', $organization) }}">{{ __('Expenses') }}</a>
            @endif
            @if ($manages)
                <a class="button" href="{{ route('projects.create', $organization) }}">{{ __('New project') }}</a>
            @endif
        </div>
    </div>

    <h2 class="sr-only" id="dashboard-totals">{{ __('Where the money stands') }}</h2>
    <dl class="kpis" data-block="totals" aria-labelledby="dashboard-totals">
        <div class="kpi">
            <dt>{{ __('Total budget') }}</dt>
            <dd>{{ $money::format($totals['budget']) }}</dd>
            <p class="kpi-note">{{ __('Archived projects are not counted.') }}</p>
        </div>
        <div class="kpi">
            <dt>{{ __('Total spent') }} <small>{{ __('(approved expenses)') }}</small></dt>
            <dd>{{ $money::format($totals['spent']) }}</dd>
            <p class="kpi-note">{{ __(':percent% of the budget', ['percent' => $usedPercent]) }}</p>
        </div>
        <div class="kpi">
            <dt>{{ __('Total waiting for approval') }}</dt>
            <dd>{{ $money::format($totals['pending']) }}</dd>
            @if ($manages && $waiting['count'] > 0 && Route::has('expenses.index'))
                <p class="kpi-note"><a href="{{ route('expenses.index', [$organization, 'status' => 'submitted']) }}">{{ trans_choice(':count expense to review|:count expenses to review', $waiting['count']) }}</a></p>
            @else
                <p class="kpi-note">{{ __('Nothing to review') }}</p>
            @endif
        </div>
        <div class="kpi">
            <dt>{{ __('Total remaining') }}</dt>
            <dd{!! $totals['remaining'] < 0 ? ' class="danger"' : '' !!}>{{ $money::format($totals['remaining']) }}</dd>
            <p class="kpi-note">{{ __('Budget less what is spent') }}</p>
        </div>
        <div class="kpi">
            <dt>{{ __('Active projects') }}</dt>
            <dd>{{ $totals['active'] }}</dd>
            <p class="kpi-note">{{ trans_choice(':count project in all|:count projects in all', $totals['projects']) }}</p>
        </div>
    </dl>

    @include('dashboard.partials.getting-started')

    <div class="grid gap-5 lg:grid-cols-3">
        <section class="card lg:col-span-2" aria-labelledby="dashboard-months" data-block="months">
            <h2 id="dashboard-months">{{ __('Spending in the last six months') }}</h2>
            <p class="muted text-sm">{{ __('Approved and paid expenses, by the month they were spent in.') }}</p>

            {{-- Columns with their month and amount as text, so the chart reads without the picture. --}}
            @php($highest = max(1, ...array_column($months, 'amount')))
            <ol class="col-chart">
                @foreach ($months as $month)
                    <li data-month="{{ $month['month'] }}">
                        <time datetime="{{ $month['month'] }}" class="col-label">{{ $month['label'] }}</time>
                        <span class="col-track" aria-hidden="true"><span class="col-bar" style="height: {{ intdiv(max(0, $month['amount']) * 100, $highest) }}%"></span></span>
                        <span class="col-value {{ $month['amount'] < 0 ? 'danger' : '' }}">{{ $money::format($month['amount']) }}</span>
                    </li>
                @endforeach
            </ol>
        </section>

        <section class="card" aria-labelledby="dashboard-health">
            <h2 id="dashboard-health">{{ __('Budget health') }}</h2>
            @if ($totals['projects'] === 0)
                <p class="empty mb-0">{{ __('No projects yet.') }}</p>
            @else
                <div class="health-bar" aria-hidden="true">
                    @foreach ([['over', $overCount], ['forecast', $forecastCount], ['ok', $onTrack]] as [$kind, $count])
                        @if ($count > 0)
                            <span class="health-{{ $kind }}" style="flex: {{ $count }}"></span>
                        @endif
                    @endforeach
                </div>
                <ul class="health-legend">
                    <li><span class="dot health-over"></span>{{ __('Over budget') }}<strong>{{ $overCount }}</strong></li>
                    <li><span class="dot health-forecast"></span>{{ __('Forecast to go over') }}<strong>{{ $forecastCount }}</strong></li>
                    <li><span class="dot health-ok"></span>{{ __('Within budget') }}<strong>{{ $onTrack }}</strong></li>
                </ul>
                <p class="muted mb-0 text-sm"><a href="#dashboard-over">{{ __('See which projects') }}</a></p>
            @endif
        </section>
    </div>

    <div class="grid gap-5 lg:grid-cols-2">
        @if ($manages)
            <section class="card" aria-labelledby="dashboard-waiting" data-block="waiting">
                <h2 id="dashboard-waiting">{{ __('Waiting for approval') }}</h2>

                @if ($waiting['count'] === 0)
                    <p class="empty mb-0">{{ __('No expenses are waiting for approval.') }}</p>
                @else
                    <p class="text-sm">
                        {{ trans_choice(':count expense is waiting for your decision, :amount in total.|:count expenses are waiting for your decision, :amount in total.', $waiting['count'], ['count' => $waiting['count'], 'amount' => $money::format($waiting['total'])]) }}
                        @if (Route::has('expenses.index'))
                            <a href="{{ route('expenses.index', [$organization, 'status' => 'submitted']) }}">{{ __('Review expenses') }}</a>
                        @endif
                    </p>

                    <ul class="row-list">
                        @foreach ($waiting['oldest'] as $expense)
                            <li>
                                <span class="min-w-0">
                                    <a href="{{ Route::has('expenses.show') ? route('expenses.show', [$organization, $expense]) : route('projects.show', [$organization, $expense->project_id]) }}">{{ $expense->vendor ?: $expense->project->name }}</a>
                                    <small class="muted block truncate">{{ $expense->project->name }} · {{ $expense->submitter?->name ?? '—' }}
                                        @if ($expense->submitted_at)
                                            · <time datetime="{{ $expense->submitted_at->toIso8601String() }}">{{ \App\Support\Dates::format($expense->submitted_at->timezone($timezone)) }}</time>
                                        @endif
                                    </small>
                                </span>
                                <span class="num font-semibold">{{ $money::format($expense->amount_santim) }}</span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        @else
            <section class="card" aria-labelledby="dashboard-my-expenses" data-block="my-expenses">
                <h2 id="dashboard-my-expenses">{{ __('My expenses waiting or rejected') }}</h2>

                @if ($myExpenses->isEmpty())
                    <p class="empty mb-0">{{ __('None of your expenses is waiting for approval or rejected.') }}</p>
                @else
                    <ul class="row-list">
                        @foreach ($myExpenses as $expense)
                            <li>
                                <span class="min-w-0">
                                    <a href="{{ Route::has('expenses.show') ? route('expenses.show', [$organization, $expense]) : route('projects.show', [$organization, $expense->project_id]) }}">{{ $expense->vendor ?: $expense->project->name }}</a>
                                    <x-badge :tone="$expense->status === \App\Enums\ExpenseStatus::Rejected ? 'danger' : null">{{ $expense->status->label() }}</x-badge>
                                    <small class="muted block">{{ $expense->project->name }} · <time datetime="{{ $expense->spent_on->toDateString() }}">{{ \App\Support\Dates::format($expense->spent_on) }}</time></small>
                                    @if ($expense->status === \App\Enums\ExpenseStatus::Rejected && $expense->rejection_reason)
                                        <small class="muted block">{{ $expense->rejection_reason }}</small>
                                    @endif
                                </span>
                                <span class="num font-semibold">{{ $money::format($expense->amount_santim) }}</span>
                            </li>
                        @endforeach
                    </ul>

                    @if (Route::has('expenses.index'))
                        <p class="mb-0 mt-3 text-sm"><a href="{{ route('expenses.index', $organization) }}">{{ __('All expenses') }}</a></p>
                    @endif
                @endif
            </section>
        @endif

        <section class="card" aria-labelledby="dashboard-tasks" data-block="my-tasks">
            <h2 id="dashboard-tasks">{{ __('My tasks: overdue or due in the next 7 days') }}</h2>

            @if ($myTasks->isEmpty())
                <p class="empty mb-0">{{ __('None of your tasks is overdue or due in the next 7 days.') }}</p>
            @else
                <ul class="row-list">
                    @foreach ($myTasks as $task)
                        <li>
                            <span class="min-w-0">
                                <a href="{{ route('tasks.show', [$organization, $task->project_id, $task]) }}">{{ $task->title }}</a>
                                <small class="muted block truncate">{{ $task->reference() }} · {{ $task->project->name }}</small>
                            </span>
                            <span class="shrink-0 text-sm">@include('tasks.partials.due', ['task' => $task])</span>
                        </li>
                    @endforeach
                </ul>

                @if (Route::has('tasks.mine'))
                    <p class="mb-0 mt-3 text-sm"><a href="{{ route('tasks.mine', $organization) }}">{{ __('All my tasks') }}</a></p>
                @endif
            @endif
        </section>
    </div>

    <section class="card" aria-labelledby="dashboard-projects">
        <div class="mb-3 flex flex-wrap items-baseline justify-between gap-2">
            <h2 id="dashboard-projects" class="mb-0">{{ __('Projects by budget used') }}</h2>
            @if ($projects->isNotEmpty())
                <a class="text-sm" href="{{ route('projects.index', $organization) }}">{{ __('All projects') }}</a>
            @endif
        </div>

        @if ($projects->isEmpty())
            <p class="empty mb-0">{{ __('No projects yet.') }}</p>
        @else
            <div class="table-wrap">
                <table class="min-w-[820px]">
                    <thead>
                        <tr>
                            <th>{{ __('Project') }}</th>
                            <th>{{ __('Status') }}</th>
                            <th class="num">{{ __('Budget') }}</th>
                            <th class="num">{{ __('Spent') }}</th>
                            <th class="num">{{ __('Waiting for approval') }}</th>
                            <th class="num">{{ __('Remaining') }}</th>
                            <th>{{ __('Spent vs budget') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($projects as $project)
                            <tr>
                                <td><a href="{{ route('projects.show', [$organization, $project]) }}">{{ $project->name }}</a></td>
                                <td><x-badge :tone="$tones[$project->status->value] ?? null">{{ $project->status->label() }}</x-badge></td>
                                <td class="num">{{ $money::format($project->budget_santim) }}</td>
                                <td class="num">{{ $money::format($project->spent()) }}</td>
                                <td class="num">{{ $money::format($project->pending()) }}</td>
                                <td class="num {{ $project->spent() > $project->budget_santim ? 'danger' : '' }}">{{ $money::format($project->budget_santim - $project->spent()) }}</td>
                                <td class="min-w-[140px]">
                                    @include('partials.budget-bar', ['project' => $project])
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if ($totals['projects'] > $projects->count())
                <p class="muted mb-0 mt-3 text-sm">{{ __('Showing the :shown projects that have used most of their budget, of :total.', ['shown' => $projects->count(), 'total' => $totals['projects']]) }}</p>
            @endif
        @endif
    </section>

    <section class="card" aria-labelledby="dashboard-over-title" id="dashboard-over">
        <h2 id="dashboard-over-title">{{ __('Over budget') }}</h2>

        @if ($overspent->isEmpty())
            <p class="empty">{{ __('No project is over budget.') }}</p>
        @else
            <div class="table-wrap" data-block="overspent">
                <table>
                    <thead>
                        <tr>
                            <th>{{ __('Project') }}</th>
                            <th class="num">{{ __('Budget') }}</th>
                            <th class="num">{{ __('Spent') }}</th>
                            <th class="num">{{ __('Over by') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($overspent as $project)
                            <tr>
                                <td><a href="{{ route('projects.show', [$organization, $project]) }}">{{ $project->name }}</a></td>
                                <td class="num">{{ $money::format($project->budget_santim) }}</td>
                                <td class="num">{{ $money::format($project->spent()) }}</td>
                                <td class="num danger">{{ $money::format($project->spent() - $project->budget_santim) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        <h3 id="dashboard-forecast">{{ __('Forecast to go over budget') }}</h3>
        <p class="muted text-sm">{{ __('Not over yet, but spent plus the estimates of the tasks not yet done is more than the budget.') }}</p>

        @if ($forecastOver->isEmpty())
            <p class="empty mb-0">{{ __('No project is forecast to go over budget.') }}</p>
        @else
            <div class="table-wrap" data-block="forecast">
                <table>
                    <thead>
                        <tr>
                            <th>{{ __('Project') }}</th>
                            <th class="num">{{ __('Budget') }}</th>
                            <th class="num">{{ __('Spent') }}</th>
                            <th class="num">{{ __('Forecast') }}</th>
                            <th class="num">{{ __('Over by') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($forecastOver as $project)
                            <tr>
                                <td><a href="{{ route('projects.show', [$organization, $project]) }}">{{ $project->name }}</a></td>
                                <td class="num">{{ $money::format($project->budget_santim) }}</td>
                                <td class="num">{{ $money::format($project->spent()) }}</td>
                                <td class="num">{{ $money::format($data::forecast($project)) }}</td>
                                <td class="num danger">{{ $money::format($data::forecast($project) - $project->budget_santim) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
@endsection
