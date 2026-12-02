@extends('layouts.app')

@section('title', __('Forms of :project', ['project' => $project->name]))

@section('content')
    <p class="crumbs">
        <a href="{{ route('organizations.index') }}">{{ __('Organizations') }}</a> /
        <a href="{{ route('organizations.show', $organization) }}">{{ $organization->name }}</a> /
        <a href="{{ route('projects.show', [$organization, $project]) }}">{{ $project->name }}</a> /
        {{ __('Forms') }}
    </p>

    @include('projects.partials.header')

    <h1>{{ __('Forms') }}</h1>

    <section class="card">
        <p class="muted text-sm">{{ __('A form is a public page: anyone you give its link to can send a request or report without an account, and it becomes a task in this project. Automations run on it like on any new task.') }}</p>

        @forelse ($forms as $form)
            <div class="border-b border-line py-3 last:border-b-0">
                <p class="m-0">
                    <strong>{{ $form->title }}</strong>
                    @unless ($form->active)<span class="badge">{{ __('Off') }}</span>@endunless
                    <span class="muted">· {{ trans_choice('{0} nothing received yet|{1} 1 received|[2,*] :count received', $form->submissions_count) }}</span>
                </p>
                <p class="my-2"><input type="text" readonly value="{{ route('intake.show', $form->token) }}" class="w-full font-mono text-sm" onclick="this.select()" aria-label="{{ __('Link of the form :form', ['form' => $form->title]) }}"></p>
                <div class="flex flex-wrap items-start gap-4">
                    <form method="POST" action="{{ route('intake.update', [$organization, $project, $form->id]) }}">
                        @csrf
                        @method('PUT')
                        <input type="hidden" name="active" value="{{ $form->active ? 0 : 1 }}">
                        <button type="submit" class="link-button">{{ $form->active ? __('Turn off') : __('Turn on') }}</button>
                    </form>
                    <details>
                        <summary>{{ __('Edit') }}</summary>
                        <form method="POST" action="{{ route('intake.update', [$organization, $project, $form->id]) }}" class="stack mt-2">
                            @csrf
                            @method('PUT')
                            @include('intake.fields', ['form' => $form])
                            <div><button type="submit" class="button">{{ __('Save') }}</button></div>
                        </form>
                    </details>
                    <form method="POST" action="{{ route('intake.destroy', [$organization, $project, $form->id]) }}"
                          onsubmit="return confirm(@js(__('Delete this form? Its link will stop working. The tasks it made stay.')))">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="link-button danger">{{ __('Delete') }}</button>
                    </form>
                </div>
            </div>
        @empty
            <p class="empty">{{ __('No forms yet.') }}</p>
        @endforelse

        <h3>{{ __('New form') }}</h3>
        <form method="POST" action="{{ route('intake.store', [$organization, $project]) }}" class="stack">
            @csrf
            @include('intake.fields', ['form' => null])
            <div><button type="submit" class="button">{{ __('Create form') }}</button></div>
        </form>
    </section>
@endsection
