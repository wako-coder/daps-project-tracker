@extends('layouts.app')

@section('title', __('Settings').' · '.$project->name)

{{-- A project's set-up, gathered from what used to sit on the overview. Every member can read it; the controls follow each one's role. --}}
@section('content')
    @php($isAdmin = $role->canManage())
    @php($plan = \App\Support\Billing\PlanLimits::for($organization))

    <p class="crumbs">
        <a href="{{ route('organizations.index') }}">{{ __('Organizations') }}</a> /
        <a href="{{ route('organizations.show', $organization) }}">{{ $organization->name }}</a> /
        <a href="{{ route('projects.index', $organization) }}">{{ __('Projects') }}</a> /
        <a href="{{ route('projects.show', [$organization, $project]) }}">{{ $project->name }}</a> /
        {{ __('Settings') }}
    </p>

    @include('projects.partials.header')

    <h1 class="sr-only">{{ __('Project settings') }}</h1>

    <div class="settings-grid">
        @if ($isAdmin)
            <a class="settings-link" href="{{ route('projects.edit', [$organization, $project]) }}">
                <strong>{{ __('Project details') }}</strong>
                <span class="muted">{{ __('Name, code, dates, manager, client and budget.') }}</span>
            </a>
        @endif
        <a class="settings-link" href="{{ route('custom-fields.index', [$organization, $project]) }}">
            <strong>{{ __('Task fields') }}</strong>
            <span class="muted">{{ __('Extra details every task in this project carries, such as floor or contractor.') }}</span>
        </a>
        <a class="settings-link" href="{{ route('automations.index', [$organization, $project]) }}">
            <strong>{{ __('Automations') }}</strong>
            <span class="muted">{{ __('Rules that assign, move or label tasks when something happens.') }}</span>
        </a>
        @if ($isAdmin)
            <a class="settings-link" href="{{ route('imports.create', [$organization, $project]) }}">
                <strong>{{ __('Import tasks') }}</strong>
                <span class="muted">{{ __('Bring tasks in from a spreadsheet.') }}</span>
            </a>
            @if ($plan->allows('guests'))
                <a class="settings-link" href="{{ route('guests.index', [$organization, $project]) }}">
                    <strong>{{ __('Guests') }}</strong>
                    <span class="muted">{{ __('Let a client or donor follow this project without joining the organization.') }}</span>
                </a>
            @endif
            @if ($plan->allows('intake_forms'))
                <a class="settings-link" href="{{ route('intake.index', [$organization, $project]) }}">
                    <strong>{{ __('Forms') }}</strong>
                    <span class="muted">{{ __('A public form whose answers become tasks.') }}</span>
                </a>
            @endif
        @endif
    </div>

    @if ($isAdmin && $plan->allows('connections'))
        <section class="card">
            <h2>{{ __('Calendar feed of this project') }}</h2>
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
        </section>
    @endif

    @if ($isAdmin && $plan->allows('templates'))
        <section class="card">
            <h2>{{ __('Save as template') }}</h2>
            <p class="muted text-sm">{{ __('Keeps the milestones, tasks, labels, fields, automations and budget split, with dates counted from the project start. People and progress are not kept.') }}</p>
            <form method="POST" action="{{ route('templates.store', [$organization, $project]) }}" class="inline-form">
                @csrf
                <label>{{ __('Template name') }} <input type="text" name="name" value="{{ old('name', $project->name) }}" maxlength="100" required></label>
                <label><span>{{ __('Description') }} <span class="muted">{{ __('(optional)') }}</span></span> <input type="text" name="description" maxlength="500"></label>
                <button type="submit" class="button">{{ __('Save') }}</button>
            </form>
        </section>
    @endif

    @if ($isAdmin)
        <section class="card border-danger/40">
            <h2>{{ __('Archive or delete') }}</h2>
            <div class="flex flex-wrap items-start justify-between gap-4 border-b border-line pb-4">
                <p class="m-0 max-w-xl text-sm">{{ $project->isArchived()
                    ? __('This project is archived. It stays readable and can be restored at any time.')
                    : __('An archived project stays readable but leaves the active list and does not count towards the plan.') }}</p>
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
            </div>
            <div class="flex flex-wrap items-start justify-between gap-4 pt-4">
                <p class="m-0 max-w-xl text-sm">{{ __('Deleting removes the project with its tasks, budget and expenses. It cannot be undone.') }}</p>
                <form method="POST" action="{{ route('projects.destroy', [$organization, $project]) }}"
                      onsubmit="return confirm(@js(__('Delete this project and all its tasks?')))">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="button button-danger">{{ __('Delete') }}</button>
                </form>
            </div>
        </section>
    @endif
@endsection
