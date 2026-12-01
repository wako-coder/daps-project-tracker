{{-- A task's due date, marked when it is overdue. Expects $task. --}}
@if ($task->due_date === null)
    <span class="muted">—</span>
@elseif (\App\Support\TaskList::isOverdue($task))
    <span class="danger whitespace-nowrap"><time datetime="{{ $task->due_date->toDateString() }}">{{ $task->due_date->format('j M Y') }}</time> · {{ __('Overdue') }}</span>
@else
    <time class="whitespace-nowrap" datetime="{{ $task->due_date->toDateString() }}">{{ $task->due_date->format('j M Y') }}</time>
@endif
