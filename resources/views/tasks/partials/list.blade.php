{{--
    The task list on a project page. Data comes from App\Support\TaskList::forProject().
    Expects: $organization, $project, $role, and the TaskList data.
--}}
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
