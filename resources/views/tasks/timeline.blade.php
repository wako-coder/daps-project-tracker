@extends('layouts.app')

@section('title', __('Timeline of :project', ['project' => $project->name]))

@section('content')
    @include('partials.live-changes', ['url' => route('live.project', [$organization, $project]), 'stamp' => \App\Support\LiveChanges::forProject($project)['stamp']])
    <p class="crumbs">
        <a href="{{ route('organizations.index') }}">{{ __('Organizations') }}</a> /
        <a href="{{ route('organizations.show', $organization) }}">{{ $organization->name }}</a> /
        <a href="{{ route('projects.show', [$organization, $project]) }}">{{ $project->name }}</a> /
        {{ __('Timeline') }}
    </p>

    @include('projects.partials.header')

    <h1>{{ __('Timeline of :project', ['project' => $project->name]) }}</h1>


    @php($canWrite = $role->canWrite())
    @php($baselinesAllowed = \App\Support\Billing\PlanLimits::for($organization)->allows('baselines'))

    {{-- The drag state covers the whole card: the bars and the dates panel under them share it. --}}
    <section class="card" x-data="timelineDrag({{ $days }})">
        @if ($baselinesAllowed)
        <div class="mb-3 flex flex-wrap items-end gap-4">
            <form method="GET" class="inline-form">
                <label>
                    {{ __('Compare with') }}
                    <select name="baseline" onchange="this.form.submit()">
                        <option value="none" @selected($baseline === null)>{{ __('No baseline') }}</option>
                        @foreach ($baselines as $option)
                            <option value="{{ $option->id }}" @selected($baseline?->id === $option->id)>{{ $option->name }} ({{ \App\Support\Dates::format($option->created_at) }})</option>
                        @endforeach
                    </select>
                </label>
                <noscript><button type="submit" class="button button-quiet">{{ __('Show') }}</button></noscript>
            </form>
            @if ($canWrite)
                <details>
                    <summary>{{ __('Save baseline') }}</summary>
                    <form method="POST" action="{{ route('timeline.baselines.store', [$organization, $project]) }}" class="inline-form mt-2">
                        @csrf
                        <label>{{ __('Name') }} <input type="text" name="name" maxlength="100" required value="{{ __('Plan of :date', ['date' => \App\Support\Dates::format(today())]) }}"></label>
                        <button type="submit" class="button">{{ __('Save') }}</button>
                    </form>
                </details>
                @if ($baseline)
                    <form method="POST" action="{{ route('timeline.baselines.destroy', [$organization, $project, $baseline->id]) }}"
                          onsubmit="return confirm(@js(__('Delete this baseline?')))">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="link-button danger">{{ __('Delete baseline') }}</button>
                    </form>
                @endif
            @endif
        </div>

        @if ($baseline && $slip !== null)
            <p @class(['notice', 'notice-error' => $slip > 0])>
                @if ($slip > 0)
                    {{ trans_choice('{1} The finish is 1 day later than in :baseline.|[2,*] The finish is :count days later than in :baseline.', $slip, ['baseline' => $baseline->name]) }}
                @elseif ($slip < 0)
                    {{ trans_choice('{1} The finish is 1 day earlier than in :baseline.|[2,*] The finish is :count days earlier than in :baseline.', -$slip, ['baseline' => $baseline->name]) }}
                @else
                    {{ __('The finish is on the date planned in :baseline.', ['baseline' => $baseline->name]) }}
                @endif
            </p>
        @endif

        @endif

        @if ($rows->isEmpty())
            <p class="empty">{{ __('No task has a start or due date yet. Give tasks dates to see them here.') }}</p>
        @else
            <p class="muted text-sm">{{ __('Each bar runs from a task\'s start date to its due date. Diamonds are milestones; the vertical line is today.') }}
                @if ($canWrite) {{ __('Drag a bar to move a task, or drag its right end to change the due date.') }} @endif</p>

            <div class="table-wrap">
                <table class="min-w-[720px]">
                    <thead>
                        <tr>
                            <th class="w-56">{{ __('Task') }}</th>
                            <th>
                                <div class="relative h-5" aria-hidden="true">
                                    @foreach ($weeks as $week)
                                        <span class="absolute top-0 whitespace-nowrap text-xs font-normal normal-case" style="left: {{ $week['left'] }}%">{{ $week['label'] }}</span>
                                    @endforeach
                                </div>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        @if ($milestones->isNotEmpty())
                            <tr>
                                <td class="text-sm font-semibold">{{ __('Milestones') }}</td>
                                <td>
                                    <div class="relative h-6">
                                        @foreach ($milestones as $item)
                                            <span class="absolute top-0 -translate-x-1/2 text-sm" style="left: {{ $item['left'] }}%"
                                                  title="{{ $item['milestone']->name }} · {{ \App\Support\Dates::format($item['milestone']->due_date) }}">◆<span class="sr-only">{{ $item['milestone']->name }}, {{ \App\Support\Dates::format($item['milestone']->due_date) }}</span></span>
                                        @endforeach
                                    </div>
                                </td>
                            </tr>
                        @endif

                        @foreach ($rows as $row)
                            @php($task = $row['task'])
                            <tr>
                                <td class="text-sm">
                                    <span class="muted">{{ $task->reference() }}</span>
                                    <a href="{{ route('tasks.show', [$organization, $project, $task]) }}">{{ $task->title }}</a>
                                    @if ($row['waits_for']->isNotEmpty())
                                        <br><span class="muted text-xs">{{ __('After :tasks', ['tasks' => $row['waits_for']->map->reference()->implode(', ')]) }}</span>
                                    @endif
                                    @if ($row['critical'])
                                        <br><span class="text-xs font-semibold text-danger">{{ __('Critical: no room to slip') }}</span>
                                    @elseif ($row['slack'] !== null && $task->status->value !== 'done')
                                        <br><span class="muted text-xs">{{ trans_choice('{1} Can slip 1 day|[2,*] Can slip :count days', $row['slack']) }}</span>
                                    @endif
                                    @if ($canWrite)
                                        <br><button type="button" class="link-button text-xs"
                                                    x-on:click="open(@js(['id' => $task->id, 'ref' => $task->reference(), 'start' => $task->start_date?->toDateString(), 'due' => $task->due_date?->toDateString(), 'dependents' => $row['dependents']]))">{{ __('Dates') }}</button>
                                    @endif
                                </td>
                                <td>
                                    <div class="relative h-6 rounded bg-page" x-ref="track{{ $task->id }}">
                                        @if ($row['baseline'])
                                            <span class="absolute bottom-0 h-0.5 bg-muted" style="left: {{ $row['baseline']['left'] }}%; width: {{ $row['baseline']['width'] }}%"
                                                  title="{{ __('Baseline: :from – :to', ['from' => \App\Support\Dates::format($row['baseline']['from'], year: false), 'to' => \App\Support\Dates::format($row['baseline']['to'], year: false)]) }}"></span>
                                        @endif
                                        @if ($todayLeft !== null)
                                            <span class="absolute inset-y-0 w-px bg-danger" style="left: {{ $todayLeft }}%" aria-hidden="true"></span>
                                        @endif
                                        <span @class([
                                                  'absolute inset-y-1 rounded',
                                                  'bg-accent' => $task->status->value === 'done',
                                                  'bg-ink/60' => $task->status->value === 'in_progress',
                                                  'bg-line border border-muted' => $task->status->value === 'todo',
                                                  'ring-2 ring-danger' => $row['overdue'],
                                                  'outline-2 outline-offset-1 outline-dashed outline-danger' => $row['critical'] && ! $row['overdue'],
                                                  'cursor-grab touch-none' => $canWrite,
                                              ])
                                              style="left: {{ $row['left'] }}%; width: {{ $row['width'] }}%"
                                              @if ($canWrite)
                                                  x-on:pointerdown="drag($event, 'move', @js(['id' => $task->id, 'ref' => $task->reference(), 'start' => $task->start_date?->toDateString(), 'due' => $task->due_date?->toDateString(), 'dependents' => $row['dependents']]))"
                                              @endif
                                              title="{{ $task->title }}: {{ \App\Support\Dates::format($task->start_date, year: false) }} – {{ \App\Support\Dates::format($task->due_date, year: false) }}">
                                            @if ($canWrite)
                                                <span class="absolute inset-y-0 right-0 w-2 cursor-ew-resize" aria-hidden="true"
                                                      x-on:pointerdown.stop="drag($event, 'end', @js(['id' => $task->id, 'ref' => $task->reference(), 'start' => $task->start_date?->toDateString(), 'due' => $task->due_date?->toDateString(), 'dependents' => $row['dependents']]))"></span>
                                            @endif
                                        </span>
                                        <span class="sr-only">
                                            {{ $task->status->label() }},
                                            {{ \App\Support\Dates::format($task->start_date) ?? '—' }} – {{ \App\Support\Dates::format($task->due_date) ?? '—' }}
                                            @if ($row['overdue']) , {{ __('Overdue') }} @endif
                                        </span>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <p class="mt-3 flex flex-wrap gap-4 text-sm muted" aria-hidden="true">
                <span><span class="inline-block h-3 w-6 rounded border border-muted bg-line align-middle"></span> {{ __('To do') }}</span>
                <span><span class="inline-block h-3 w-6 rounded bg-ink/60 align-middle"></span> {{ __('In progress') }}</span>
                <span><span class="inline-block h-3 w-6 rounded bg-accent align-middle"></span> {{ __('Done') }}</span>
                <span><span class="inline-block h-3 w-6 rounded ring-2 ring-danger align-middle"></span> {{ __('Overdue') }}</span>
                <span><span class="inline-block h-3 w-6 rounded outline-2 outline-dashed outline-danger align-middle"></span> {{ __('Critical path') }}</span>
                @if ($baseline)
                    <span><span class="inline-block h-0.5 w-6 bg-muted align-middle"></span> {{ __('Baseline') }}</span>
                @endif
            </p>

            @if ($canWrite)
                {{-- One panel for every task: filled by dragging a bar or by its Dates button. --}}
                <div x-show="task" x-cloak class="fixed inset-x-4 bottom-4 z-20 mx-auto max-w-xl rounded border border-line bg-surface p-4 shadow-lg"
                     role="dialog" aria-modal="false" :aria-label="task ? @js(__('Dates of')) + ' ' + task.ref : ''" x-on:keydown.escape.window="cancel()">
                    <form method="POST" :action="@js(route('timeline.dates', [$organization, $project, '__TASK__', 'baseline' => request('baseline')])).replace('__TASK__', task?.id)" class="stack">
                        @csrf
                        @method('PUT')
                        <p class="m-0 font-semibold" x-text="task?.ref"></p>
                        <div class="inline-form">
                            <label>{{ __('Start date') }} <input type="date" name="start_date" x-model="start"></label>
                            <label>{{ __('Due date') }} <input type="date" name="due_date" x-model="due"></label>
                        </div>
                        <label class="inline-flex flex-row items-center gap-2" x-show="task?.dependents > 0">
                            <input type="checkbox" name="shift_dependents" value="1" checked>
                            <span x-text="@js(__('Also move the tasks that wait for it, if they would now start too early (:count).')).replace(':count', task?.dependents)"></span>
                        </label>
                        <div class="flex gap-2">
                            <button type="submit" class="button">{{ __('Save') }}</button>
                            <button type="button" class="button button-quiet" x-on:click="cancel()">{{ __('Cancel') }}</button>
                        </div>
                    </form>
                </div>
            @endif
        @endif

        @if ($undated->isNotEmpty())
            <h3>{{ __('Not on the timeline (no dates)') }}</h3>
            <ul>
                @foreach ($undated as $task)
                    <li><a href="{{ route('tasks.show', [$organization, $project, $task]) }}">{{ $task->reference() }} {{ $task->title }}</a></li>
                @endforeach
            </ul>
        @endif
    </section>
@endsection
