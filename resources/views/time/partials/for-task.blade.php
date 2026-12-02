{{-- On the task page: time logged on this task, and a quick form to log more. --}}
@php($logged = $task->timeEntries()->selectRaw('coalesce(sum(minutes), 0) as minutes, coalesce(sum(cost_santim), 0) as cost')->first())

<section class="card" id="time">
    <h2>{{ __('Time') }}</h2>
    <p>
        {{ __(':hours logged, costing :cost.', ['hours' => \App\Models\TimeEntry::hours((int) $logged->minutes), 'cost' => \App\Support\Money::format((int) $logged->cost)]) }}
        <a href="{{ route('time.project', [$organization, $project]) }}">{{ __('All time on this project') }}</a>
    </p>
    @if (($role ?? null)?->canWrite())
        @include('time.partials.form', ['task' => $task])
    @endif
</section>
