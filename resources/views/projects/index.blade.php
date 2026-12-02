@extends('layouts.app')

@section('title', __('Projects'))

@section('content')
    @php($money = \App\Support\Money::class)
    @php($tones = ['active' => 'ok', 'completed' => 'strong'])

    <p class="crumbs">
        <a href="{{ route('organizations.index') }}">{{ __('Organizations') }}</a> /
        <a href="{{ route('organizations.show', $organization) }}">{{ $organization->name }}</a> /
        {{ __('Projects') }}
    </p>

    <div class="heading-row">
        <h1>{{ __('Projects') }}</h1>
        @if ($role->canManage())
            <a class="button button-quiet" href="{{ route('templates.index', $organization) }}">{{ __('Templates') }}</a>
            <a class="button" href="{{ route('projects.create', $organization) }}">{{ __('New project') }}</a>
        @endif
    </div>

    <section class="card">
        <nav class="filter" aria-label="{{ __('Filter projects by status') }}">
            {{ __('Status:') }}
            <a href="{{ route('projects.index', array_filter([$organization, 'q' => $search])) }}"
               @class(['current' => ! $status]) @if (! $status) aria-current="page" @endif>{{ __('Open') }}</a>
            @foreach ($statuses as $option)
                <a href="{{ route('projects.index', array_filter([$organization, 'status' => $option->value, 'q' => $search])) }}"
                   @class(['current' => $status === $option]) @if ($status === $option) aria-current="page" @endif>{{ $option->label() }}</a>
            @endforeach
        </nav>

        <form method="GET" action="{{ route('projects.index', $organization) }}" class="inline-form mb-4" role="search">
            @if ($status)
                <input type="hidden" name="status" value="{{ $status->value }}">
            @endif
            <label class="grow">
                {{ __('Search by name or code') }}
                <input type="search" name="q" value="{{ $search }}" maxlength="100">
            </label>
            <button type="submit" class="button button-quiet">{{ __('Search') }}</button>
            @if ($search !== '')
                <a href="{{ route('projects.index', array_filter([$organization, 'status' => $status?->value])) }}">{{ __('Clear') }}</a>
            @endif
        </form>

        @if ($projects->isEmpty())
            @if ($search !== '' || $status)
                <p class="empty">{{ __('No projects match this filter.') }}</p>
            @else
                <p class="empty">{{ __('No projects yet.') }}{{ $role->canManage() ? '' : ' '.__('An admin can create one.') }}</p>
            @endif
        @else
            <div class="table-wrap">
                <table class="min-w-[760px]">
                    <thead>
                        <tr>
                            <th>{{ __('Code') }}</th>
                            <th>{{ __('Project') }}</th>
                            <th>{{ __('Status') }}</th>
                            <th>{{ __('Manager') }}</th>
                            <th>{{ __('Dates') }}</th>
                            <th class="num">{{ __('Tasks') }}</th>
                            <th class="num">{{ __('Budget') }}</th>
                            <th class="num">{{ __('Spent') }}</th>
                            <th>{{ __('Spent vs budget') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($projects as $project)
                            <tr>
                                <td><code>{{ $project->code }}</code></td>
                                <td><a href="{{ route('projects.show', [$organization, $project]) }}">{{ $project->name }}</a></td>
                                <td><x-badge :tone="$tones[$project->status->value] ?? null">{{ $project->status->label() }}</x-badge></td>
                                <td>{{ $project->manager?->name ?? '—' }}</td>
                                <td class="whitespace-nowrap">
                                    @if ($project->start_date || $project->end_date)
                                        {{ \App\Support\Dates::format($project->start_date) ?? '…' }} – {{ \App\Support\Dates::format($project->end_date) ?? '…' }}
                                    @else
                                        —
                                    @endif
                                </td>
                                <td class="num">{{ $project->tasks_count }}</td>
                                <td class="num">{{ $money::format($project->budget_santim) }}</td>
                                <td class="num">{{ $money::format($project->spent()) }}</td>
                                <td class="min-w-[140px]">
                                    @include('partials.budget-bar', ['project' => $project])
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="mt-4">{{ $projects->links('partials.pagination') }}</div>
        @endif
    </section>
@endsection
