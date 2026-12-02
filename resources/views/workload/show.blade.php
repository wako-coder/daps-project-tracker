@extends('layouts.app')

@section('title', __('Workload'))

@section('content')
    @php($hours = fn (int $minutes) => \App\Models\TimeEntry::hours($minutes))
    @php($tones = ['ok' => 'bg-ok-soft', 'full' => 'bg-warn-soft', 'over' => 'bg-error-soft'])

    <p class="crumbs">
        <a href="{{ route('organizations.index') }}">{{ __('Organizations') }}</a> /
        <a href="{{ route('organizations.show', $organization) }}">{{ $organization->name }}</a> /
        {{ __('Workload') }}
    </p>

    <h1>{{ __('Workload') }}</h1>

    <section class="card">
        <form method="GET" class="inline-form">
            <label>
                {{ __('Project') }}
                <select name="project" onchange="this.form.submit()">
                    <option value="">{{ __('All projects') }}</option>
                    @foreach ($projects as $project)
                        <option value="{{ $project->id }}" @selected($projectId === $project->id)>{{ $project->name }}</option>
                    @endforeach
                </select>
            </label>
            <noscript><button type="submit" class="button button-quiet">{{ __('Show') }}</button></noscript>
        </form>

        <p class="muted text-sm">{{ __('Estimated hours of each person\'s open tasks, by the week they are due, against the hours they work in a week. A task without an estimate counts as one hour; overdue tasks count in this week.') }}</p>

        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>{{ __('Person') }}</th>
                        @foreach ($weeks as $i => $week)
                            <th class="num whitespace-nowrap">{{ $i === 0 ? __('This week') : __('Week of :date', ['date' => \App\Support\Dates::format($week, year: false)]) }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rows as $row)
                        <tr>
                            <td class="whitespace-nowrap">
                                <strong>{{ $row['member']->name }}</strong>
                                <span class="muted block text-xs">{{ __(':hours h a week', ['hours' => $hours($row['capacity'])]) }} · {{ __(':hours h logged this week', ['hours' => $hours($row['logged'])]) }}</span>
                                @if ($role->canManage())
                                    <details class="text-sm">
                                        <summary>{{ __('Change hours') }}</summary>
                                        <form method="POST" action="{{ route('workload.capacity', [$organization, $row['member']->id]) }}" class="inline-form mt-1">
                                            @csrf
                                            @method('PUT')
                                            <input type="text" name="hours" value="{{ $hours($row['capacity']) }}" class="w-20" aria-label="{{ __('Hours a week for :name', ['name' => $row['member']->name]) }}">
                                            <button type="submit" class="button button-quiet">{{ __('Save') }}</button>
                                        </form>
                                    </details>
                                @endif
                            </td>
                            @foreach ($row['cells'] as $cell)
                                <td class="num">
                                    @if ($cell['tasks'] > 0)
                                        <a href="{{ route('workload.show', [$organization, 'project' => $projectId, 'member' => $row['member']->id, 'week' => $cell['week']->toDateString()]) }}#tasks"
                                           class="inline-block min-w-16 rounded px-2 py-1 no-underline {{ $tones[$cell['level']] }}"
                                           title="{{ ['ok' => __('Has room'), 'full' => __('Nearly full'), 'over' => __('Over capacity')][$cell['level']] }}">
                                            {{ $hours($cell['minutes']) }}
                                            <span class="block text-xs">{{ trans_choice('{1} :count task|[2,*] :count tasks', $cell['tasks']) }}</span>
                                        </a>
                                    @else
                                        <span class="muted">—</span>
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <p class="mt-3 flex flex-wrap gap-4 text-sm muted">
            <span><span class="inline-block h-3 w-6 rounded bg-ok-soft align-middle"></span> {{ __('Has room') }} (&lt; 80%)</span>
            <span><span class="inline-block h-3 w-6 rounded bg-warn-soft align-middle"></span> {{ __('Nearly full') }} (80–100%)</span>
            <span><span class="inline-block h-3 w-6 rounded bg-error-soft align-middle"></span> {{ __('Over capacity') }}</span>
        </p>
    </section>

    @if ($cellTasks !== null)
        <section class="card" id="tasks">
            <h2>{{ __(':name, :week', ['name' => $openMember->name, 'week' => $openWeek->isSameDay($weeks[0]) ? __('this week and overdue') : __('week of :date', ['date' => \App\Support\Dates::format($openWeek)])]) }}</h2>
            <div class="table-wrap">
                <table>
                    <thead><tr><th>{{ __('Task') }}</th><th>{{ __('Due date') }}</th><th class="num">{{ __('Estimate') }}</th><th>@if ($role->canManage()){{ __('Move to') }}@endif</th></tr></thead>
                    <tbody>
                        @foreach ($cellTasks as $task)
                            <tr>
                                <td><a href="{{ route('tasks.show', [$organization, $task->project_id, $task]) }}">{{ $task->reference() }}</a> {{ $task->title }} <span class="muted text-sm">· {{ $task->project->name }}</span></td>
                                <td class="whitespace-nowrap">@include('tasks.partials.due', ['task' => $task])</td>
                                <td class="num">{{ $task->estimate_minutes ? $hours($task->estimate_minutes) : __('1:00 (no estimate)') }}</td>
                                <td>
                                    @if ($role->canManage())
                                        <form method="POST" action="{{ route('workload.reassign', $organization) }}" class="inline-form">
                                            @csrf
                                            @method('PUT')
                                            <input type="hidden" name="task_id" value="{{ $task->id }}">
                                            <select name="assignee_id" aria-label="{{ __('Move :task to', ['task' => $task->reference()]) }}">
                                                @foreach ($members as $member)
                                                    @continue($member->id === $openMember->id)
                                                    <option value="{{ $member->id }}">{{ $member->name }}</option>
                                                @endforeach
                                            </select>
                                            <button type="submit" class="button button-quiet">{{ __('Move') }}</button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @endif
@endsection
