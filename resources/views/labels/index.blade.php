@extends('layouts.app')

@section('title', __('Labels'))

@section('content')
    <p class="crumbs">
        <a href="{{ route('organizations.index') }}">{{ __('Organizations') }}</a> /
        <a href="{{ route('organizations.show', $organization) }}">{{ $organization->name }}</a> /
        <a href="{{ route('organizations.settings', $organization) }}">{{ __('Settings') }}</a> /
        {{ __('Labels') }}
    </p>

    <h1>{{ __('Labels') }}</h1>

    <section class="card">
        <p class="muted">{{ __('Labels group tasks across every project of this organization.') }}</p>

        @if ($labels->isEmpty())
            <p class="empty">{{ __('No labels yet. Add the first one below.') }}</p>
        @else
            <ul class="m-0 list-none p-0">
                @foreach ($labels as $label)
                    @php($bag = $errors->getBag('label'.$label->id))
                    <li class="border-b border-line py-3">
                        <p class="mb-2">
                            @include('tasks.partials.label', ['label' => $label])
                            <span class="muted text-sm">{{ trans_choice('{0} Not used|{1} On :count task|[2,*] On :count tasks', (int) ($uses[$label->id] ?? 0), ['count' => (int) ($uses[$label->id] ?? 0)]) }}</span>
                        </p>

                        @if ($bag->any())
                            <div class="notice notice-error" role="alert">
                                <ul>
                                    @foreach ($bag->all() as $error)
                                        <li>{{ $error }}</li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif

                        <div class="inline-form">
                            <form method="POST" action="{{ route('labels.update', [$organization, $label]) }}" class="inline-form">
                                @csrf
                                @method('PUT')
                                <label>
                                    {{ __('Name') }}
                                    <input type="text" name="name" required maxlength="50" value="{{ $bag->any() ? old('name', $label->name) : $label->name }}">
                                </label>
                                <label>
                                    {{ __('Colour') }}
                                    <input type="color" name="color" class="h-10 w-16 p-1" value="{{ $bag->any() ? old('color', $label->color) : $label->color }}">
                                </label>
                                <button type="submit" class="button button-quiet">{{ __('Save') }}</button>
                            </form>

                            <form method="POST" action="{{ route('labels.destroy', [$organization, $label]) }}"
                                  onsubmit="return confirm(@js(__('Delete this label? It is removed from every task.')))">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="button button-danger">{{ __('Delete') }}</button>
                            </form>
                        </div>
                    </li>
                @endforeach
            </ul>

            <div class="mt-4">{{ $labels->links('partials.pagination') }}</div>
        @endif

        <h3>{{ __('Add a label') }}</h3>

        <form method="POST" action="{{ route('labels.store', $organization) }}" class="inline-form">
            @csrf
            <label>
                {{ __('Name') }}
                <input type="text" name="name" required maxlength="50" value="{{ $errors->any() ? old('name') : '' }}">
            </label>
            <label>
                {{ __('Colour') }}
                <input type="color" name="color" class="h-10 w-16 p-1" value="{{ $errors->any() ? old('color', '#5d6878') : '#5d6878' }}">
            </label>
            <button type="submit" class="button">{{ __('Add label') }}</button>
        </form>
    </section>
@endsection
