{{-- The "Repeat" section of the task page. --}}
@php($recurrence = \App\Models\TaskRecurrence::where('task_id', $task->id)->first())
<section class="card">
    <h2>{{ __('Repeat') }}</h2>

    @if ($task->recurrence_id)
        @php($pattern = \App\Models\TaskRecurrence::with('task')->find($task->recurrence_id)?->task)
        <p class="muted text-sm">
            {{ __('This task was made by a repeat.') }}
            @if ($pattern)
                <a href="{{ route('tasks.show', [$organization, $project, $pattern]) }}">{{ __('See the repeating task') }}</a>
            @endif
        </p>
    @else
        @if ($recurrence)
            <p>
                <strong>{{ $recurrence->describe() }}</strong>
                @if ($recurrence->active)
                    · {{ __('next due :date', ['date' => \App\Support\Dates::format($recurrence->next_due_on)]) }}
                @else
                    · {{ __('ended') }}
                @endif
                @if ($recurrence->ends_on)
                    · {{ __('until :date', ['date' => \App\Support\Dates::format($recurrence->ends_on)]) }}
                @endif
            </p>
            <p class="muted text-sm">{{ __('Each copy is made a week before it is due, with this task\'s title, description, assignee, priority, cost, labels and fields.') }}</p>
        @else
            <p class="muted text-sm">{{ __('Does not repeat.') }}</p>
        @endif

        @if ($role->canWrite())
            <details @if ($errors->has('frequency') || $errors->has('interval') || $errors->has('ends_on')) open @endif>
                <summary>{{ $recurrence ? __('Change the repeat') : __('Make this task repeat') }}</summary>
                <form method="POST" action="{{ route('recurrence.store', [$organization, $project, $task]) }}" class="inline-form mt-2">
                    @csrf
                    @method('PUT')
                    <label>
                        {{ __('Every') }}
                        <input type="number" name="interval" min="1" max="12" value="{{ old('interval', $recurrence->interval ?? 1) }}" class="w-20" required>
                    </label>
                    <label>
                        <span class="sr-only">{{ __('Unit') }}</span>
                        <select name="frequency">
                            @foreach (['daily' => __('day(s)'), 'weekly' => __('week(s)'), 'monthly' => __('month(s)')] as $value => $text)
                                <option value="{{ $value }}" @selected(old('frequency', $recurrence->frequency ?? 'weekly') === $value)>{{ $text }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label>
                        <span>{{ __('Until') }} <span class="muted">{{ __('(optional)') }}</span></span>
                        <input type="date" name="ends_on" value="{{ old('ends_on', $recurrence?->ends_on?->toDateString()) }}">
                    </label>
                    <button type="submit" class="button">{{ __('Save') }}</button>
                </form>
                @unless ($task->due_date)
                    <p class="muted text-sm">{{ __('Give the task a due date first: repeats are counted from it.') }}</p>
                @endunless
            </details>
            @if ($recurrence)
                <form method="POST" action="{{ route('recurrence.destroy', [$organization, $project, $task]) }}" class="mt-2"
                      onsubmit="return confirm(@js(__('Stop repeating? Tasks already made stay.')))">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="link-button danger">{{ __('Stop repeating') }}</button>
                </form>
            @endif
        @endif
    @endif
</section>
