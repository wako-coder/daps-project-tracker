{{--
    Shared by the "add a task" form and the edit page. $task is null when adding.
    $compact (the quick-add form on the project page) leaves out the fields
    that need room: description, start date, milestone, labels and parent.
    Options ($statuses, $priorities, $members, $milestones, $labels, $parents)
    come from App\Support\Tasks\TaskList::formOptions().
--}}
@php($compact = $compact ?? false)

<label class="grow">
    {{ __('Title') }}
    <input type="text" name="title" value="{{ old('title', $task?->title) }}" required maxlength="255">
</label>

@unless ($compact)
    <label>
        <span>{{ __('Description') }} <span class="muted">{{ __('(optional)') }}</span></span>
        <textarea name="description" rows="5" maxlength="5000">{{ old('description', $task?->description) }}</textarea>
    </label>
@endunless

<label>
    {{ __('Estimated cost (ETB)') }}
    <input type="text" name="estimated_cost" inputmode="decimal" placeholder="1500.00" required
           value="{{ old('estimated_cost', $task ? \App\Support\Money::toInput($task->estimated_cost_santim) : '') }}">
</label>

@unless ($compact)
    <label>
        <span>{{ __('Estimate (hours)') }} <span class="muted">{{ __('(optional)') }}</span></span>
        <input type="text" name="estimate" inputmode="decimal" placeholder="6 {{ __('or') }} 1:30" class="w-32"
               value="{{ old('estimate', $task?->estimate_minutes ? \App\Models\TimeEntry::hours($task->estimate_minutes) : '') }}">
    </label>
@endunless

<label>
    {{ __('Status') }}
    <select name="status">
        @foreach ($statuses as $status)
            <option value="{{ $status->value }}" @selected(old('status', $task?->status->value ?? 'todo') === $status->value)>{{ $status->label() }}</option>
        @endforeach
    </select>
</label>

<label>
    {{ __('Priority') }}
    <select name="priority">
        @foreach ($priorities as $option)
            <option value="{{ $option->value }}" @selected(old('priority', $task?->priority->value ?? 'medium') === $option->value)>{{ $option->label() }}</option>
        @endforeach
    </select>
</label>

<label>
    {{ __('Assignee') }}
    <select name="assignee_id">
        <option value="">{{ __('Unassigned') }}</option>
        @foreach ($members as $member)
            <option value="{{ $member->id }}" @selected((string) old('assignee_id', $task?->assignee_id) === (string) $member->id)>{{ $member->name }}</option>
        @endforeach
    </select>
</label>

@unless ($compact)
    <label>
        {{ __('Start date') }}
        <input type="date" name="start_date" value="{{ old('start_date', $task?->start_date?->toDateString()) }}">
    </label>
@endunless

<label>
    {{ __('Due date') }}
    <input type="date" name="due_date" value="{{ old('due_date', $task?->due_date?->toDateString()) }}">
</label>

@unless ($compact)
    <label>
        {{ __('Milestone') }}
        <select name="milestone_id">
            <option value="">{{ __('No milestone') }}</option>
            @foreach ($milestones as $milestone)
                <option value="{{ $milestone->id }}" @selected((string) old('milestone_id', $task?->milestone_id) === (string) $milestone->id)>{{ $milestone->name }}</option>
            @endforeach
        </select>
    </label>

    <label>
        {{ __('Subtask of') }}
        <select name="parent_id">
            <option value="">{{ __('Not a subtask') }}</option>
            @foreach ($parents as $parent)
                <option value="{{ $parent->id }}" @selected((string) old('parent_id', $task?->parent_id) === (string) $parent->id)>{{ $parent->reference() }} {{ $parent->title }}</option>
            @endforeach
        </select>
    </label>

    {{-- Unticked boxes send nothing; this says the labels were on the form. --}}
    <input type="hidden" name="labels_shown" value="1">
    <fieldset class="m-0 border-0 p-0">
        <legend class="mb-1 p-0 text-sm font-semibold">{{ __('Labels') }}</legend>
        @php($chosen = array_map('strval', (array) old('labels', $task?->labels->modelKeys() ?? [])))
        @forelse ($labels as $label)
            <label class="mr-3 inline-flex flex-row items-center gap-2 font-normal">
                <input type="checkbox" name="labels[]" value="{{ $label->id }}" @checked(in_array((string) $label->id, $chosen, true))>
                @include('tasks.partials.label', ['label' => $label])
            </label>
        @empty
            <p class="muted mb-0 text-sm">{{ __('This organization has no labels yet.') }}</p>
        @endforelse
        @if ($role->canManage())
            <p class="mb-0 mt-1 text-sm"><a href="{{ route('labels.index', $organization) }}">{{ __('Manage labels') }}</a></p>
        @endif
    </fieldset>
@endunless

@if (! $compact && ($customFields ?? collect())->isNotEmpty())
    {{-- Says the custom fields were on the form, so an empty one is cleared. --}}
    <input type="hidden" name="custom_shown" value="1">
    @php($stored = $task ? \App\Support\Tasks\CustomFields::values($task) : [])
    @foreach ($customFields as $field)
        @php($value = old('custom.'.$field->id, $stored[$field->id] ?? null))
        @if ($field->type === 'checkbox')
            <label class="inline-flex flex-row items-center gap-2">
                <input type="hidden" name="custom[{{ $field->id }}]" value="0">
                <input type="checkbox" name="custom[{{ $field->id }}]" value="1" @checked($value === '1' || $value === 1 || $value === true)>
                {{ $field->name }}
            </label>
        @else
            <label>
                <span>{{ $field->name }} @unless ($field->required)<span class="muted">{{ __('(optional)') }}</span>@endunless</span>
                @switch($field->type)
                    @case('select')
                        <select name="custom[{{ $field->id }}]" @required($field->required)>
                            <option value="">—</option>
                            @foreach ($field->options ?? [] as $option)
                                <option value="{{ $option }}" @selected((string) $value === $option)>{{ $option }}</option>
                            @endforeach
                        </select>
                        @break
                    @case('number')
                        <input type="text" inputmode="decimal" name="custom[{{ $field->id }}]" value="{{ $value }}" @required($field->required)>
                        @break
                    @case('date')
                        <input type="date" name="custom[{{ $field->id }}]" value="{{ $value }}" @required($field->required)>
                        @break
                    @default
                        <input type="text" name="custom[{{ $field->id }}]" value="{{ $value }}" maxlength="500" @required($field->required)>
                @endswitch
            </label>
        @endif
    @endforeach
@endif
