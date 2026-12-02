@extends('layouts.app')

@section('title', __('Organizations'))

@section('content')
    @if ($organizations->isEmpty())
        {{-- First visit: set up the organization, then go straight to its first project. --}}
        <section class="card max-w-2xl">
            <h1>{{ __('Set up your organization') }}</h1>
            <p class="muted">{{ __('Your company, NGO or team. You become its owner and can invite people afterwards.') }}</p>

            <form method="POST" action="{{ route('organizations.store') }}" class="stack">
                @csrf
                <label>
                    {{ __('Name of the organization') }}
                    <input type="text" name="name" value="{{ old('name') }}" required maxlength="255" autofocus>
                </label>

                <fieldset class="m-0 border-0 p-0">
                    <legend class="mb-2 text-sm font-semibold">{{ __('What kind of work are your projects?') }}</legend>
                    <div class="grid gap-2 sm:grid-cols-3">
                        @foreach (['construction' => [__('Construction'), __('Starts from the building template.')], 'ngo' => [__('NGO programme'), __('Starts from the programme template.')], 'other' => [__('Something else'), __('Starts from an empty project.')]] as $value => [$label, $hint])
                            <label class="choice">
                                <input type="radio" name="kind" value="{{ $value }}" @checked(old('kind', 'construction') === $value)>
                                <span><strong>{{ $label }}</strong><small class="muted">{{ $hint }}</small></span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>

                <label class="flex-row items-center gap-2 font-normal">
                    <input type="hidden" name="sample" value="0">
                    <input type="checkbox" name="sample" value="1" @checked(old('sample'))>
                    {{ __('Instead, add a finished sample project to look around in first') }}
                </label>

                <button type="submit" class="button self-start">{{ __('Continue') }}</button>
            </form>

            <p class="muted mb-0 mt-4 text-sm">{{ __('Were you invited? Open the link in the invitation email, or ask an admin to add you by email.') }}</p>
        </section>
    @else
        <h1>{{ __('Your organizations') }}</h1>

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

        <details class="card" id="create" @if (request()->boolean('create')) open @endif>
            <summary class="cursor-pointer font-semibold">{{ __('Create another organization') }}</summary>
            <p class="muted mt-3">{{ __('You become its first admin.') }}</p>

            <form method="POST" action="{{ route('organizations.store') }}" class="inline-form">
                @csrf
                <label class="grow">
                    {{ __('Name') }}
                    <input type="text" name="name" value="{{ old('name') }}" required maxlength="255">
                </label>
                <label class="flex-row items-center gap-2 font-normal">
                    <input type="hidden" name="sample" value="0">
                    <input type="checkbox" name="sample" value="1">
                    {{ __('Add a sample project to look around in') }}
                </label>
                <button type="submit" class="button">{{ __('Create') }}</button>
            </form>
        </details>
    @endif
@endsection
