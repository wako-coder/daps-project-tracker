{{-- The project budget report's content: used by the screen page and by the PDF, so both show the same thing. --}}
@php($money = \App\Support\Money::class)
@php($project = $report->project)
@php($figures = $report->figures)

<section class="card">
    <h2>{{ $project->name }} <span class="muted">({{ $project->code }})</span></h2>

    <dl class="stats">
        <div><dt>{{ __('Organization') }}</dt><dd>{{ $report->organization->name }}</dd></div>
        <div><dt>{{ __('Status') }}</dt><dd>{{ $project->status->label() }}</dd></div>
        <div><dt>{{ __('Start date') }}</dt><dd>{{ \App\Support\Dates::format($project->start_date) ?? '—' }}</dd></div>
        <div><dt>{{ __('End date') }}</dt><dd>{{ \App\Support\Dates::format($project->end_date) ?? '—' }}</dd></div>
        <div><dt>{{ __('Manager') }}</dt><dd>{{ $project->manager?->name ?? '—' }}</dd></div>
        <div><dt>{{ __('Client') }}</dt><dd>{{ $project->client_name ?: '—' }}</dd></div>
        <div><dt>{{ __('Date of report') }}</dt><dd>{{ \Illuminate\Support\Carbon::parse($report->date)->format('j M Y') }}</dd></div>
        <div><dt>{{ __('Budget revision') }}</dt><dd>{{ $report->revision() }}</dd></div>
    </dl>
</section>

<section class="card">
    <h2>{{ __('Figures') }}</h2>

    <dl class="stats">
        <div><dt>{{ __('Budget') }}</dt><dd>{{ $money::format($figures->budget) }}</dd></div>
        <div><dt>{{ __('Spent') }}</dt><dd>{{ $money::format($figures->actual) }}</dd></div>
        <div><dt>{{ __('Waiting for approval') }}</dt><dd>{{ $money::format($figures->pending) }}</dd></div>
        <div><dt>{{ __('Remaining') }}</dt><dd @class(['danger' => $figures->remaining() < 0])>{{ $money::format($figures->remaining()) }}</dd></div>
        <div><dt>{{ __('Planned') }}</dt><dd>{{ $money::format($figures->planned) }}</dd></div>
        <div><dt>{{ __('Forecast') }}</dt><dd @class(['danger' => $figures->forecast() > $figures->budget])>{{ $money::format($figures->forecast()) }}</dd></div>
        <div><dt>{{ __('Percent used') }}</dt><dd @class(['danger' => $figures->isOverspent()])>{{ $figures->percentUsed() }}%</dd></div>
    </dl>
</section>

<section class="card">
    <h2>{{ __('Budget by category') }}</h2>

    @if ($report->categories === [])
        <p class="empty">{{ __('No budget has been set and nothing has been spent.') }}</p>
    @else
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>{{ __('Category') }}</th>
                        <th class="num">{{ __('Baseline') }}</th>
                        <th class="num">{{ __('Current budget') }}</th>
                        <th class="num">{{ __('Spent') }}</th>
                        <th class="num">{{ __('Waiting for approval') }}</th>
                        <th class="num">{{ __('Remaining') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($report->categories as $row)
                        <tr>
                            <td>{{ $row['category'] }}</td>
                            <td class="num">{{ $money::format($row['baseline']) }}</td>
                            <td class="num">{{ $money::format($row['budget']) }}</td>
                            <td class="num">{{ $money::format($row['actual']) }}</td>
                            <td class="num">{{ $money::format($row['pending']) }}</td>
                            <td @class(['num', 'danger' => $row['remaining'] < 0])>{{ $money::format($row['remaining']) }}</td>
                        </tr>
                    @endforeach
                    <tr class="total font-bold">
                        <td>{{ __('Total') }}</td>
                        <td class="num">{{ $money::format($report->baselineTotal) }}</td>
                        <td class="num">{{ $money::format($figures->budget) }}</td>
                        <td class="num">{{ $money::format($figures->actual) }}</td>
                        <td class="num">{{ $money::format($figures->pending) }}</td>
                        <td @class(['num', 'danger' => $figures->remaining() < 0])>{{ $money::format($figures->remaining()) }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    @endif
</section>

<section class="card">
    <h2>{{ __('Expenses counted as spent') }}</h2>
    <p class="muted text-sm">{{ __('Approved and paid expenses. A correction is a row of its own.') }}</p>

    @if ($report->expenses->isEmpty())
        <p class="empty">{{ __('No approved or paid expenses yet.') }}</p>
    @else
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>{{ __('Date') }}</th>
                        <th>{{ __('Category') }}</th>
                        <th>{{ __('Vendor') }}</th>
                        <th>{{ __('Reference') }}</th>
                        <th>{{ __('Description') }}</th>
                        <th>{{ __('Approved by') }}</th>
                        <th class="num">{{ __('Amount') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($report->expenses as $expense)
                        <tr>
                            <td class="whitespace-nowrap">{{ \App\Support\Dates::format($expense->spent_on) }}</td>
                            <td>{{ $expense->category?->name }}</td>
                            <td>{{ $expense->vendor }}</td>
                            <td>{{ $expense->reference_no }}</td>
                            <td>{{ \App\Reports\ProjectBudgetReport::describe($expense) }}</td>
                            <td>{{ $expense->decider?->name }}</td>
                            <td @class(['num', 'danger' => $expense->amount_santim < 0])>{{ $money::format($expense->amount_santim) }}</td>
                        </tr>
                    @endforeach
                    <tr class="total font-bold">
                        <td colspan="6">{{ __('Total spent') }}</td>
                        <td class="num">{{ $money::format($report->expensesTotal) }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    @endif
</section>
