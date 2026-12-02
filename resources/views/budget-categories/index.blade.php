@extends('layouts.app')

@section('title', __('Budget categories'))

@section('content')
    <p class="crumbs">
        <a href="{{ route('organizations.index') }}">{{ __('Organizations') }}</a> /
        <a href="{{ route('organizations.show', $organization) }}">{{ $organization->name }}</a> /
        <a href="{{ route('organizations.settings', $organization) }}">{{ __('Settings') }}</a> /
        {{ __('Budget categories') }}
    </p>

    <h1>{{ __('Budget categories') }}</h1>

    <section class="card">
        <p class="muted">{{ __('Budgets and expenses of every project are sorted under these headings, in this order.') }}</p>

        @if ($active->isEmpty())
            <p class="empty">{{ __('No budget categories yet. Add the first one below.') }}</p>
        @else
            <ul class="m-0 list-none p-0">
                @foreach ($active as $category)
                    @php($bag = $errors->getBag('category'.$category->id))
                    <li class="border-b border-line py-3">
                        <p class="mb-2">
                            <strong>{{ $category->name }}</strong>
                            <span class="muted text-sm">@include('budget-categories.partials.uses', ['category' => $category])</span>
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
                            @if ($category->isUnallocated())
                                <p class="muted m-0 text-sm">{{ __('Budgets given as one total are kept here, so this category cannot be renamed or archived.') }}</p>
                            @else
                                <form method="POST" action="{{ route('budget-categories.update', [$organization, $category]) }}" class="inline-form">
                                    @csrf
                                    @method('PUT')
                                    <label>
                                        {{ __('Name') }}
                                        <input type="text" name="name" required maxlength="80" value="{{ $bag->any() ? old('name', $category->name) : $category->name }}">
                                    </label>
                                    <button type="submit" class="button button-quiet">{{ __('Save') }}</button>
                                </form>
                            @endif

                            <form method="POST" action="{{ route('budget-categories.update', [$organization, $category]) }}" class="inline-form">
                                @csrf
                                @method('PUT')
                                <button type="submit" name="move" value="up" class="button button-quiet" @disabled($loop->first)
                                        aria-label="{{ __('Move :name up', ['name' => $category->name]) }}">{{ __('Move up') }}</button>
                                <button type="submit" name="move" value="down" class="button button-quiet" @disabled($loop->last)
                                        aria-label="{{ __('Move :name down', ['name' => $category->name]) }}">{{ __('Move down') }}</button>
                            </form>

                            @unless ($category->isUnallocated())
                                <form method="POST" action="{{ route('budget-categories.archive', [$organization, $category]) }}"
                                      onsubmit="return confirm(@js(__('Archive this category? It stays on existing budgets and expenses but is no longer offered for new ones.')))">
                                    @csrf
                                    <button type="submit" class="button button-quiet">{{ __('Archive') }}</button>
                                </form>
                            @endunless
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif

        <h3>{{ __('Add a category') }}</h3>

        <form method="POST" action="{{ route('budget-categories.store', $organization) }}" class="inline-form">
            @csrf
            <label>
                {{ __('Name') }}
                <input type="text" name="name" required maxlength="80" value="{{ $errors->any() ? old('name') : '' }}">
            </label>
            <button type="submit" class="button">{{ __('Add category') }}</button>
        </form>
    </section>

    <section class="card">
        <h2>{{ __('Archived categories') }}</h2>
        <p class="muted">{{ __('Archived categories keep their history and stay on existing budgets and expenses. They are not offered for new entries.') }}</p>

        @if ($archived->isEmpty())
            <p class="empty">{{ __('No archived categories.') }}</p>
        @else
            <ul class="m-0 list-none p-0">
                @foreach ($archived as $category)
                    <li class="border-b border-line py-3">
                        <div class="inline-form justify-between">
                            <p class="m-0">
                                <strong>{{ $category->name }}</strong>
                                <x-badge>{{ __('Archived') }}</x-badge>
                                <span class="muted text-sm">
                                    @include('budget-categories.partials.uses', ['category' => $category])
                                    · {{ __('archived on :date', ['date' => \App\Support\Dates::format($category->archived_at->timezone(auth()->user()->timezone))]) }}
                                </span>
                            </p>

                            <form method="POST" action="{{ route('budget-categories.unarchive', [$organization, $category]) }}">
                                @csrf
                                <button type="submit" class="button button-quiet">{{ __('Unarchive') }}</button>
                            </form>
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
@endsection
