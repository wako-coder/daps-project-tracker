@extends('layouts.app')

@section('title', __('Timeline of :project', ['project' => $project->name]))

@section('content')
    <p class="crumbs">
        <a href="{{ route('organizations.index') }}">{{ __('Organizations') }}</a> /
        <a href="{{ route('organizations.show', $organization) }}">{{ $organization->name }}</a> /
        <a href="{{ route('projects.show', [$organization, $project]) }}">{{ $project->name }}</a> /
        {{ __('Timeline') }}
    </p>

    <h1>{{ __('Timeline of :project', ['project' => $project->name]) }}</h1>

    @include('tasks.partials.tabs')

    <section class="card">
        @if ($rows->isEmpty())
            <p class="empty">{{ __('No task has a start or due date yet. Give tasks dates to see them here.') }}</p>
        @else
            <p class="muted text-sm">{{ __('Each bar runs from a task\'s start date to its due date. Diamonds are milestones; the vertical line is today.') }}</p>

            <div class="table-wrap">
                <table class="min-w-[720px]">
                    <thead>
                        <tr>
                            <th class="w-56">{{ __('Task') }}</th>
                            <th>
                                <div class="relative h-5" aria-hidden="true">
                                    @foreach ($weeks as $week)
                                        <span class="absolute top-0 whitespace-nowrap text-xs font-normal normal-case" style="left: {{ $week['left'] }}%">{{ $week['label'] }}</span>
                                    @endforeach
                                </div>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        @if ($milestones->isNotEmpty())
                            <tr>
                                <td class="text-sm font-semibold">{{ __('Milestones') }}</td>
                                <td>
                                    <div class="relative h-6">
                                        @foreach ($milestones as $item)
                                            <span class="absolute top-0 -translate-x-1/2 text-sm" style="left: {{ $item['left'] }}%"
                                                  title="{{ $item['milestone']->name }} · {{ $item['milestone']->due_date->format('j M Y') }}">◆<span class="sr-only">{{ $item['milestone']->name }}, {{ $item['milestone']->due_date->format('j M Y') }}</span></span>
                                        @endforeach
                                    </div>
                                </td>
                            </tr>
                        @endif

                        @foreach ($rows as $row)
                            @php($task = $row['task'])
                            <tr>
                                <td class="text-sm">
                                    <span class="muted">{{ $task->reference() }}</span>
                                    <a href="{{ route('tasks.show', [$organization, $project, $task]) }}">{{ $task->title }}</a>
                                    @if ($row['waits_for']->isNotEmpty())
                                        <br><span class="muted text-xs">{{ __('After :tasks', ['tasks' => $row['waits_for']->map->reference()->implode(', ')]) }}</span>
                                    @endif
                                </td>
                                <td>
                                    <div class="relative h-6 rounded bg-page">
                                        @if ($todayLeft !== null)
                                            <span class="absolute inset-y-0 w-px bg-danger" style="left: {{ $todayLeft }}%" aria-hidden="true"></span>
                                        @endif
                                        <span @class([
                                                  'absolute inset-y-1 rounded',
                                                  'bg-accent' => $task->status->value === 'done',
                                                  'bg-ink/60' => $task->status->value === 'in_progress',
                                                  'bg-line border border-muted' => $task->status->value === 'todo',
                                                  'ring-2 ring-danger' => $row['overdue'],
                                              ])
                                              style="left: {{ $row['left'] }}%; width: {{ $row['width'] }}%"
                                              title="{{ $task->title }}: {{ optional($task->start_date)->format('j M') }} – {{ optional($task->due_date)->format('j M') }}"></span>
                                        <span class="sr-only">
                                            {{ $task->status->label() }},
                                            {{ \App\Support\Dates::format($task->start_date) ?? '—' }} – {{ \App\Support\Dates::format($task->due_date) ?? '—' }}
                                            @if ($row['overdue']) , {{ __('Overdue') }} @endif
                                        </span>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <p class="mt-3 flex flex-wrap gap-4 text-sm muted" aria-hidden="true">
                <span><span class="inline-block h-3 w-6 rounded border border-muted bg-line align-middle"></span> {{ __('To do') }}</span>
                <span><span class="inline-block h-3 w-6 rounded bg-ink/60 align-middle"></span> {{ __('In progress') }}</span>
                <span><span class="inline-block h-3 w-6 rounded bg-accent align-middle"></span> {{ __('Done') }}</span>
                <span><span class="inline-block h-3 w-6 rounded ring-2 ring-danger align-middle"></span> {{ __('Overdue') }}</span>
            </p>
        @endif

        @if ($undated->isNotEmpty())
            <h3>{{ __('Not on the timeline (no dates)') }}</h3>
            <ul>
                @foreach ($undated as $task)
                    <li><a href="{{ route('tasks.show', [$organization, $project, $task]) }}">{{ $task->reference() }} {{ $task->title }}</a></li>
                @endforeach
            </ul>
        @endif
    </section>
@endsection
