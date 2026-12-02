@extends('layouts.app')

@section('title', $project->name)

@section('content')
    @php($isAdmin = $role->canManage())
    @php($money = \App\Support\Money::class)

    <p class="crumbs">
        <a href="{{ route('organizations.index') }}">{{ __('Organizations') }}</a> /
        <a href="{{ route('organizations.show', $organization) }}">{{ $organization->name }}</a> /
        <a href="{{ route('projects.index', $organization) }}">{{ __('Projects') }}</a> /
        {{ $project->name }}
    </p>

    <div class="heading-row">
        <h1>
            {{ $project->name }}
            <code class="text-base font-normal text-muted">{{ $project->code }}</code>
            <x-badge :tone="['active' => 'ok', 'completed' => 'strong'][$project->status->value] ?? null">{{ $project->status->label() }}</x-badge>
        </h1>
        @if ($isAdmin)
            <div class="actions">
                <a class="button button-quiet" href="{{ route('projects.edit', [$organization, $project]) }}">{{ __('Edit project') }}</a>
                @if ($project->isArchived())
                    <form method="POST" action="{{ route('projects.unarchive', [$organization, $project]) }}">
                        @csrf
                        <button type="submit" class="button button-quiet">{{ __('Unarchive') }}</button>
                    </form>
                @else
                    <form method="POST" action="{{ route('projects.archive', [$organization, $project]) }}">
                        @csrf
                        <button type="submit" class="button button-quiet">{{ __('Archive') }}</button>
                    </form>
                @endif
                <form method="POST" action="{{ route('projects.destroy', [$organization, $project]) }}"
                      onsubmit="return confirm(@js(__('Delete this project and all its tasks?')))">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="button button-danger">{{ __('Delete') }}</button>
                </form>
            </div>
        @endif
    </div>

    @if ($project->isArchived())
        <p class="notice border border-line bg-page">{{ __('This project is archived. It stays readable and can be restored at any time.') }}</p>
    @endif

    @if ($project->description)
        <p>{{ $project->description }}</p>
    @endif

    @includeIf('projects.partials.overview')

    <p class="actions">
        @if (Route::has('budget.show'))
            <a href="{{ route('budget.show', [$organization, $project]) }}">{{ __('Budget by category') }}</a>
        @endif
        @if (Route::has('expenses.project'))
            <a href="{{ route('expenses.project', [$organization, $project]) }}">{{ __('Expenses') }}</a>
        @endif
        <a href="{{ route('risks.index', [$organization, $project]) }}">{{ __('Risks and issues') }}</a>
        <a href="{{ route('time.project', [$organization, $project]) }}">{{ __('Time') }}</a>
        <a href="{{ route('automations.index', [$organization, $project]) }}">{{ __('Automations') }}</a>
        <a href="{{ route('custom-fields.index', [$organization, $project]) }}">{{ __('Task fields') }}</a>
        @if (Route::has('projects.files'))
            <a href="{{ route('projects.files', [$organization, $project]) }}">{{ __('All files in this project') }}</a>
        @endif
    </p>

    <section class="card">
        <h2>{{ __('Spent vs budget') }}</h2>

        @include('dashboard.partials.project-figures', ['project' => $project])
    </section>

    @include('tasks.partials.list')
@endsection
