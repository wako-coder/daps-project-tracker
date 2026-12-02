{{-- The portfolio summary's content: used by the screen page and by the PDF. --}}
@php($money = \App\Support\Money::class)

<section class="card">
    <p class="muted">
        {{ $report->includeArchived ? __('All projects, archived ones included.') : __('Archived projects are left out.') }}
        {{ __('Date of report') }}: {{ \Illuminate\Support\Carbon::parse($report->date)->format('j M Y') }}
    </p>

    @if ($report->rows->isEmpty())
        <p class="empty">{{ __('There are no projects to report on.') }}</p>
    @else
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>{{ __('Code') }}</th>
                        <th>{{ __('Project') }}</th>
                        <th>{{ __('Status') }}</th>
                        <th>{{ __('Manager') }}</th>
                        <th class="num">{{ __('Budget') }}</th>
                        <th class="num">{{ __('Spent') }}</th>
                        <th class="num">{{ __('Waiting for approval') }}</th>
                        <th class="num">{{ __('Remaining') }}</th>
                        <th class="num">{{ __('Percent used') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($report->rows as $row)
                        <tr>
                            <td>{{ $row['code'] }}</td>
                            <td>{{ $row['name'] }}</td>
                            <td>{{ $row['status'] }}</td>
                            <td>{{ $row['manager'] ?? '—' }}</td>
                            <td class="num">{{ $money::format($row['budget']) }}</td>
                            <td class="num">{{ $money::format($row['spent']) }}</td>
                            <td class="num">{{ $money::format($row['pending']) }}</td>
                            <td @class(['num', 'danger' => $row['remaining'] < 0])>{{ $money::format($row['remaining']) }}</td>
                            <td @class(['num', 'danger' => $row['remaining'] < 0])>{{ $row['percent'] }}%</td>
                        </tr>
                    @endforeach
                    <tr class="total font-bold">
                        <td colspan="4">{{ __('Total') }}</td>
                        <td class="num">{{ $money::format($report->totals['budget']) }}</td>
                        <td class="num">{{ $money::format($report->totals['spent']) }}</td>
                        <td class="num">{{ $money::format($report->totals['pending']) }}</td>
                        <td @class(['num', 'danger' => $report->totals['remaining'] < 0])>{{ $money::format($report->totals['remaining']) }}</td>
                        <td class="num">{{ $report->totals['percent'] }}%</td>
                    </tr>
                </tbody>
            </table>
        </div>
    @endif
</section>
