@extends('layouts.app')

@section('title', __('My tasks'))

@section('content')
    <p class="crumbs">
        <a href="{{ route('organizations.index') }}">{{ __('Organizations') }}</a> /
        <a href="{{ route('organizations.show', $organization) }}">{{ $organization->name }}</a> /
        {{ __('My tasks') }}
    </p>

    <h1>{{ __('My tasks') }}</h1>

    @if ($tasks->isEmpty())
        <section class="card">
            <p class="empty mb-0">{{ __('No open tasks are assigned to you.') }}</p>
        </section>
    @endif

    @foreach ($headings as $key => $heading)
        @continue(! $groups->has($key))

        <section class="card">
            <h2 @class(['danger' => $key === 'overdue'])>{{ $heading }} <span class="muted font-normal">{{ $groups[$key]->count() }}</span></h2>

            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>{{ __('Task') }}</th>
                            <th>{{ __('Project') }}</th>
                            <th>{{ __('Due date') }}</th>
                            <th>{{ __('Priority') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($groups[$key] as $task)
                            <tr>
                                <td class="min-w-48">
                                    <span class="muted whitespace-nowrap text-sm">{{ $task->reference() }}</span>
                                    <a href="{{ route('tasks.show', [$organization, $task->project_id, $task]) }}">{{ $task->title }}</a>
                                </td>
                                <td>{{ $task->project->name }}</td>
                                <td>@include('tasks.partials.due', ['task' => $task])</td>
                                <td><span class="badge priority-{{ $task->priority->value }}">{{ $task->priority->label() }}</span></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @endforeach

    <div class="mt-4">{{ $tasks->links('partials.pagination') }}</div>
@endsection
