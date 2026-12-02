@extends('layouts.app')

@section('title', $ledger->title())

@section('content')
    @php($money = \App\Support\Money::class)
    @php($date = fn (string $day) => \Illuminate\Support\Carbon::parse($day)->format('j M Y'))

    <p class="crumbs">
        <a href="{{ route('organizations.index') }}">{{ __('Organizations') }}</a> /
        <a href="{{ route('organizations.show', $organization) }}">{{ $organization->name }}</a> /
        <a href="{{ route('reports.index', $organization) }}">{{ __('Reports') }}</a> /
        {{ $ledger->title() }}
    </p>

    <div class="heading-row">
        <h1>{{ $ledger->title() }}</h1>
        <form method="POST" action="{{ route('reports.exports.store', $organization) }}" class="actions">
            @csrf
            @foreach ($ledger->filters as $name => $value)
                @if ($value !== null)
                    <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                @endif
            @endforeach
            <button type="submit" name="format" value="xlsx" class="button button-quiet">{{ __('Export to Excel') }}</button>
            <button type="submit" name="format" value="csv" class="button button-quiet">{{ __('Export to CSV') }}</button>
        </form>
    </div>

    <section class="card">
        <p class="muted">{{ __('Expenses dated :from to :to.', ['from' => $date($ledger->filters['from']), 'to' => $date($ledger->filters['to'])]) }}</p>

        <dl class="stats">
            <div><dt>{{ __('Rows') }}</dt><dd>{{ number_format($totals['count']) }}</dd></div>
            <div><dt>{{ __('Total of all rows') }}</dt><dd>{{ $money::format($totals['all']) }}</dd></div>
            <div><dt>{{ __('Total spent (approved and paid)') }}</dt><dd>{{ $money::format($totals['spent']) }}</dd></div>
        </dl>

        @if ($expenses->isEmpty())
            <p class="empty">{{ __('No expenses match these dates and filters.') }}</p>
        @else
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>{{ __('Date') }}</th>
                            <th>{{ __('Project') }}</th>
                            <th>{{ __('Category') }}</th>
                            <th>{{ __('Vendor') }}</th>
                            <th>{{ __('Reference') }}</th>
                            <th>{{ __('Description') }}</th>
                            <th>{{ __('Entered by') }}</th>
                            <th>{{ __('Approved by') }}</th>
                            <th>{{ __('Status') }}</th>
                            <th class="num">{{ __('Amount') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($expenses as $expense)
                            <tr>
                                <td class="whitespace-nowrap">{{ \App\Support\Dates::format($expense->spent_on) }}</td>
                                <td>{{ $expense->project?->name }}</td>
                                <td>{{ $expense->category?->name }}</td>
                                <td>{{ $expense->vendor }}</td>
                                <td>{{ $expense->reference_no }}</td>
                                <td>{{ \App\Reports\ProjectBudgetReport::describe($expense) }}</td>
                                <td>{{ $expense->creator?->name }}</td>
                                <td>{{ \App\Reports\ExpenseLedger::approver($expense) }}</td>
                                <td>{{ $expense->status->label() }}</td>
                                <td @class(['num', 'danger' => $expense->amount_santim < 0])>{{ $money::format($expense->amount_santim) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="mt-4">{{ $expenses->links('partials.pagination') }}</div>
        @endif
    </section>
@endsection
