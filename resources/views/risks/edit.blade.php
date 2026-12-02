@extends('layouts.app')

@section('title', $risk->title)

@section('content')
    <p class="crumbs">
        <a href="{{ route('projects.show', [$organization, $project]) }}">{{ $project->name }}</a> /
        <a href="{{ route('risks.index', [$organization, $project]) }}">{{ __('Risks and issues') }}</a> /
        {{ $risk->title }}
    </p>

    @include('projects.partials.header')

    <section class="card">
        <h1>{{ $risk->title }}</h1>

        <form method="POST" action="{{ route('risks.update', [$organization, $project, $risk]) }}" class="stack">
            @csrf
            @method('PUT')
            @include('risks.partials.fields', ['risk' => $risk])
            <label class="max-w-xs">
                {{ __('Status') }}
                <select name="status">
                    @foreach (['open' => __('Open'), 'mitigating' => __('Being handled'), 'closed' => __('Closed')] as $value => $label)
                        <option value="{{ $value }}" @selected(old('status', $risk->status) === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <div class="actions">
                <button type="submit" class="button">{{ __('Save changes') }}</button>
                <a href="{{ route('risks.index', [$organization, $project]) }}">{{ __('Cancel') }}</a>
            </div>
        </form>

        <form method="POST" action="{{ route('risks.destroy', [$organization, $project, $risk]) }}" class="mt-4"
              onsubmit="return confirm(@js(__('Delete this entry from the register?')))">
            @csrf
            @method('DELETE')
            <button type="submit" class="button button-danger">{{ __('Delete') }}</button>
        </form>
    </section>
@endsection
