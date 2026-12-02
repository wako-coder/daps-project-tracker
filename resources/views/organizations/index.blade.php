@extends('layouts.app')

@section('title', __('Organizations'))

@section('content')
    <h1>{{ __('Your organizations') }}</h1>

    @if ($organizations->isEmpty())
        <p class="empty">{{ __('You are not a member of any organization yet. Create one below, or ask an admin to add you by email.') }}</p>
    @else
        <ul class="tiles">
            @foreach ($organizations as $organization)
                <li>
                    <a class="tile" href="{{ route('organizations.show', $organization) }}">
                        <strong>{{ $organization->name }}</strong>
                        <span class="badge">{{ __($organization->pivot->role) }}</span>
                        <span class="muted">
                            {{ trans_choice(':count project|:count projects', $organization->projects_count) }}
                            · {{ trans_choice(':count member|:count members', $organization->users_count) }}
                        </span>
                    </a>
                </li>
            @endforeach
        </ul>

        <div class="mb-5">{{ $organizations->links('partials.pagination') }}</div>
    @endif

    <section class="card">
        <h2>{{ __('Create an organization') }}</h2>
        <p class="muted">{{ __('You become its first admin.') }}</p>

        <form method="POST" action="{{ route('organizations.store') }}" class="inline-form">
            @csrf
            <label class="grow">
                {{ __('Name') }}
                <input type="text" name="name" value="{{ old('name') }}" required maxlength="255">
            </label>
            <label class="flex-row items-center gap-2 font-normal">
                <input type="hidden" name="sample" value="0">
                <input type="checkbox" name="sample" value="1" checked>
                {{ __('Add a sample project to look around in') }}
            </label>
            <button type="submit" class="button">{{ __('Create') }}</button>
        </form>
    </section>
@endsection
