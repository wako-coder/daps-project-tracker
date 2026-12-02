@extends('layouts.app')

@section('title', $project->exists ? __('Edit project') : __('New project'))

@section('content')
    <p class="crumbs">
        <a href="{{ route('organizations.index') }}">{{ __('Organizations') }}</a> /
        <a href="{{ route('organizations.show', $organization) }}">{{ $organization->name }}</a> /
        <a href="{{ route('projects.index', $organization) }}">{{ __('Projects') }}</a> /
        {{ $project->exists ? $project->name : __('New project') }}
    </p>

    @if ($project->exists)
        @include('projects.partials.header')
    @endif

    <section class="card card-narrow">
        <h1>{{ $project->exists ? __('Edit project') : __('New project') }}</h1>

        <form method="POST" class="stack"
              action="{{ $project->exists ? route('projects.update', [$organization, $project]) : route('projects.store', $organization) }}">
            @csrf
            @if ($project->exists)
                @method('PUT')
            @endif

            <label>
                {{ __('Name') }}
                <input type="text" name="name" value="{{ old('name', $project->name) }}" required maxlength="255" autofocus>
            </label>

            <label>
                <span>{{ __('Code') }} <span class="muted">{{ $project->exists ? '' : __('(optional)') }}</span></span>
                <input type="text" name="code" value="{{ old('code', $project->code) }}" minlength="2" maxlength="10"
                       pattern="[A-Za-z0-9]{2,10}" autocapitalize="characters" autocomplete="off" class="uppercase"
                       aria-describedby="code-hint" @error('code') aria-invalid="true" @enderror>
                <small id="code-hint" class="muted">
                    {{ $project->exists
                        ? __('2 to 10 letters or digits. Task numbers start with it, for example BOLE-12.')
                        : __('2 to 10 letters or digits. Leave it empty to make one from the name.') }}
                </small>
                @error('code')
                    <small class="danger">{{ $message }}</small>
                @enderror
            </label>

            <label>
                <span>{{ __('Description') }} <span class="muted">{{ __('(optional)') }}</span></span>
                <textarea name="description" rows="3" maxlength="2000">{{ old('description', $project->description) }}</textarea>
            </label>

            <label>
                {{ __('Status') }}
                <select name="status">
                    @foreach ($statuses as $option)
                        <option value="{{ $option->value }}" @selected(old('status', $project->status?->value ?? 'active') === $option->value)>{{ $option->label() }}</option>
                    @endforeach
                </select>
            </label>

            @if (($templates ?? collect())->isNotEmpty())
                <label>
                    <span>{{ __('Start from a template') }} <span class="muted">{{ __('(optional)') }}</span></span>
                    <select name="template" aria-describedby="template-hint">
                        <option value="">{{ __('An empty project') }}</option>
                        @foreach ($templates as $key => $template)
                            <option value="{{ $key }}" @selected(old('template', request('template')) === $key)>{{ $template['name'] }}{{ $template['description'] ? ' — '.$template['description'] : '' }}</option>
                        @endforeach
                    </select>
                    <small id="template-hint" class="muted">{{ __('Milestones, tasks and fields are added with dates counted from the start date (or today). A budget is split across categories as in the template.') }}</small>
                </label>
            @endif

            <div class="grid grid-cols-1 gap-[14px] sm:grid-cols-2">
                <label>
                    <span>{{ __('Start date') }} <span class="muted">{{ __('(optional)') }}</span></span>
                    <input type="date" name="start_date" value="{{ old('start_date', $project->start_date?->toDateString()) }}">
                </label>

                <label>
                    <span>{{ __('End date') }} <span class="muted">{{ __('(optional)') }}</span></span>
                    <input type="date" name="end_date" value="{{ old('end_date', $project->end_date?->toDateString()) }}"
                           @error('end_date') aria-invalid="true" @enderror>
                    @error('end_date')
                        <small class="danger">{{ $message }}</small>
                    @enderror
                </label>
            </div>

            <label>
                <span>{{ __('Manager') }} <span class="muted">{{ __('(optional)') }}</span></span>
                <select name="manager_id">
                    <option value="">{{ __('No manager') }}</option>
                    @foreach ($members as $member)
                        <option value="{{ $member->id }}" @selected((int) old('manager_id', $project->manager_id) === $member->id)>{{ $member->name }}</option>
                    @endforeach
                </select>
            </label>

            <label>
                <span>{{ __('Client') }} <span class="muted">{{ __('(optional)') }}</span></span>
                <input type="text" name="client_name" value="{{ old('client_name', $project->client_name) }}" maxlength="255">
            </label>

            <label>
                {{ __('Budget (ETB)') }}
                <input type="text" name="budget" inputmode="decimal" placeholder="250000.00" required
                       value="{{ old('budget', $project->exists ? \App\Support\Money::toInput($project->budget_santim) : '') }}">
            </label>

            <div class="actions">
                <button type="submit" class="button">{{ $project->exists ? __('Save changes') : __('Create project') }}</button>
                <a href="{{ $project->exists ? route('projects.show', [$organization, $project]) : route('projects.index', $organization) }}">{{ __('Cancel') }}</a>
            </div>
        </form>
    </section>
@endsection
