@extends('layouts.app')

@section('title', $task->reference().' '.$task->title)

@section('content')
    @include('partials.live-changes', ['url' => route('live.task', [$organization, $project, $task]), 'stamp' => \App\Support\LiveChanges::forTask($task)['stamp']])
    <p class="crumbs">
        <a href="{{ route('organizations.index') }}">{{ __('Organizations') }}</a> /
        <a href="{{ route('organizations.show', $organization) }}">{{ $organization->name }}</a> /
        <a href="{{ route('projects.show', [$organization, $project]) }}">{{ $project->name }}</a> /
        {{ $task->reference() }}
    </p>

    <div class="heading-row">
        <h1><span class="muted font-normal">{{ $task->reference() }}</span> {{ $task->title }}</h1>
        @if ($role->canWrite())
            <div class="actions">
                <a class="button button-quiet" href="{{ route('tasks.edit', [$organization, $project, $task]) }}">{{ __('Edit task') }}</a>
                <form method="POST" action="{{ route('tasks.destroy', [$organization, $project, $task]) }}"
                      onsubmit="return confirm(@js(__('Delete this task?')))">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="button button-danger">{{ __('Delete') }}</button>
                </form>
            </div>
        @endif
    </div>

    @if ($task->parent)
        <p>
            {{ __('Subtask of') }}
            <a href="{{ route('tasks.show', [$organization, $project, $task->parent]) }}">{{ $task->parent->reference() }} {{ $task->parent->title }}</a>
        </p>
    @endif

    <section class="card">
        <dl class="stats">
            <div>
                <dt>{{ __('Status') }}</dt>
                <dd><span class="badge badge-{{ $task->status->value }}">{{ $task->status->label() }}</span></dd>
            </div>
            <div>
                <dt>{{ __('Priority') }}</dt>
                <dd><span class="badge priority-{{ $task->priority->value }}">{{ $task->priority->label() }}</span></dd>
            </div>
            <div>
                <dt>{{ __('Assignee') }}</dt>
                <dd class="text-base">{{ $task->assignee?->name ?? __('Unassigned') }}</dd>
            </div>
            <div>
                <dt>{{ __('Start date') }}</dt>
                <dd class="text-base">
                    @if ($task->start_date)
                        <time datetime="{{ $task->start_date->toDateString() }}">{{ \App\Support\Dates::format($task->start_date) }}</time>
                    @else
                        <span class="muted">—</span>
                    @endif
                </dd>
            </div>
            <div>
                <dt>{{ __('Due date') }}</dt>
                <dd class="text-base">@include('tasks.partials.due', ['task' => $task])</dd>
            </div>
            <div>
                <dt>{{ __('Milestone') }}</dt>
                <dd class="text-base">{{ $task->milestone?->name ?? '—' }}</dd>
            </div>
            <div>
                <dt>{{ __('Estimated cost') }}</dt>
                <dd class="text-base">{{ \App\Support\Money::format($task->estimated_cost_santim) }}</dd>
            </div>
            @if ($task->estimate_minutes)
                <div>
                    <dt>{{ __('Estimate') }}</dt>
                    <dd class="text-base">{{ __(':hours h', ['hours' => \App\Models\TimeEntry::hours($task->estimate_minutes)]) }}</dd>
                </div>
            @endif
            @foreach ($customFields as $field)
                <div>
                    <dt>{{ $field->name }}</dt>
                    <dd class="text-base">{{ \App\Support\Tasks\CustomFields::display($field, $customValues[$field->id] ?? null) ?? '—' }}</dd>
                </div>
            @endforeach
        </dl>

        @if ($task->labels->isNotEmpty())
            <p class="flex flex-wrap items-center gap-1">
                <span class="sr-only">{{ __('Labels') }}</span>
                @foreach ($task->labels as $label)
                    @include('tasks.partials.label', ['label' => $label])
                @endforeach
            </p>
        @endif

        <h2>{{ __('Description') }}</h2>
        @if (filled($task->description))
            <p class="mb-0 break-words">{!! nl2br(e($task->description)) !!}</p>
        @else
            <p class="empty mb-0">{{ __('No description.') }}</p>
        @endif
    </section>

    {{-- One level only: a subtask has no subtasks of its own. --}}
    @if ($task->parent_id === null)
        <section class="card">
            <h2>{{ __('Subtasks') }}</h2>

            @if ($task->subtasks->isEmpty())
                <p class="empty">{{ __('No subtasks yet.') }}</p>
            @else
                <div class="table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th>{{ __('Task') }}</th>
                                <th>{{ __('Assignee') }}</th>
                                <th>{{ __('Status') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($task->subtasks as $subtask)
                                <tr>
                                    <td>
                                        <span class="muted whitespace-nowrap text-sm">{{ $subtask->reference() }}</span>
                                        <a href="{{ route('tasks.show', [$organization, $project, $subtask]) }}">{{ $subtask->title }}</a>
                                    </td>
                                    <td>{{ $subtask->assignee?->name ?? '—' }}</td>
                                    <td><span class="badge badge-{{ $subtask->status->value }}">{{ $subtask->status->label() }}</span></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            @if ($role->canWrite())
                <h3>{{ __('Add a subtask') }}</h3>

                <form method="POST" action="{{ route('tasks.store', [$organization, $project]) }}" class="inline-form">
                    @csrf
                    <input type="hidden" name="parent_id" value="{{ $task->id }}">
                    <input type="hidden" name="status" value="todo">
                    <input type="hidden" name="priority" value="{{ $task->priority->value }}">
                    <label class="grow">
                        {{ __('Title') }}
                        <input type="text" name="title" value="{{ old('title') }}" required maxlength="255">
                    </label>
                    <label>
                        {{ __('Estimated cost (ETB)') }}
                        <input type="text" name="estimated_cost" inputmode="decimal" required value="{{ old('estimated_cost', '0') }}">
                    </label>
                    <button type="submit" class="button">{{ __('Add subtask') }}</button>
                </form>
            @endif
        </section>
    @endif

    <section class="card">
        <h2>{{ __('Activity') }}</h2>

        @if ($activity->isEmpty())
            <p class="empty mb-0">{{ __('Nothing recorded yet.') }}</p>
        @else
            <ul class="m-0 list-none p-0">
                @foreach ($activity as $event)
                    <li class="border-b border-line py-2 text-sm last:border-b-0">
                        <strong>{{ $event->actor?->name ?? __('System') }}</strong>
                        <code>{{ $event->action }}</code>
                        <time class="muted whitespace-nowrap" datetime="{{ $event->created_at->toIso8601String() }}">{{ \App\Support\Dates::format($event->created_at->timezone(auth()->user()->timezone), time: true) }}</time>
                        @if ($event->changes)
                            <span class="muted block break-words">{{ \App\Http\Controllers\Organizations\AuditLogController::describe($event) }}</span>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    @include('tasks.partials.dependencies')
    @if (\App\Support\Billing\PlanLimits::for($organization)->allows('recurring'))
        @include('tasks.partials.recurrence')
    @endif

    @include('time.partials.for-task')

    @includeIf('expenses.partials.for-task')

    @includeIf('tasks.partials.comments')
    @includeIf('tasks.partials.attachments')
@endsection
