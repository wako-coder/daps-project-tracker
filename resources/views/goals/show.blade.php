@extends('layouts.app')

@section('title', $goal->title)

@section('content')
    @php($tones = ['on_track' => 'bg-ok-soft', 'at_risk' => 'bg-warn-soft', 'off_track' => 'bg-error-soft', 'done' => 'bg-ok-soft'])
    @php($progress = $goal->progress())

    <p class="crumbs">
        <a href="{{ route('organizations.show', $organization) }}">{{ $organization->name }}</a> /
        <a href="{{ route('goals.index', $organization) }}">{{ __('Goals') }}</a> /
        {{ $goal->title }}
    </p>

    <h1>{{ $goal->title }} <span class="inline-block rounded px-2 py-0.5 text-sm font-normal {{ $tones[$goal->status] }}">{{ \App\Models\Goal::statusLabel($goal->status) }}</span></h1>

    <section class="card">
        @if ($goal->description)<p class="whitespace-pre-line">{{ $goal->description }}</p>@endif
        <dl class="stats">
            <div><dt>{{ __('Progress') }}</dt><dd>{{ $progress }}%</dd></div>
            @if ($goal->measure === 'number')
                <div><dt>{{ __('So far') }}</dt><dd>{{ number_format($goal->current) }} / {{ number_format($goal->target) }} <span class="text-base">{{ $goal->unit }}</span></dd></div>
            @endif
            <div><dt>{{ __('Owner') }}</dt><dd class="text-base">{{ $goal->owner?->name ?? '—' }}</dd></div>
            <div><dt>{{ __('Period') }}</dt><dd class="text-base">{{ \App\Support\Dates::format($goal->period_start) }} – {{ \App\Support\Dates::format($goal->period_end) }}</dd></div>
        </dl>
        <div class="h-2 rounded bg-line" role="progressbar" aria-valuenow="{{ $progress }}" aria-valuemin="0" aria-valuemax="100" aria-label="{{ __('Progress of :goal', ['goal' => $goal->title]) }}">
            <div class="h-2 rounded bg-accent" style="width: {{ $progress }}%"></div>
        </div>
    </section>

    <section class="card">
        <h2>{{ __('Projects that serve this goal') }}</h2>
        @if ($linked->isEmpty())
            <p class="empty">{{ __('No projects are linked to this goal.') }}</p>
        @else
            <ul>
                @foreach ($linked as $project)
                    <li>
                        <a href="{{ route('projects.show', [$organization, $project]) }}">{{ $project->name }}</a>
                        <span class="muted">· {{ __(':done of :total tasks', ['done' => $project->done_count, 'total' => $project->tasks_count]) }}</span>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    <section class="card">
        <h2>{{ __('Check-ins') }}</h2>
        @if ($canCheckIn && $role->canWrite())
            <form method="POST" action="{{ route('goals.check-in', [$organization, $goal->id]) }}" class="stack">
                @csrf
                <div class="inline-form">
                    <label>
                        {{ __('Status') }}
                        <select name="status">
                            @foreach (\App\Models\Goal::STATUSES as $status)
                                <option value="{{ $status }}" @selected($goal->status === $status)>{{ \App\Models\Goal::statusLabel($status) }}</option>
                            @endforeach
                        </select>
                    </label>
                    @if ($goal->measure === 'number')
                        <label>{{ __('So far') }} <input type="number" name="value" min="0" value="{{ old('value', $goal->current) }}" class="w-32" required></label>
                    @endif
                </div>
                <label><span>{{ __('Note') }} <span class="muted">{{ __('(optional)') }}</span></span> <textarea name="note" rows="2" maxlength="1000">{{ old('note') }}</textarea></label>
                <div><button type="submit" class="button">{{ __('Save check-in') }}</button></div>
            </form>
        @endif

        @if ($goal->updates->isEmpty())
            <p class="empty">{{ __('No check-ins yet.') }}</p>
        @else
            <ul class="m-0 mt-4 flex list-none flex-col gap-3 p-0">
                @foreach ($goal->updates as $update)
                    <li class="border-b border-line pb-3 last:border-b-0">
                        <strong>{{ $update->user?->name ?? __('Deleted user') }}</strong>
                        <span class="muted text-sm">{{ \App\Support\Dates::format($update->created_at, time: true) }}</span>
                        <span class="inline-block rounded px-2 py-0.5 text-sm {{ $tones[$update->status] }}">{{ \App\Models\Goal::statusLabel($update->status) }}</span>
                        @if ($update->value !== null) <span class="muted">· {{ number_format($update->value) }} {{ $goal->unit }}</span> @endif
                        @if ($update->note)<p class="m-0 whitespace-pre-line">{{ $update->note }}</p>@endif
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    @if ($role->canManage())
        <section class="card">
            <details>
                <summary>{{ __('Edit goal') }}</summary>
                <form method="POST" action="{{ route('goals.update', [$organization, $goal->id]) }}" class="stack mt-2">
                    @csrf
                    @method('PUT')
                    @include('goals.fields', ['goal' => $goal])
                    <div><button type="submit" class="button">{{ __('Save') }}</button></div>
                </form>
            </details>
            <form method="POST" action="{{ route('goals.destroy', [$organization, $goal->id]) }}" class="mt-3"
                  onsubmit="return confirm(@js(__('Delete this goal and its check-ins?')))">
                @csrf
                @method('DELETE')
                <button type="submit" class="link-button danger">{{ __('Delete goal') }}</button>
            </form>
        </section>
    @endif
@endsection
