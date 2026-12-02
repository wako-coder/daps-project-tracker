@extends('layouts.app')

@section('title', $project->name)

@section('content')
    @include('partials.live-changes', ['url' => route('live.project', [$organization, $project]), 'stamp' => \App\Support\LiveChanges::forProject($project)['stamp']])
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

    @php($plan = \App\Support\Billing\PlanLimits::for($organization))
    @if ($isAdmin && $plan->allows('templates'))
        <details class="mb-4">
            <summary>{{ __('Save as template') }}</summary>
            <form method="POST" action="{{ route('templates.store', [$organization, $project]) }}" class="inline-form mt-2">
                @csrf
                <label>{{ __('Template name') }} <input type="text" name="name" value="{{ old('name', $project->name) }}" maxlength="100" required></label>
                <label><span>{{ __('Description') }} <span class="muted">{{ __('(optional)') }}</span></span> <input type="text" name="description" maxlength="500"></label>
                <button type="submit" class="button">{{ __('Save') }}</button>
            </form>
            <p class="muted text-sm">{{ __('Keeps the milestones, tasks, labels, fields, automations and budget split, with dates counted from the project start. People and progress are not kept.') }}</p>
        </details>
    @endif
    @if ($isAdmin && $plan->allows('connections'))
        <details class="mb-4">
            <summary>{{ __('Calendar feed of this project') }}</summary>
            <p class="muted text-sm">{{ __('The tasks and milestones of this project in any calendar app. Anyone with the link can see them, so share it only with the people who need it.') }}</p>
            @if ($feed = \App\Support\Integrations\CalendarFeed::url($project))
                <p><input type="text" readonly value="{{ $feed }}" class="w-full font-mono text-sm" onclick="this.select()" aria-label="{{ __('Calendar link') }}"></p>
            @endif
            <div class="flex flex-wrap gap-2">
                <form method="POST" action="{{ route('projects.calendar.reset', [$organization, $project]) }}">
                    @csrf
                    <button type="submit" class="button button-quiet">{{ $feed ? __('Make a new link') : __('Make a calendar link') }}</button>
                </form>
                @if ($feed)
                    <form method="POST" action="{{ route('projects.calendar.stop', [$organization, $project]) }}">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="link-button danger">{{ __('Turn off') }}</button>
                    </form>
                @endif
            </div>
        </details>
    @endif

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
        @if ($plan->allows('documents'))
            <a href="{{ route('documents.index', [$organization, $project]) }}">{{ __('Documents') }}</a>
        @endif
        <a href="{{ route('automations.index', [$organization, $project]) }}">{{ __('Automations') }}</a>
        <a href="{{ route('custom-fields.index', [$organization, $project]) }}">{{ __('Task fields') }}</a>
        @if ($isAdmin)
            <a href="{{ route('imports.create', [$organization, $project]) }}">{{ __('Import tasks') }}</a>
            @if ($plan->allows('guests'))
                <a href="{{ route('guests.index', [$organization, $project]) }}">{{ __('Guests') }}</a>
            @endif
            @if ($plan->allows('intake_forms'))
                <a href="{{ route('intake.index', [$organization, $project]) }}">{{ __('Forms') }}</a>
            @endif
        @endif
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
