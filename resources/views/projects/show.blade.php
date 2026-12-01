@extends('layouts.app')

@section('title', $project->name)

@section('content')
    @php($isAdmin = $role->canManage())
    @php($money = \App\Support\Money::class)

    <p class="crumbs">
        <a href="{{ route('organizations.index') }}">{{ __('Organizations') }}</a> /
        <a href="{{ route('organizations.show', $organization) }}">{{ $organization->name }}</a> /
        {{ $project->name }}
    </p>

    <div class="heading-row">
        <h1>{{ $project->name }}</h1>
        @if ($isAdmin)
            <div class="actions">
                <a class="button button-quiet" href="{{ route('projects.edit', [$organization, $project]) }}">{{ __('Edit project') }}</a>
                <form method="POST" action="{{ route('projects.destroy', [$organization, $project]) }}"
                      onsubmit="return confirm(@js(__('Delete this project and all its tasks?')))">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="button button-danger">{{ __('Delete') }}</button>
                </form>
            </div>
        @endif
    </div>

    @if ($project->description)
        <p>{{ $project->description }}</p>
    @endif

    @includeIf('projects.partials.overview')

    <section class="card">
        <h2>{{ __('Spent vs budget') }}</h2>

        <dl class="stats">
            <div>
                <dt>{{ __('Budget') }}</dt>
                <dd>{{ $money::format($project->budget_santim) }}</dd>
            </div>
            <div>
                <dt>{{ __('Spent') }} <small>{{ __('(done tasks)') }}</small></dt>
                <dd>{{ $money::format($project->spent()) }}</dd>
            </div>
            <div>
                <dt>{{ __('Remaining') }}</dt>
                <dd class="{{ $project->spent() > $project->budget_santim ? 'danger' : '' }}">
                    {{ $money::format($project->budget_santim - $project->spent()) }}
                </dd>
            </div>
            <div>
                <dt>{{ __('Planned') }} <small>{{ __('(all tasks)') }}</small></dt>
                <dd class="{{ $project->isOverBudget() ? 'danger' : '' }}">{{ $money::format($project->committed()) }}</dd>
            </div>
        </dl>

        @include('partials.budget-bar', ['project' => $project])
    </section>

    @include('tasks.partials.list')
@endsection
