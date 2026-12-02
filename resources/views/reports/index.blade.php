@extends('layouts.app')

@section('title', __('Reports'))

@section('content')
    @php($monthStart = \Illuminate\Support\Carbon::parse($today)->startOfMonth()->toDateString())

    <p class="crumbs">
        <a href="{{ route('organizations.index') }}">{{ __('Organizations') }}</a> /
        <a href="{{ route('organizations.show', $organization) }}">{{ $organization->name }}</a> /
        {{ __('Reports') }}
    </p>

    <div class="heading-row">
        <h1>{{ __('Reports') }}</h1>
    </div>

    <section class="card">
        <h2>{{ __('Project budget report') }}</h2>
        <p class="muted">{{ __('One project\'s budget, what has been spent by category, and the expenses behind it, with signature lines.') }}</p>

        @if ($projects->isEmpty())
            <p class="empty">{{ __('There are no projects to report on.') }}</p>
        @else
            <form method="GET" action="{{ route('reports.show', [$organization, 'budget']) }}" class="inline-form">
                <label>
                    {{ __('Project') }}
                    <select name="project_id" required>
                        @foreach ($projects as $project)
                            <option value="{{ $project->id }}" @selected((int) old('project_id') === $project->id)>{{ $project->name }} ({{ $project->code }})</option>
                        @endforeach
                    </select>
                </label>
                <button type="submit" class="button">{{ __('View') }}</button>
                <button type="submit" name="format" value="pdf" class="button button-quiet">{{ __('PDF') }}</button>
                <button type="submit" name="format" value="xlsx" class="button button-quiet">{{ __('Excel') }}</button>
            </form>
        @endif
    </section>

    <section class="card">
        <h2>{{ __('Portfolio summary') }}</h2>
        <p class="muted">{{ __('Every project on one line: budget, spent, waiting for approval and remaining, with totals.') }}</p>

        <form method="GET" action="{{ route('reports.show', [$organization, 'portfolio']) }}" class="inline-form">
            <label class="flex-row items-center gap-2">
                <input type="checkbox" name="archived" value="1" @checked(old('archived'))>
                {{ __('Include archived projects') }}
            </label>
            <button type="submit" class="button">{{ __('View') }}</button>
            <button type="submit" name="format" value="pdf" class="button button-quiet">{{ __('PDF') }}</button>
            <button type="submit" name="format" value="xlsx" class="button button-quiet">{{ __('Excel') }}</button>
        </form>
    </section>

    <section class="card">
        <h2>{{ __('Expense ledger') }}</h2>
        <p class="muted">{{ __('Every expense between two dates (at most :days days apart), whatever its status. Excel and CSV files are prepared in the background and appear under your recent exports.', ['days' => \App\Reports\ExpenseLedger::MAX_DAYS]) }}</p>

        <form method="POST" action="{{ route('reports.exports.store', $organization) }}" class="inline-form">
            @csrf
            @include('reports.partials.ledger-filters', ['values' => ['from' => old('from', $monthStart), 'to' => old('to', $today), 'project_id' => old('project_id'), 'category_id' => old('category_id'), 'status' => old('status')]])
            <button type="submit" name="format" value="screen" class="button">{{ __('View') }}</button>
            <button type="submit" name="format" value="xlsx" class="button button-quiet">{{ __('Excel') }}</button>
            <button type="submit" name="format" value="csv" class="button button-quiet">{{ __('CSV') }}</button>
        </form>
    </section>

    <section class="card">
        <h2>{{ __('Earned value report') }}</h2>
        <p class="muted">{{ __('Compares the work done with the work planned and the money spent, from task estimates and statuses.') }}</p>

        @if ($projects->isEmpty())
            <p class="empty">{{ __('There are no projects to report on.') }}</p>
        @else
            <form method="GET" action="{{ route('reports.show', [$organization, 'earned-value']) }}" class="inline-form">
                <label>
                    {{ __('Project') }}
                    <select name="project_id" required>
                        @foreach ($projects as $project)
                            <option value="{{ $project->id }}" @selected((int) old('project_id') === $project->id)>{{ $project->name }} ({{ $project->code }})</option>
                        @endforeach
                    </select>
                </label>
                <label>
                    {{ __('As of') }}
                    <input type="date" name="as_of" value="{{ old('as_of', $today) }}">
                </label>
                <button type="submit" class="button">{{ __('View') }}</button>
                <button type="submit" name="format" value="pdf" class="button button-quiet">{{ __('PDF') }}</button>
            </form>
        @endif
    </section>

    <section class="card" id="exports">
        <h2>{{ __('Your recent exports') }}</h2>

        @if ($exports->isEmpty())
            <p class="empty">{{ __('You have not asked for any exports yet.') }}</p>
        @else
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>{{ __('Asked for') }}</th>
                            <th>{{ __('Report') }}</th>
                            <th>{{ __('Format') }}</th>
                            <th>{{ __('Status') }}</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($exports as $export)
                            @php($available = \App\Http\Controllers\Reports\ReportExportController::available($export))
                            <tr>
                                <td class="whitespace-nowrap"><time datetime="{{ $export->created_at->toIso8601String() }}">{{ \App\Support\Dates::format($export->created_at->timezone(auth()->user()->timezone), time: true) }}</time></td>
                                <td>
                                    {{ __('Expense ledger') }}
                                    <span class="muted text-sm">{{ $export->params['from'] ?? '' }} – {{ $export->params['to'] ?? '' }}</span>
                                </td>
                                <td>{{ $export->format === 'csv' ? __('CSV') : __('Excel') }}</td>
                                <td>
                                    @switch(true)
                                        @case($available) <x-badge tone="ok">{{ __('Ready') }}</x-badge> @break
                                        @case($export->status === 'done') <x-badge>{{ __('Expired') }}</x-badge> @break
                                        @case($export->status === 'failed') <x-badge tone="danger">{{ __('Failed') }}</x-badge> @break
                                        @case($export->status === 'running') <x-badge tone="strong">{{ __('Being prepared') }}</x-badge> @break
                                        @default <x-badge>{{ __('Queued') }}</x-badge>
                                    @endswitch
                                </td>
                                <td>
                                    @if ($available)
                                        <a href="{{ route('reports.exports.download', [$organization, $export]) }}">{{ __('Download') }}</a>
                                        <span class="muted text-sm">{{ __('until :time', ['time' => \App\Support\Dates::format($export->expires_at->timezone(auth()->user()->timezone), year: false, time: true)]) }}</span>
                                    @elseif ($export->status === 'failed')
                                        <span class="muted text-sm">{{ __('The file could not be made. Please try again.') }}</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
@endsection
