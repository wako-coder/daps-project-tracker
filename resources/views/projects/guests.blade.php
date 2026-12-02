@extends('layouts.app')

@section('title', __('Guests of :project', ['project' => $project->name]))

@section('content')
    <p class="crumbs">
        <a href="{{ route('organizations.index') }}">{{ __('Organizations') }}</a> /
        <a href="{{ route('organizations.show', $organization) }}">{{ $organization->name }}</a> /
        <a href="{{ route('projects.show', [$organization, $project]) }}">{{ $project->name }}</a> /
        {{ __('Guests') }}
    </p>

    @include('projects.partials.header')

    <h1>{{ __('Guests') }}</h1>

    <section class="card">
        <p class="muted text-sm">{{ __('A guest is someone outside your organization, such as a client or consultant, who follows this one project. They see its tasks, milestones, files and comments. They never see budgets, expenses, costs, time, other projects or your member list, and they do not count as members of your plan.') }}</p>

        @if (session('guest_link'))
            <p class="notice">{{ __('Invitation link:') }} <input type="text" readonly value="{{ session('guest_link') }}" class="w-full font-mono text-sm" onclick="this.select()" aria-label="{{ __('Invitation link') }}"></p>
        @endif

        @if ($guests->isEmpty() && $invitations->isEmpty())
            <p class="empty">{{ __('This project has no guests.') }}</p>
        @else
            <div class="table-wrap">
                <table>
                    <thead><tr><th>{{ __('Guest') }}</th><th>{{ __('Can comment') }}</th><th></th></tr></thead>
                    <tbody>
                        @foreach ($guests as $guest)
                            <tr>
                                <td>{{ $guest->user?->name }} <span class="muted">· {{ $guest->user?->email }}</span></td>
                                <td>
                                    <form method="POST" action="{{ route('guests.update', [$organization, $project, $guest->id]) }}" class="inline-form">
                                        @csrf
                                        @method('PUT')
                                        <input type="hidden" name="can_comment" value="{{ $guest->can_comment ? 0 : 1 }}">
                                        {{ $guest->can_comment ? __('Yes') : __('No') }}
                                        <button type="submit" class="link-button">{{ $guest->can_comment ? __('Stop comments') : __('Allow comments') }}</button>
                                    </form>
                                </td>
                                <td class="actions">
                                    <form method="POST" action="{{ route('guests.destroy', [$organization, $project, $guest->id]) }}"
                                          onsubmit="return confirm(@js(__('Remove this guest from the project?')))">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="link-button danger">{{ __('Remove') }}</button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                        @foreach ($invitations as $invitation)
                            <tr class="muted">
                                <td>{{ $invitation->email }} <span class="badge">{{ __('Invited') }}</span></td>
                                <td>{{ $invitation->can_comment ? __('Yes') : __('No') }}</td>
                                <td class="actions">
                                    <form method="POST" action="{{ route('guests.revoke', [$organization, $project, $invitation->id]) }}">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="link-button danger">{{ __('Withdraw') }}</button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        <h3>{{ __('Invite a guest') }}</h3>
        @if ($allowed)
            <form method="POST" action="{{ route('guests.store', [$organization, $project]) }}" class="inline-form">
                @csrf
                <label>{{ __('Email') }} <input type="email" name="email" value="{{ old('email') }}" required maxlength="255"></label>
                <label class="inline-flex flex-row items-center gap-2"><input type="checkbox" name="can_comment" value="1"> {{ __('May comment on tasks') }}</label>
                <button type="submit" class="button">{{ __('Invite') }}</button>
            </form>
        @else
            <p class="notice notice-error">{{ __('Guests are part of the Team and Business plans.') }} <a href="{{ route('billing.show', $organization) }}">{{ __('Plan and billing') }}</a></p>
        @endif
    </section>
@endsection
