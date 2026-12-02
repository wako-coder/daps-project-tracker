@extends('layouts.app')

@section('title', $organization->name)

@section('content')
    @if (auth()->user()->tour_completed_at === null)
        @push('tour')
            @include('partials.tour', ['organization' => $organization])
        @endpush
    @endif

    @php($isAdmin = $role->canManage())

    <p class="crumbs"><a href="{{ route('organizations.index') }}">{{ __('Organizations') }}</a> / {{ $organization->name }}</p>

    <div class="heading-row">
        <h1>{{ $organization->name }} <span class="badge">{{ __('you are :role', ['role' => __($role->value)]) }}</span></h1>
        @if ($isAdmin)
            <a class="button" data-tour="new-project" href="{{ route('projects.create', $organization) }}">{{ __('New project') }}</a>
        @endif
    </div>

    @include('dashboard.partials.getting-started')

    <section class="card">
        <h2>{{ __('Projects') }}</h2>

        @if ($projects->isEmpty())
            <p class="empty">{{ __('No projects yet.') }}{{ $isAdmin ? '' : ' '.__('An admin can create one.') }}</p>
            @if ($isAdmin)
                <p class="mb-0"><a class="button" href="{{ route('projects.create', $organization) }}">{{ __('Create your first project') }}</a></p>
            @endif
        @else
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>{{ __('Project') }}</th>
                            <th class="num">{{ __('Tasks') }}</th>
                            <th class="num">{{ __('Budget') }}</th>
                            <th class="num">{{ __('Spent') }}</th>
                            <th>{{ __('Spent vs budget') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($projects as $project)
                            <tr>
                                <td><a href="{{ route('projects.show', [$organization, $project]) }}">{{ $project->name }}</a></td>
                                <td class="num">{{ $project->tasks_count }}</td>
                                <td class="num">{{ \App\Support\Money::format($project->budget_santim) }}</td>
                                <td class="num">{{ \App\Support\Money::format($project->spent()) }}</td>
                                <td>
                                    @include('partials.budget-bar', ['project' => $project])
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="mt-4">{{ $projects->links('partials.pagination') }}</div>
        @endif
    </section>

    <section class="card">
        <h2 id="members">{{ __('Members') }}</h2>

        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>{{ __('Name') }}</th>
                        <th>{{ __('Email') }}</th>
                        <th>{{ __('Role') }}</th>
                        @if ($isAdmin)
                            <th></th>
                        @endif
                    </tr>
                </thead>
                <tbody>
                    @foreach ($members as $member)
                        <tr>
                            <td>{{ $member->name }}</td>
                            <td>{{ $member->email }}</td>
                            <td>
                                @if ($isAdmin && $member->pivot->role !== 'owner')
                                    <form method="POST" action="{{ route('members.update', [$organization, $member]) }}" class="inline-form">
                                        @csrf
                                        @method('PUT')
                                        <select name="role" aria-label="{{ __('Role for :name', ['name' => $member->name]) }}">
                                            @foreach ($roles as $option)
                                                <option value="{{ $option->value }}" @selected($member->pivot->role === $option->value)>{{ $option->label() }}</option>
                                            @endforeach
                                        </select>
                                        <button type="submit" class="button button-quiet">{{ __('Save') }}</button>
                                    </form>
                                @else
                                    <span class="badge">{{ __($member->pivot->role) }}</span>
                                @endif
                            </td>
                            @if ($isAdmin)
                                <td class="actions">
                                    @if ($member->pivot->role !== 'owner')
                                        <form method="POST" action="{{ route('members.destroy', [$organization, $member]) }}">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="link-button danger">{{ __('Remove') }}</button>
                                        </form>
                                    @endif
                                </td>
                            @endif
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="mt-4">{{ $members->links('partials.pagination') }}</div>

        @if ($isAdmin)
            @if ($invitations->isNotEmpty())
                <h3>{{ __('Pending invitations') }}</h3>
                <div class="table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th>{{ __('Email') }}</th>
                                <th>{{ __('Role') }}</th>
                                <th>{{ __('Expires') }}</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($invitations as $invitation)
                                <tr>
                                    <td>{{ $invitation->email }}</td>
                                    <td><span class="badge">{{ __($invitation->role->value) }}</span></td>
                                    <td>{{ \App\Support\Dates::format($invitation->expires_at) }}</td>
                                    <td class="actions">
                                        <form method="POST" action="{{ route('invitations.destroy', [$organization, $invitation]) }}">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="link-button danger">{{ __('Revoke') }}</button>
                                        </form>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            @include('time.partials.rates')

            <h3>{{ __('Add a member') }}</h3>
            @if ($invitationsEnabled)
                <p class="muted">{{ __('Enter their email. If they already have an account they are added straight away; otherwise they are emailed an invitation link.') }}</p>
            @else
                <p class="muted">{{ __('They need an account first. Enter the email they registered with.') }}</p>
            @endif

            <form method="POST" action="{{ route('members.store', $organization) }}" class="inline-form">
                @csrf
                <label class="grow">
                    {{ __('Email') }}
                    <input type="email" name="email" value="{{ old('email') }}" required>
                </label>
                <label>
                    {{ __('Role') }}
                    <select name="role">
                        @foreach ($roles as $option)
                            <option value="{{ $option->value }}" @selected(old('role', 'member') === $option->value)>{{ $option->label() }}</option>
                        @endforeach
                    </select>
                </label>
                <button type="submit" class="button">{{ __('Add member') }}</button>
            </form>
        @endif
    </section>
@endsection
