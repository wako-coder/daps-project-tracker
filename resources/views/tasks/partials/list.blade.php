{{--
    The task list on a project page. Data comes from App\Support\Tasks\TaskList::forProject(),
    which also documents the query-string keys the filter form uses.
    Expects: $organization, $project, $role, and the TaskList data.
--}}
<section class="card">
    <h2>{{ __('Tasks') }}</h2>

    @include('tasks.partials.tabs')

    @includeIf('search.partials.saved-filters')

    <form method="GET" action="{{ route('projects.show', [$organization, $project]) }}" class="inline-form mb-4" aria-label="{{ __('Filter tasks') }}">
        <label>
            {{ __('Status') }}
            <select name="status">
                <option value="">{{ __('Any') }}</option>
                @foreach ($statuses as $option)
                    <option value="{{ $option->value }}" @selected($filters['status'] === $option)>{{ $option->label() }}</option>
                @endforeach
            </select>
        </label>
        <label>
            {{ __('Priority') }}
            <select name="priority">
                <option value="">{{ __('Any') }}</option>
                @foreach ($priorities as $option)
                    <option value="{{ $option->value }}" @selected($filters['priority'] === $option)>{{ $option->label() }}</option>
                @endforeach
            </select>
        </label>
        <label>
            {{ __('Assignee') }}
            <select name="assignee">
                <option value="">{{ __('Anyone') }}</option>
                <option value="me" @selected($filters['assignee'] === 'me')>{{ __('Me') }}</option>
                <option value="none" @selected($filters['assignee'] === 'none')>{{ __('Unassigned') }}</option>
                @foreach ($members as $member)
                    <option value="{{ $member->id }}" @selected($filters['assignee'] === (string) $member->id)>{{ $member->name }}</option>
                @endforeach
            </select>
        </label>
        @if ($labels->isNotEmpty())
            <label>
                {{ __('Label') }}
                <select name="label">
                    <option value="">{{ __('Any') }}</option>
                    @foreach ($labels as $option)
                        <option value="{{ $option->id }}" @selected($filters['label'] === $option->id)>{{ $option->name }}</option>
                    @endforeach
                </select>
            </label>
        @endif
        @if ($milestones->isNotEmpty())
            <label>
                {{ __('Milestone') }}
                <select name="milestone">
                    <option value="">{{ __('Any') }}</option>
                    @foreach ($milestones as $option)
                        <option value="{{ $option->id }}" @selected($filters['milestone'] === $option->id)>{{ $option->name }}</option>
                    @endforeach
                </select>
            </label>
        @endif
        @php($filterFields = ($customFields ?? collect())->whereIn('type', ['select', 'checkbox']))
        @if ($filterFields->isNotEmpty())
            @php($chosenField = ($filters['field'] ?? null) ? $filters['field'][0]->id.':'.$filters['field'][1] : '')
            <label>
                {{ __('Field') }}
                <select name="field">
                    <option value="">{{ __('Any') }}</option>
                    @foreach ($filterFields as $field)
                        <optgroup label="{{ $field->name }}">
                            @foreach ($field->type === 'checkbox' ? ['1' => __('Yes'), '0' => __('No')] : array_combine($field->options ?? [], $field->options ?? []) as $value => $text)
                                <option value="{{ $field->id }}:{{ $value }}" @selected($chosenField === $field->id.':'.$value)>{{ $text }}</option>
                            @endforeach
                        </optgroup>
                    @endforeach
                </select>
            </label>
        @endif
        <label>
            {{ __('Due') }}
            <select name="due">
                <option value="">{{ __('Any time') }}</option>
                <option value="overdue" @selected($filters['due'] === 'overdue')>{{ __('Overdue') }}</option>
                <option value="today" @selected($filters['due'] === 'today')>{{ __('Today') }}</option>
                <option value="week" @selected($filters['due'] === 'week')>{{ __('Next 7 days') }}</option>
            </select>
        </label>
        <label>
            {{ __('Sort by') }}
            <select name="sort">
                <option value="number" @selected($filters['sort'] === 'number')>{{ __('Number') }}</option>
                <option value="due" @selected($filters['sort'] === 'due')>{{ __('Due date') }}</option>
                <option value="priority" @selected($filters['sort'] === 'priority')>{{ __('Priority') }}</option>
                <option value="status" @selected($filters['sort'] === 'status')>{{ __('Status') }}</option>
            </select>
        </label>
        <button type="submit" class="button button-quiet">{{ __('Filter') }}</button>
        @if ($filtered || $filters['sort'] !== 'number')
            <a href="{{ route('projects.show', [$organization, $project]) }}">{{ __('Clear') }}</a>
        @endif
    </form>

    @if ($tasks->isEmpty() && $filtered)
        <p class="empty">{{ __('No tasks match these filters.') }}</p>
    @elseif ($tasks->isEmpty())
        <p class="empty">{{ __('No tasks yet. Add the first one below.') }}</p>
    @else
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>{{ __('Task') }}</th>
                        <th>{{ __('Assignee') }}</th>
                        <th>{{ __('Due date') }}</th>
                        <th>{{ __('Status') }}</th>
                        <th>{{ __('Priority') }}</th>
                        <th class="num">{{ __('Estimated cost') }}</th>
                        @foreach ($listFields ?? [] as $field)
                            <th>{{ $field->name }}</th>
                        @endforeach
                        <th><span class="sr-only">{{ __('Actions') }}</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($tasks as $task)
                        <tr>
                            <td class="min-w-48">
                                <span class="muted whitespace-nowrap text-sm">{{ $task->reference() }}</span>
                                <a href="{{ route('tasks.show', [$organization, $project, $task]) }}">{{ $task->title }}</a>
                                @if ($task->parent)
                                    <span class="muted block text-sm">{{ __('Subtask of :task', ['task' => $task->parent->reference()]) }}</span>
                                @endif
                                @if ($task->labels->isNotEmpty())
                                    <span class="mt-1 flex flex-wrap gap-1">
                                        @foreach ($task->labels as $label)
                                            @include('tasks.partials.label', ['label' => $label])
                                        @endforeach
                                    </span>
                                @endif
                            </td>
                            <td>{{ $task->assignee?->name ?? '—' }}</td>
                            <td>@include('tasks.partials.due', ['task' => $task])</td>
                            <td><span class="badge badge-{{ $task->status->value }}">{{ $task->status->label() }}</span></td>
                            <td><span class="badge priority-{{ $task->priority->value }}">{{ $task->priority->label() }}</span></td>
                            <td class="num">{{ \App\Support\Money::format($task->estimated_cost_santim) }}</td>
                            @foreach ($listFields ?? [] as $field)
                                <td>{{ \App\Support\Tasks\CustomFields::display($field, $listValues[$task->id][$field->id] ?? null) ?? '—' }}</td>
                            @endforeach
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
            @include('tasks.fields', ['task' => null, 'compact' => true])
            <button type="submit" class="button">{{ __('Add task') }}</button>
        </form>
    @endif
</section>
