{{--
    The overview card on a project page: status, dates, manager, client and milestones.
    Expects: $organization, $project, $role.
--}}
@php
    $canManage = $role->canManage();
    $today = now(auth()->user()->timezone)->toDateString();
    $milestones = $project->milestones->loadCount([
        'tasks',
        'tasks as done_tasks_count' => fn ($tasks) => $tasks->where('status', \App\Enums\TaskStatus::Done->value),
    ]);
@endphp

<section class="card">
    <h2>{{ __('Overview') }}</h2>

    <dl class="stats">
        <div>
            <dt>{{ __('Status') }}</dt>
            <dd class="text-base">{{ $project->status->label() }}</dd>
        </div>
        <div>
            <dt>{{ __('Start date') }}</dt>
            <dd class="text-base">{{ \App\Support\Dates::format($project->start_date) ?? '—' }}</dd>
        </div>
        <div>
            <dt>{{ __('End date') }}</dt>
            <dd class="text-base">{{ \App\Support\Dates::format($project->end_date) ?? '—' }}</dd>
        </div>
        <div>
            <dt>{{ __('Manager') }}</dt>
            <dd class="text-base">{{ $project->manager?->name ?? '—' }}</dd>
        </div>
        <div>
            <dt>{{ __('Client') }}</dt>
            <dd class="text-base">{{ $project->client_name ?? '—' }}</dd>
        </div>
    </dl>

    <h3 id="milestones">{{ __('Milestones') }}</h3>

    @if ($milestones->isEmpty())
        <p class="empty">{{ __('No milestones yet.') }}</p>
    @else
        <ul class="m-0 list-none p-0">
            @foreach ($milestones as $milestone)
                @php($done = $milestone->completed_at !== null)
                @php($overdue = ! $done && $milestone->due_date && $milestone->due_date->toDateString() < $today)
                <li class="border-b border-line py-3">
                    <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
                        <div class="min-w-0">
                            <strong @class(['line-through' => $done])>{{ $milestone->name }}</strong>
                            @if ($done)
                                <x-badge tone="ok">{{ __('Done') }}</x-badge>
                            @elseif ($overdue)
                                <x-badge tone="danger">{{ __('Overdue') }}</x-badge>
                            @endif
                            <br>
                            <small class="muted">
                                @if ($milestone->due_date)
                                    {{ __('Due :date', ['date' => \App\Support\Dates::format($milestone->due_date)]) }}
                                @else
                                    {{ __('No due date') }}
                                @endif
                                · {{ __(':done of :total tasks done', ['done' => $milestone->done_tasks_count, 'total' => $milestone->tasks_count]) }}
                            </small>
                        </div>

                        @if ($canManage)
                            <div class="actions">
                                <form method="POST" action="{{ route('milestones.update', [$organization, $project, $milestone]) }}">
                                    @csrf
                                    @method('PUT')
                                    <input type="hidden" name="completed" value="{{ $done ? 0 : 1 }}">
                                    <button type="submit" class="link-button"
                                            aria-label="{{ $done ? __('Mark :name as not done', ['name' => $milestone->name]) : __('Mark :name as done', ['name' => $milestone->name]) }}">
                                        {{ $done ? __('Mark as not done') : __('Mark as done') }}
                                    </button>
                                </form>
                                <form method="POST" action="{{ route('milestones.destroy', [$organization, $project, $milestone]) }}"
                                      onsubmit="return confirm(@js(__('Delete this milestone? Its tasks are kept.')))">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="link-button danger"
                                            aria-label="{{ __('Delete :name', ['name' => $milestone->name]) }}">{{ __('Delete') }}</button>
                                </form>
                            </div>
                        @endif
                    </div>

                    @if ($canManage)
                        <details class="mt-2">
                            <summary class="cursor-pointer text-sm text-accent">{{ __('Edit') }} <span class="sr-only">{{ $milestone->name }}</span></summary>
                            <form method="POST" action="{{ route('milestones.update', [$organization, $project, $milestone]) }}" class="inline-form mt-2">
                                @csrf
                                @method('PUT')
                                <label class="grow">
                                    {{ __('Name') }}
                                    <input type="text" name="name" value="{{ $milestone->name }}" required maxlength="255">
                                </label>
                                <label>
                                    <span>{{ __('Due date') }} <span class="muted">{{ __('(optional)') }}</span></span>
                                    <input type="date" name="due_date" value="{{ $milestone->due_date?->toDateString() }}">
                                </label>
                                <button type="submit" class="button button-quiet">{{ __('Save') }}</button>
                            </form>
                        </details>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif

    @if ($canManage)
        <details class="mt-4" @if ($milestones->isEmpty() || $errors->has('name')) open @endif>
        <summary class="cursor-pointer font-semibold text-accent">{{ __('Add a milestone') }}</summary>
        <form method="POST" action="{{ route('milestones.store', [$organization, $project]) }}" class="inline-form mt-2">
            @csrf
            <label class="grow">
                {{ __('New milestone') }}
                <input type="text" name="name" required maxlength="255">
            </label>
            <label>
                <span>{{ __('Due date') }} <span class="muted">{{ __('(optional)') }}</span></span>
                <input type="date" name="due_date">
            </label>
            <button type="submit" class="button">{{ __('Add milestone') }}</button>
        </form>
        </details>
    @endif
</section>
