{{--
    The board. Writers get drag and drop (SortableJS, wired in resources/js/app.js
    through the "taskBoard" Alpine component) and, on every card, a "Move to"
    select that calls the same action without dragging. Viewers get neither.
--}}
<div @if ($canWrite) x-data="taskBoard" @else wire:poll.15s.visible @endif>
    @if ($canWrite)
        <p class="muted text-sm">{{ __('Drag a card to another column or place, or use its "Move to" menu.') }}</p>
    @endif

    <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
        @foreach ($statuses as $status)
            @php($cards = $columns[$status->value])
            <section class="card mb-0 min-w-0 p-3" wire:key="column-{{ $status->value }}" aria-labelledby="column-{{ $status->value }}-title">
                <h2 id="column-{{ $status->value }}-title">{{ $status->label() }} <span class="muted font-normal">{{ $cards->count() }}</span></h2>

                @if ($cards->isEmpty())
                    <p class="empty mb-0 py-0 text-sm">{{ __('No tasks here.') }}</p>
                @endif

                <ul class="m-0 flex min-h-16 list-none flex-col gap-2 p-0" data-board-column="{{ $status->value }}">
                    @foreach ($cards as $task)
                        <li wire:key="task-{{ $task->id }}" data-task-id="{{ $task->id }}"
                            @class(['rounded border border-line bg-page p-3 text-sm', 'cursor-grab' => $canWrite])>
                            <p class="mb-1">
                                <span class="muted whitespace-nowrap">{{ $task->reference() }}</span>
                                <a class="font-semibold" href="{{ route('tasks.show', [$organizationId, $projectId, $task->id]) }}">{{ $task->title }}</a>
                            </p>
                            <p class="mb-1 flex flex-wrap items-center gap-x-3 gap-y-1">
                                <span class="badge priority-{{ $task->priority->value }}">{{ $task->priority->label() }}</span>
                                <span>{{ $task->assignee?->name ?? __('Unassigned') }}</span>
                            </p>
                            <p class="mb-0 flex flex-wrap items-center justify-between gap-x-3 gap-y-1">
                                @include('tasks.partials.due', ['task' => $task])
                                <span class="num">{{ \App\Support\Money::format($task->estimated_cost_santim) }}</span>
                            </p>

                            @if ($canWrite)
                                <label class="mt-2 flex-row items-center gap-2 text-xs font-normal">
                                    <span>{{ __('Move to') }}</span>
                                    {{-- 100000: past the end of any column, so the card goes last. --}}
                                    <select class="min-w-0 flex-1 px-2 py-1" x-on:change="$wire.move({{ $task->id }}, $event.target.value, 100000)">
                                        @foreach ($statuses as $option)
                                            <option value="{{ $option->value }}" @selected($option === $task->status)>{{ $option->label() }}</option>
                                        @endforeach
                                    </select>
                                </label>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </section>
        @endforeach
    </div>
</div>
