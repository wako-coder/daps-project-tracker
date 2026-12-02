@extends('layouts.app')

@section('title', __('Dashboard'))

@section('content')
    @php($money = \App\Support\Money::class)
    @php($data = \App\Support\Organizations\DashboardData::class)
    @php($tones = ['active' => 'ok', 'completed' => 'strong'])
    @php($timezone = auth()->user()->timezone ?: config('app.timezone'))

    <p class="crumbs">
        <a href="{{ route('organizations.index') }}">{{ __('Organizations') }}</a> /
        <a href="{{ route('organizations.show', $organization) }}">{{ $organization->name }}</a> /
        {{ __('Dashboard') }}
    </p>

    <h1>{{ __('Dashboard') }}</h1>

    @include('dashboard.partials.getting-started')

    <section class="card" aria-labelledby="dashboard-totals">
        <h2 id="dashboard-totals">{{ __('Where the money stands') }}</h2>

        <dl class="stats" data-block="totals">
            <div>
                <dt>{{ __('Total budget') }}</dt>
                <dd>{{ $money::format($totals['budget']) }}</dd>
            </div>
            <div>
                <dt>{{ __('Total spent') }} <small>{{ __('(approved expenses)') }}</small></dt>
                <dd>{{ $money::format($totals['spent']) }}</dd>
            </div>
            <div>
                <dt>{{ __('Total waiting for approval') }}</dt>
                <dd>{{ $money::format($totals['pending']) }}</dd>
            </div>
            <div>
                <dt>{{ __('Total remaining') }}</dt>
                <dd class="{{ $totals['remaining'] < 0 ? 'danger' : '' }}">{{ $money::format($totals['remaining']) }}</dd>
            </div>
            <div>
                <dt>{{ __('Active projects') }}</dt>
                <dd>{{ $totals['active'] }}</dd>
            </div>
        </dl>

        <p class="muted mb-0">{{ __('Archived projects are not counted.') }}</p>
    </section>

    <section class="card" aria-labelledby="dashboard-projects">
        <h2 id="dashboard-projects">{{ __('Projects by budget used') }}</h2>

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

            <p class="mt-4 mb-0">
                @if ($totals['projects'] > $projects->count())
                    {{ __('Showing the :shown projects that have used most of their budget, of :total.', ['shown' => $projects->count(), 'total' => $totals['projects']]) }}
                @endif
                <a href="{{ route('projects.index', $organization) }}">{{ __('All projects') }}</a>
            </p>
        @endif
    </section>

    <section class="card" aria-labelledby="dashboard-over">
        <h2 id="dashboard-over">{{ __('Over budget') }}</h2>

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
        <p class="muted">{{ __('Not over yet, but spent plus the estimates of the tasks not yet done is more than the budget.') }}</p>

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

    @if ($manages)
        <section class="card" aria-labelledby="dashboard-waiting" data-block="waiting">
            <h2 id="dashboard-waiting">{{ __('Waiting for approval') }}</h2>

            @if ($waiting['count'] === 0)
                <p class="empty mb-0">{{ __('No expenses are waiting for approval.') }}</p>
            @else
                <p>
                    {{ trans_choice(':count expense is waiting for your decision, :amount in total.|:count expenses are waiting for your decision, :amount in total.', $waiting['count'], ['count' => $waiting['count'], 'amount' => $money::format($waiting['total'])]) }}
                    @if (Route::has('expenses.index'))
                        <a href="{{ route('expenses.index', [$organization, 'status' => 'submitted']) }}">{{ __('Review expenses') }}</a>
                    @endif
                </p>

                <h3>{{ __('Waiting longest') }}</h3>
                <div class="table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th>{{ __('Submitted') }}</th>
                                <th>{{ __('Project') }}</th>
                                <th>{{ __('Vendor') }}</th>
                                <th>{{ __('Submitted by') }}</th>
                                <th class="num">{{ __('Amount') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($waiting['oldest'] as $expense)
                                <tr>
                                    <td class="whitespace-nowrap">
                                        @if ($expense->submitted_at)
                                            <time datetime="{{ $expense->submitted_at->toIso8601String() }}">{{ \App\Support\Dates::format($expense->submitted_at->timezone($timezone)) }}</time>
                                        @else
                                            —
                                        @endif
                                    </td>
                                    <td><a href="{{ Route::has('expenses.show') ? route('expenses.show', [$organization, $expense]) : route('projects.show', [$organization, $expense->project_id]) }}">{{ $expense->project->name }}</a></td>
                                    <td>{{ $expense->vendor ?: '—' }}</td>
                                    <td>{{ $expense->submitter?->name ?? '—' }}</td>
                                    <td class="num">{{ $money::format($expense->amount_santim) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    @else
        <section class="card" aria-labelledby="dashboard-my-expenses" data-block="my-expenses">
            <h2 id="dashboard-my-expenses">{{ __('My expenses waiting or rejected') }}</h2>

            @if ($myExpenses->isEmpty())
                <p class="empty mb-0">{{ __('None of your expenses is waiting for approval or rejected.') }}</p>
            @else
                <div class="table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th>{{ __('Date') }}</th>
                                <th>{{ __('Project') }}</th>
                                <th>{{ __('Vendor') }}</th>
                                <th>{{ __('Status') }}</th>
                                <th class="num">{{ __('Amount') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($myExpenses as $expense)
                                <tr>
                                    <td class="whitespace-nowrap"><time datetime="{{ $expense->spent_on->toDateString() }}">{{ \App\Support\Dates::format($expense->spent_on) }}</time></td>
                                    <td><a href="{{ Route::has('expenses.show') ? route('expenses.show', [$organization, $expense]) : route('projects.show', [$organization, $expense->project_id]) }}">{{ $expense->project->name }}</a></td>
                                    <td>{{ $expense->vendor ?: '—' }}</td>
                                    <td>
                                        <x-badge :tone="$expense->status === \App\Enums\ExpenseStatus::Rejected ? 'danger' : null">{{ $expense->status->label() }}</x-badge>
                                        @if ($expense->status === \App\Enums\ExpenseStatus::Rejected && $expense->rejection_reason)
                                            <small class="muted">{{ $expense->rejection_reason }}</small>
                                        @endif
                                    </td>
                                    <td class="num">{{ $money::format($expense->amount_santim) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @if (Route::has('expenses.index'))
                    <p class="mt-4 mb-0"><a href="{{ route('expenses.index', $organization) }}">{{ __('All expenses') }}</a></p>
                @endif
            @endif
        </section>
    @endif

    <section class="card" aria-labelledby="dashboard-tasks" data-block="my-tasks">
        <h2 id="dashboard-tasks">{{ __('My tasks: overdue or due in the next 7 days') }}</h2>

        @if ($myTasks->isEmpty())
            <p class="empty mb-0">{{ __('None of your tasks is overdue or due in the next 7 days.') }}</p>
        @else
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>{{ __('Task') }}</th>
                            <th>{{ __('Project') }}</th>
                            <th>{{ __('Due date') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($myTasks as $task)
                            <tr>
                                <td class="min-w-48">
                                    <span class="muted whitespace-nowrap text-sm">{{ $task->reference() }}</span>
                                    <a href="{{ route('tasks.show', [$organization, $task->project_id, $task]) }}">{{ $task->title }}</a>
                                </td>
                                <td>{{ $task->project->name }}</td>
                                <td>@include('tasks.partials.due', ['task' => $task])</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if (Route::has('tasks.mine'))
                <p class="mt-4 mb-0"><a href="{{ route('tasks.mine', $organization) }}">{{ __('All my tasks') }}</a></p>
            @endif
        @endif
    </section>

    <section class="card" aria-labelledby="dashboard-months" data-block="months">
        <h2 id="dashboard-months">{{ __('Spending in the last six months') }}</h2>
        <p class="muted">{{ __('Approved and paid expenses, by the month they were spent in.') }}</p>

        {{-- A bar chart that is also its own table: every bar has its month and amount as text beside it. --}}
        @php($highest = max(1, ...array_column($months, 'amount')))
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>{{ __('Month') }}</th>
                        <th class="w-full"><span class="sr-only">{{ __('Share of the highest month') }}</span></th>
                        <th class="num">{{ __('Spent') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($months as $month)
                        <tr data-month="{{ $month['month'] }}">
                            <th scope="row" class="whitespace-nowrap font-normal"><time datetime="{{ $month['month'] }}">{{ $month['label'] }}</time></th>
                            <td class="min-w-[120px]">
                                <div class="bar rounded-none" aria-hidden="true">
                                    <span style="width: {{ intdiv(max(0, $month['amount']) * 100, $highest) }}%"></span>
                                </div>
                            </td>
                            <td class="num {{ $month['amount'] < 0 ? 'danger' : '' }}">{{ $money::format($month['amount']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>
@endsection
