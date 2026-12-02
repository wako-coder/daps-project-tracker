@extends('layouts.app')

@section('title', __('Calendar').' · '.$project->name)

@section('content')
    @php($monthName = __($month->format('F')).' '.$month->format('Y'))
    @php($dayNames = [__('Mon'), __('Tue'), __('Wed'), __('Thu'), __('Fri'), __('Sat'), __('Sun')])

    <p class="crumbs">
        <a href="{{ route('organizations.index') }}">{{ __('Organizations') }}</a> /
        <a href="{{ route('organizations.show', $organization) }}">{{ $organization->name }}</a> /
        <a href="{{ route('projects.show', [$organization, $project]) }}">{{ $project->name }}</a> /
        {{ __('Calendar') }}
    </p>

    @include('projects.partials.header')

    <h1>{{ __('Calendar') }}</h1>


    <section class="card">
        <div class="heading-row">
            <h2 class="mb-0">{{ $monthName }}</h2>
            <nav class="actions" aria-label="{{ __('Month') }}">
                <a href="{{ route('tasks.calendar', [$organization, $project, 'month' => $previous]) }}" rel="prev">{{ __('Previous month') }}</a>
                <a href="{{ route('tasks.calendar', [$organization, $project]) }}">{{ __('This month') }}</a>
                <a href="{{ route('tasks.calendar', [$organization, $project, 'month' => $next]) }}" rel="next">{{ __('Next month') }}</a>
            </nav>
        </div>

        {{-- Wide screens: the month as a grid of weeks, Monday first. --}}
        <table class="hidden table-fixed md:table">
            <caption class="sr-only">{{ __('Tasks due in :month', ['month' => $monthName]) }}</caption>
            <thead>
                <tr>
                    @foreach ($dayNames as $name)
                        <th scope="col">{{ $name }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($weeks as $week)
                    <tr>
                        @foreach ($week as $day)
                            @php($date = $day->toDateString())
                            <td @class(['h-24 border border-line p-1 align-top text-sm', 'bg-page' => ! $day->isSameMonth($month), 'outline outline-2 -outline-offset-2 outline-accent' => $date === $today])
                                @if ($date === $today) aria-current="date" @endif>
                                <span @class(['block text-xs', 'font-bold text-accent' => $date === $today, 'muted' => $date !== $today])>
                                    {{ $day->day }}@if ($date === $today) <span class="sr-only">{{ __('Today') }}</span>@endif
                                </span>
                                @foreach ($due->get($date, []) as $task)
                                    <a href="{{ route('tasks.show', [$organization, $project, $task]) }}"
                                       @class(['block truncate', 'danger' => \App\Support\Tasks\TaskList::isOverdue($task), 'line-through' => $task->status === \App\Enums\TaskStatus::Done])
                                       title="{{ $task->reference() }} {{ $task->title }}">{{ $task->title }}</a>
                                @endforeach
                            </td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>

        {{-- Narrow screens: the same tasks as a list by day. --}}
        <div class="md:hidden">
            @php($days = $due->filter(fn ($tasks, $date) => str_starts_with($date, $month->format('Y-m'))))
            @forelse ($days as $date => $tasks)
                <h3 @class(['text-accent' => $date === $today])>
                    {{ $dayNames[\Carbon\CarbonImmutable::parse($date)->dayOfWeekIso - 1] }} {{ (int) substr($date, 8) }}
                    @if ($date === $today) · {{ __('Today') }} @endif
                </h3>
                <ul class="m-0 list-none p-0">
                    @foreach ($tasks as $task)
                        <li class="py-1">
                            <span class="muted whitespace-nowrap text-sm">{{ $task->reference() }}</span>
                            <a href="{{ route('tasks.show', [$organization, $project, $task]) }}"
                               @class(['danger' => \App\Support\Tasks\TaskList::isOverdue($task)])>{{ $task->title }}</a>
                        </li>
                    @endforeach
                </ul>
            @empty
                <p class="empty mb-0">{{ __('No tasks are due this month.') }}</p>
            @endforelse
        </div>
    </section>

    <section class="card">
        <h2>{{ __('No due date') }}</h2>

        @if ($undated->isEmpty())
            <p class="empty mb-0">{{ __('Every task has a due date.') }}</p>
        @else
            <ul class="m-0 list-none p-0">
                @foreach ($undated as $task)
                    <li class="py-1">
                        <span class="muted whitespace-nowrap text-sm">{{ $task->reference() }}</span>
                        <a href="{{ route('tasks.show', [$organization, $project, $task]) }}">{{ $task->title }}</a>
                        <span class="badge badge-{{ $task->status->value }}">{{ $task->status->label() }}</span>
                    </li>
                @endforeach
            </ul>

            <div class="mt-4">{{ $undated->links('partials.pagination') }}</div>
        @endif
    </section>
@endsection
