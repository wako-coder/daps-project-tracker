@extends('layouts.app')

@section('title', __('Portfolio'))

@section('content')
    @php($tones = ['green' => 'bg-ok-soft', 'amber' => 'bg-warn-soft', 'red' => 'bg-error-soft'])
    @php($words = ['green' => __('Good'), 'amber' => __('Watch'), 'red' => __('Act')])
    @php($money = \App\Support\Money::class)

    <p class="crumbs">
        <a href="{{ route('organizations.index') }}">{{ __('Organizations') }}</a> /
        <a href="{{ route('organizations.show', $organization) }}">{{ $organization->name }}</a> /
        {{ __('Portfolio') }}
    </p>

    <h1>{{ __('Portfolio') }}</h1>

    <section class="card">
        <dl class="stats">
            <div><dt>{{ __('Active projects') }}</dt><dd>{{ $rows->count() }}</dd></div>
            <div><dt>{{ __('Need action') }}</dt><dd class="{{ $counts['red'] ? 'danger' : '' }}">{{ $counts['red'] }}</dd></div>
            <div><dt>{{ __('To watch') }}</dt><dd>{{ $counts['amber'] }}</dd></div>
        </dl>

        @if ($rows->isEmpty())
            <p class="empty">{{ __('No active projects.') }}</p>
        @else
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr><th>{{ __('Project') }}</th><th>{{ __('Progress') }}</th><th>{{ __('Schedule') }}</th><th>{{ __('Budget') }}</th><th>{{ __('Risks') }}</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $row)
                            @php($project = $row['project'])
                            <tr>
                                <td>
                                    <a href="{{ route('projects.show', [$organization, $project]) }}"><strong>{{ $project->name }}</strong></a>
                                    <span class="muted block text-sm">{{ $project->manager?->name ?? __('No manager') }}</span>
                                </td>
                                <td class="whitespace-nowrap">
                                    {{ $row['total'] ? intdiv($row['done'] * 100, $row['total']).'%' : '—' }}
                                    <span class="muted block text-sm">{{ __(':done of :total tasks', ['done' => $row['done'], 'total' => $row['total']]) }}</span>
                                </td>
                                <td>
                                    <span class="inline-block rounded px-2 py-0.5 text-sm {{ $tones[$row['schedule']] }}">{{ $words[$row['schedule']] }}</span>
                                    <span class="muted block text-sm">
                                        @if ($row['slip'] !== null && $row['slip'] > 0)
                                            {{ trans_choice('{1} 1 day later than planned|[2,*] :count days later than planned', $row['slip']) }}
                                        @elseif ($row['slip'] !== null)
                                            {{ __('On the baseline') }}
                                        @else
                                            {{ __('No baseline saved') }}
                                        @endif
                                        @if ($row['overdue']) · {{ trans_choice('{1} 1 task overdue|[2,*] :count tasks overdue', $row['overdue']) }} @endif
                                    </span>
                                </td>
                                <td>
                                    <span class="inline-block rounded px-2 py-0.5 text-sm {{ $tones[$row['budget']] }}">{{ $words[$row['budget']] }}</span>
                                    <span class="muted block text-sm">
                                        @if ($row['percent'] !== null)
                                            {{ __(':percent% of :budget spent', ['percent' => $row['percent'], 'budget' => $money::format($row['budget_santim'])]) }}
                                        @else
                                            {{ __('No budget set') }}
                                        @endif
                                        @if ($row['cpi'] !== null) · CPI {{ $row['cpi'] }} @endif
                                    </span>
                                </td>
                                <td>
                                    <span class="inline-block rounded px-2 py-0.5 text-sm {{ $tones[$row['risks']] }}">{{ $words[$row['risks']] }}</span>
                                    <span class="muted block text-sm">
                                        <a href="{{ route('risks.index', [$organization, $project]) }}">{{ __(':high high, :medium medium', ['high' => $row['high_risks'], 'medium' => $row['medium_risks']]) }}</a>
                                    </span>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        <details class="mt-3 text-sm">
            <summary>{{ __('How the lights are decided') }}</summary>
            <ul class="muted">
                <li>{{ __('Schedule: Act when the finish is more than a week later than the saved baseline, or a task is more than a week overdue. Watch for any slip or overdue task.') }}</li>
                <li>{{ __('Budget: Act when more is spent than budgeted, or CPI is under 0.85. Watch from 90% of the budget, or a CPI under 1. CPI is the value of the work done divided by what it cost.') }}</li>
                <li>{{ __('Risks: Act with an open high risk (score 15 or more). Watch with a medium one (8 to 14).') }}</li>
            </ul>
        </details>
    </section>
@endsection
