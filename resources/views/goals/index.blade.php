@extends('layouts.app')

@section('title', __('Goals'))

@section('content')
    @php($tones = ['on_track' => 'bg-ok-soft', 'at_risk' => 'bg-warn-soft', 'off_track' => 'bg-error-soft', 'done' => 'bg-ok-soft'])

    <p class="crumbs">
        <a href="{{ route('organizations.index') }}">{{ __('Organizations') }}</a> /
        <a href="{{ route('organizations.show', $organization) }}">{{ $organization->name }}</a> /
        {{ __('Goals') }}
    </p>

    <h1>{{ __('Goals') }}</h1>

    <section class="card">
        <nav class="filter" aria-label="{{ __('Show') }}">
            <a href="{{ route('goals.index', $organization) }}" @class(['current' => ! $showPast])>{{ __('Current') }}</a>
            <a href="{{ route('goals.index', [$organization, 'past' => 1]) }}" @class(['current' => $showPast])>{{ __('Including past') }}</a>
        </nav>

        @if ($goals->isEmpty())
            <p class="empty">{{ __('No goals yet.') }}</p>
        @else
            <ul class="m-0 flex list-none flex-col gap-4 p-0">
                @foreach ($goals as $goal)
                    @php($progress = $goal->progress())
                    <li>
                        <p class="m-0">
                            <a href="{{ route('goals.show', [$organization, $goal->id]) }}"><strong>{{ $goal->title }}</strong></a>
                            <span class="inline-block rounded px-2 py-0.5 text-sm {{ $tones[$goal->status] }}">{{ \App\Models\Goal::statusLabel($goal->status) }}</span>
                        </p>
                        <p class="muted m-0 text-sm">
                            {{ $goal->owner?->name ?? __('No owner') }} · {{ \App\Support\Dates::format($goal->period_start) }} – {{ \App\Support\Dates::format($goal->period_end) }}
                            @if ($goal->measure === 'number') · {{ number_format($goal->current) }} / {{ number_format($goal->target) }} {{ $goal->unit }} @endif
                        </p>
                        <div class="mt-1 h-2 max-w-md rounded bg-line" role="progressbar" aria-valuenow="{{ $progress }}" aria-valuemin="0" aria-valuemax="100" aria-label="{{ __('Progress of :goal', ['goal' => $goal->title]) }}">
                            <div class="h-2 rounded bg-accent" style="width: {{ $progress }}%"></div>
                        </div>
                        <span class="muted text-sm">{{ $progress }}%</span>
                    </li>
                @endforeach
            </ul>
        @endif

        @if ($role->canManage())
            <h3>{{ __('Add a goal') }}</h3>
            <form method="POST" action="{{ route('goals.store', $organization) }}" class="stack">
                @csrf
                @include('goals.fields', ['goal' => null])
                <div><button type="submit" class="button">{{ __('Add') }}</button></div>
            </form>
        @endif
    </section>
@endsection
