@extends('layouts.app')

@section('title', __('My time'))

@section('content')
    <p class="crumbs">
        <a href="{{ route('organizations.index') }}">{{ __('Organizations') }}</a> /
        <a href="{{ route('organizations.show', $organization) }}">{{ $organization->name }}</a> /
        {{ __('My time') }}
    </p>

    <h1>{{ __('My time') }}</h1>

    <section class="card">
        <p><strong>{{ __('This week: :hours', ['hours' => \App\Models\TimeEntry::hours($thisWeek)]) }}</strong></p>
        <p class="muted text-sm">{{ __('Time is logged on a project\'s Time page or on a task.') }}</p>

        @if ($entries->isEmpty())
            <p class="empty">{{ __('You have not logged any time in the last four weeks.') }}</p>
        @else
            <div class="table-wrap">
                <table>
                    <thead><tr><th>{{ __('Date') }}</th><th>{{ __('Project') }}</th><th>{{ __('Task') }}</th><th>{{ __('Note') }}</th><th class="num">{{ __('Hours') }}</th></tr></thead>
                    <tbody>
                        @foreach ($entries as $entry)
                            <tr>
                                <td class="whitespace-nowrap">{{ \App\Support\Dates::format($entry->spent_on, year: false) }}</td>
                                <td><a href="{{ route('time.project', [$organization, $entry->project_id]) }}">{{ $entry->project?->name }}</a></td>
                                <td>{{ $entry->task ? $entry->task->reference().' '.Str::limit($entry->task->title, 40) : '—' }}</td>
                                <td class="text-sm">{{ $entry->note }}</td>
                                <td class="num">{{ \App\Models\TimeEntry::hours($entry->minutes) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
@endsection
