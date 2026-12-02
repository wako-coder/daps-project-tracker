@extends('layouts.app')

@section('title', $project->name)

@section('content')
    <p class="crumbs"><a href="{{ route('shared.index') }}">{{ __('Shared with me') }}</a> / {{ $project->name }}</p>

    <h1>{{ $project->name }} <span class="badge">{{ __('Guest') }}</span></h1>
    <p class="muted">{{ $project->organization->name }}</p>

    <section class="card">
        @if ($project->description)
            <p>{{ $project->description }}</p>
        @endif
        <dl class="stats">
            <div><dt>{{ __('Tasks done') }}</dt><dd>{{ $counts['done'] }} / {{ $counts['total'] }}</dd></div>
            <div><dt>{{ __('Overdue') }}</dt><dd class="{{ $counts['overdue'] ? 'danger' : '' }}">{{ $counts['overdue'] }}</dd></div>
            <div><dt>{{ __('Start date') }}</dt><dd class="text-base">{{ \App\Support\Dates::format($project->start_date) }}</dd></div>
            <div><dt>{{ __('End date') }}</dt><dd class="text-base">{{ \App\Support\Dates::format($project->end_date) }}</dd></div>
        </dl>
    </section>

    @if ($milestones->isNotEmpty())
        <section class="card">
            <h2>{{ __('Milestones') }}</h2>
            <ul>
                @foreach ($milestones as $milestone)
                    <li>
                        {{ $milestone->completed_at ? '✓' : '◆' }} {{ $milestone->name }}
                        <span class="muted">· {{ \App\Support\Dates::format($milestone->due_date) }}</span>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    @if ($documents->isNotEmpty())
        <section class="card">
            <h2>{{ __('Documents') }}</h2>
            <ul>
                @foreach ($documents as $document)
                    <li><a href="{{ route('shared.document', [$project->id, $document->id]) }}">{{ $document->title }}</a></li>
                @endforeach
            </ul>
        </section>
    @endif

    <section class="card">
        <h2>{{ __('Tasks') }}</h2>
        @if ($tasks->isEmpty())
            <p class="empty">{{ __('No tasks yet.') }}</p>
        @else
            <div class="table-wrap">
                <table>
                    <thead><tr><th>{{ __('Task') }}</th><th>{{ __('Assignee') }}</th><th>{{ __('Due date') }}</th><th>{{ __('Status') }}</th></tr></thead>
                    <tbody>
                        @foreach ($tasks as $task)
                            <tr>
                                <td><span class="muted text-sm">{{ $task->reference() }}</span> <a href="{{ route('shared.task', [$project->id, $task->id]) }}">{{ $task->title }}</a></td>
                                <td>{{ $task->assignee?->name ?? '—' }}</td>
                                <td>@include('tasks.partials.due', ['task' => $task])</td>
                                <td><span class="badge badge-{{ $task->status->value }}">{{ $task->status->label() }}</span></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
@endsection
