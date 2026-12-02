{{-- The earned value report's content: used by the screen page and by the PDF. --}}
@php($money = \App\Support\Money::class)
@php($date = fn (string $day) => \Illuminate\Support\Carbon::parse($day)->format('j M Y'))

<section class="card">
    <h2>{{ $report->project->name }} <span class="muted">({{ $report->project->code }})</span></h2>

    <dl class="stats">
        <div><dt>{{ __('As of') }}</dt><dd>{{ $date($report->asOf) }}</dd></div>
        <div><dt>{{ __('Date of report') }}</dt><dd>{{ $date($report->date) }}</dd></div>
        <div><dt>{{ __('Estimated cost of all tasks') }}</dt><dd>{{ $money::format($report->budgetAtCompletion) }}</dd></div>
    </dl>

    <p class="muted text-sm">{{ __('Method: a task\'s weight is its estimated cost. A task to do counts 0%, in progress 50%, done 100%. The as-of date decides which tasks were due; the work done and the money spent are as recorded now.') }}</p>
</section>

<section class="card">
    <h2>{{ __('Figures') }}</h2>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>{{ __('Figure') }}</th>
                    <th class="num">{{ __('Value') }}</th>
                    <th>{{ __('What it means') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($report->figures() as $figure)
                    <tr>
                        <td>{{ $figure['name'] }}</td>
                        <td @class(['num', 'font-bold', 'danger' => $figure['negative']])><strong>{{ $figure['value'] }}</strong></td>
                        <td class="muted">{{ $figure['meaning'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</section>

<section class="card">
    <h2>{{ __('Tasks') }}</h2>

    @if ($report->tasks->isEmpty())
        <p class="empty">{{ __('This project has no tasks yet.') }}</p>
    @else
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>{{ __('Task') }}</th>
                        <th>{{ __('Status') }}</th>
                        <th>{{ __('Due') }}</th>
                        <th class="num">{{ __('Estimated cost') }}</th>
                        <th class="num">{{ __('Progress') }}</th>
                        <th class="num">{{ __('Planned by the as-of date') }}</th>
                        <th class="num">{{ __('Earned') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($report->tasks as $row)
                        <tr>
                            <td>{{ $row['task']->reference() }} {{ $row['task']->title }}</td>
                            <td>{{ $row['task']->status->label() }}</td>
                            <td class="whitespace-nowrap">{{ $row['task']->due_date?->format('j M Y') ?? __('Not scheduled') }}</td>
                            <td class="num">{{ $money::format($row['estimate']) }}</td>
                            <td class="num">{{ $row['halves'] * 50 }}%</td>
                            <td class="num">{{ $money::format($row['planned'] ? $row['estimate'] : 0) }}</td>
                            <td class="num">{{ $money::format(\App\Reports\EarnedValue::half($row['estimate'] * $row['halves'])) }}</td>
                        </tr>
                    @endforeach
                    <tr class="total font-bold">
                        <td colspan="3">{{ __('Total') }}</td>
                        <td class="num">{{ $money::format($report->budgetAtCompletion) }}</td>
                        <td></td>
                        <td class="num">{{ $money::format($report->plannedValue) }}</td>
                        <td class="num">{{ $money::format($report->earnedValue()) }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    @endif
</section>

@if ($report->notScheduled()->isNotEmpty())
    <section class="card">
        <h2>{{ __('Not scheduled') }}</h2>
        <p class="muted text-sm">{{ __('These tasks have no due date, so they are left out of planned value. Give them a due date to include them.') }}</p>

        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>{{ __('Task') }}</th>
                        <th>{{ __('Status') }}</th>
                        <th class="num">{{ __('Estimated cost') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($report->notScheduled() as $row)
                        <tr>
                            <td>{{ $row['task']->reference() }} {{ $row['task']->title }}</td>
                            <td>{{ $row['task']->status->label() }}</td>
                            <td class="num">{{ $money::format($row['estimate']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>
@endif
