{{-- On the task page: the tasks this one waits for, and the ones waiting for it. --}}
@php
    $waitsFor = $task->prerequisites()->orderBy('number')->get();
    $waitedOnBy = $task->dependents()->orderBy('number')->get();
    $canWrite = ($role ?? null)?->canWrite();
    $choices = $canWrite
        ? $project->tasks()->whereKeyNot($task->id)->whereNotIn('id', $waitsFor->pluck('id'))->orderBy('number')->get(['id', 'number', 'title', 'project_id'])
        : collect();
@endphp

<section class="card" id="dependencies">
    <h2>{{ __('Waits for') }}</h2>

    @if ($waitsFor->isEmpty())
        <p class="empty">{{ __('This task does not wait for any other task.') }}</p>
    @else
        @if ($waitsFor->contains(fn ($other) => $other->status->value !== 'done') && $task->status->value !== 'done')
            <p class="notice notice-error">{{ __('Some of the tasks this one waits for are not done yet.') }}</p>
        @endif
        <ul class="m-0 flex list-none flex-col gap-2 p-0">
            @foreach ($waitsFor as $other)
                <li class="flex flex-wrap items-center gap-2">
                    <span class="badge {{ $other->status->value === 'done' ? 'badge-done' : '' }}">{{ $other->status->label() }}</span>
                    <a href="{{ route('tasks.show', [$organization, $project, $other]) }}">{{ $other->reference() }} {{ $other->title }}</a>
                    @if ($canWrite)
                        <form method="POST" action="{{ route('dependencies.destroy', [$organization, $project, $task, $other->id]) }}">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="link-button danger">{{ __('Remove link') }}</button>
                        </form>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif

    @if ($canWrite && $choices->isNotEmpty())
        <form method="POST" action="{{ route('dependencies.store', [$organization, $project, $task]) }}" class="inline-form mt-4">
            @csrf
            <label class="grow">
                {{ __('This task waits for') }}
                <select name="depends_on_id" required>
                    @foreach ($choices as $choice)
                        <option value="{{ $choice->id }}">{{ $choice->reference() }} {{ $choice->title }}</option>
                    @endforeach
                </select>
            </label>
            <button type="submit" class="button button-quiet">{{ __('Add link') }}</button>
        </form>
        @error('depends_on_id')<p class="danger text-sm">{{ $message }}</p>@enderror
    @endif

    @if ($waitedOnBy->isNotEmpty())
        <h3>{{ __('Waiting for this task') }}</h3>
        <ul>
            @foreach ($waitedOnBy as $other)
                <li><a href="{{ route('tasks.show', [$organization, $project, $other]) }}">{{ $other->reference() }} {{ $other->title }}</a></li>
            @endforeach
        </ul>
    @endif
</section>
