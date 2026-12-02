@extends('layouts.app')

@section('title', __('Search'))

@section('content')
    <p class="crumbs">
        <a href="{{ route('organizations.index') }}">{{ __('Organizations') }}</a> /
        <a href="{{ route('organizations.show', $organization) }}">{{ $organization->name }}</a> /
        {{ __('Search') }}
    </p>

    <div class="heading-row">
        <h1>{{ __('Search') }}</h1>
    </div>

    @if ($term === '')
        <section class="card">
            <p class="empty">{{ __('Type a word, a project name or a task reference such as BOR-12 in the search box.') }}</p>
        </section>
    @elseif ($projects->isEmpty() && $documents->isEmpty() && $tasks->total() === 0)
        <section class="card">
            <p class="empty">{{ __('Nothing found for “:term”.', ['term' => $term]) }}</p>
        </section>
    @else
        <p class="muted">{{ __('Results for “:term”', ['term' => $term]) }}</p>

        <section class="card">
            <h2>{{ __('Projects') }} <span class="muted text-sm font-normal">{{ __(':count found', ['count' => $projects->count()]) }}</span></h2>

            @if ($projects->isEmpty())
                <p class="empty">{{ __('No projects match.') }}</p>
            @else
                <ul class="stack list-none p-0">
                    @foreach ($projects as $project)
                        <li>
                            <span class="badge">{{ $project->code }}</span>
                            <a href="{{ route('projects.show', [$organization, $project]) }}">{{ $project->name }}</a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        @if ($documents->isNotEmpty())
            <section class="card">
                <h2>{{ __('Documents') }} <span class="muted text-sm font-normal">{{ __(':count found', ['count' => $documents->count()]) }}</span></h2>
                <ul class="stack list-none p-0">
                    @foreach ($documents as $document)
                        <li>
                            <a href="{{ route('documents.show', [$organization, $document->project_id, $document->id]) }}">{{ $document->title }}</a>
                            <span class="muted text-sm">· {{ $document->project->name }}</span>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        <section class="card">
            <h2>{{ __('Tasks') }} <span class="muted text-sm font-normal">{{ __(':count found', ['count' => $tasks->total()]) }}</span></h2>

            @if ($tasks->isEmpty())
                <p class="empty">{{ __('No tasks match.') }}</p>
            @else
                <div class="table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th>{{ __('Reference') }}</th>
                                <th>{{ __('Task') }}</th>
                                <th>{{ __('Project') }}</th>
                                <th>{{ __('Status') }}</th>
                                <th>{{ __('Assignee') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($tasks as $task)
                                <tr>
                                    <td class="whitespace-nowrap">{{ $task->reference() }}</td>
                                    <td>
                                        <a href="{{ Route::has('tasks.show') ? route('tasks.show', [$organization, $task->project, $task]) : route('projects.show', [$organization, $task->project]) }}">{{ $task->title }}</a>
                                    </td>
                                    <td>{{ $task->project->name }}</td>
                                    <td><span class="badge badge-{{ $task->status->value }}">{{ $task->status->label() }}</span></td>
                                    <td>{{ $task->assignee?->name ?? __('Unassigned') }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="mt-4">{{ $tasks->links('partials.pagination') }}</div>
            @endif
        </section>
    @endif
@endsection
