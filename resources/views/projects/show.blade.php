@extends('layouts.app')

@section('title', $project->name)

@section('content')
    @php($isAdmin = $role->canManage())
    @php($money = \App\Support\Money::class)

    <p class="crumbs">
        <a href="{{ route('organizations.index') }}">{{ __('Organizations') }}</a> /
        <a href="{{ route('organizations.show', $organization) }}">{{ $organization->name }}</a> /
        {{ $project->name }}
    </p>

    <div class="heading-row">
        <h1>{{ $project->name }}</h1>
        @if ($isAdmin)
            <div class="actions">
                <a class="button button-quiet" href="{{ route('projects.edit', [$organization, $project]) }}">{{ __('Edit project') }}</a>
                <form method="POST" action="{{ route('projects.destroy', [$organization, $project]) }}"
                      onsubmit="return confirm(@js(__('Delete this project and all its tasks?')))">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="button button-danger">{{ __('Delete') }}</button>
                </form>
            </div>
        @endif
    </div>

    @if ($project->description)
        <p>{{ $project->description }}</p>
    @endif

    <section class="card">
        <h2>{{ __('Spent vs budget') }}</h2>

        <dl class="stats">
            <div>
                <dt>{{ __('Budget') }}</dt>
                <dd>{{ $money::format($project->budget_santim) }}</dd>
            </div>
            <div>
                <dt>{{ __('Spent') }} <small>{{ __('(done tasks)') }}</small></dt>
                <dd>{{ $money::format($project->spent()) }}</dd>
            </div>
            <div>
                <dt>{{ __('Remaining') }}</dt>
                <dd class="{{ $project->spent() > $project->budget_santim ? 'danger' : '' }}">
                    {{ $money::format($project->budget_santim - $project->spent()) }}
                </dd>
            </div>
            <div>
                <dt>{{ __('Planned') }} <small>{{ __('(all tasks)') }}</small></dt>
                <dd class="{{ $project->isOverBudget() ? 'danger' : '' }}">{{ $money::format($project->committed()) }}</dd>
            </div>
        </dl>

        @include('partials.budget-bar', ['project' => $project])
    </section>

    <section class="card">
        <h2>{{ __('Tasks') }}</h2>

        <nav class="filter" aria-label="{{ __('Filter tasks by priority') }}">
            {{ __('Priority:') }}
            <a href="{{ route('projects.show', [$organization, $project]) }}" @class(['current' => ! $priority]) @if (! $priority) aria-current="page" @endif>{{ __('All') }}</a>
            @foreach ($priorities as $option)
                <a href="{{ route('projects.show', [$organization, $project, 'priority' => $option->value]) }}"
                   @class(['current' => $priority === $option]) @if ($priority === $option) aria-current="page" @endif>{{ $option->label() }}</a>
            @endforeach
        </nav>

        @if ($tasks->isEmpty() && $priority)
            <p class="empty">{{ __('No :priority priority tasks.', ['priority' => mb_strtolower($priority->label())]) }}</p>
        @elseif ($tasks->isEmpty())
            <p class="empty">{{ __('No tasks yet. Add the first one below.') }}</p>
        @else
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>{{ __('Task') }}</th>
                            <th>{{ __('Status') }}</th>
                            <th>{{ __('Priority') }}</th>
                            <th class="num">{{ __('Estimated cost') }}</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($tasks as $task)
                            <tr>
                                <td>{{ $task->title }}</td>
                                <td><span class="badge badge-{{ $task->status->value }}">{{ $task->status->label() }}</span></td>
                                <td><span class="badge priority-{{ $task->priority->value }}">{{ $task->priority->label() }}</span></td>
                                <td class="num">{{ $money::format($task->estimated_cost_santim) }}</td>
                                <td class="actions">
                                    @if ($role->canWrite())
                                    <a href="{{ route('tasks.edit', [$organization, $project, $task]) }}">{{ __('Edit') }}</a>
                                    <form method="POST" action="{{ route('tasks.destroy', [$organization, $project, $task]) }}"
                                          onsubmit="return confirm(@js(__('Delete this task?')))">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="link-button danger">{{ __('Delete') }}</button>
                                    </form>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="mt-4">{{ $tasks->links('partials.pagination') }}</div>
        @endif

        @if ($role->canWrite())
            <h3>{{ __('Add a task') }}</h3>

            <form method="POST" action="{{ route('tasks.store', [$organization, $project]) }}" class="inline-form">
                @csrf
                @include('tasks.fields', ['task' => null])
                <button type="submit" class="button">{{ __('Add task') }}</button>
            </form>
        @endif
    </section>
@endsection
