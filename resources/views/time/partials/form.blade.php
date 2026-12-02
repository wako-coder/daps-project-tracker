{{-- Log time on a project. Expects $organization, $project; $tasks (the project's tasks) or $task (one task, preselected). --}}
<form method="POST" action="{{ route('time.store', [$organization, $project]) }}" class="inline-form">
    @csrf
    <label>
        {{ __('Date') }}
        <input type="date" name="spent_on" value="{{ old('spent_on', now(auth()->user()->timezone)->toDateString()) }}" required>
    </label>
    <label>
        <span>{{ __('Hours') }} <span class="muted">{{ __('(1.5 or 1:30)') }}</span></span>
        <input type="text" name="hours" inputmode="decimal" required size="6" value="{{ old('hours') }}">
    </label>
    @isset($task)
        <input type="hidden" name="task_id" value="{{ $task->id }}">
    @else
        <label>
            {{ __('Task') }}
            <select name="task_id">
                <option value="">{{ __('No task') }}</option>
                @foreach ($tasks as $option)
                    <option value="{{ $option->id }}" @selected((int) old('task_id') === $option->id)>{{ $option->reference() }} {{ Str::limit($option->title, 40) }}</option>
                @endforeach
            </select>
        </label>
    @endisset
    <label class="grow">
        {{ __('Note') }}
        <input type="text" name="note" maxlength="500" value="{{ old('note') }}">
    </label>
    <button type="submit" class="button">{{ __('Log time') }}</button>
</form>
