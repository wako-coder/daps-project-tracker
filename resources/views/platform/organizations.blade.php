@extends('layouts.app')

@section('title', __('Service admin'))

@section('content')
    <div class="heading-row">
        <h1>{{ __('Service admin') }}</h1>
        <a class="button button-quiet" href="{{ route('platform.payments') }}">{{ __('Payments') }}</a>
    </div>

    <section class="card">
        <h2>{{ __('Organizations') }}</h2>

        <form method="GET" class="inline-form mb-4">
            <label class="grow">
                {{ __('Name') }}
                <input type="search" name="q" value="{{ $search }}">
            </label>
            <button type="submit" class="button button-quiet">{{ __('Search') }}</button>
        </form>

        @if ($organizations->isEmpty())
            <p class="empty">{{ __('No organizations found.') }}</p>
        @else
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>{{ __('Organization') }}</th>
                            <th>{{ __('Owner') }}</th>
                            <th>{{ __('Plan') }}</th>
                            <th class="num">{{ __('Members') }}</th>
                            <th class="num">{{ __('Projects') }}</th>
                            <th class="num">{{ __('File storage') }}</th>
                            <th>{{ __('Last active') }}</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($organizations as $organization)
                            <tr>
                                <td>
                                    {{ $organization->name }}
                                    @if ($organization->trashed())<span class="badge priority-high">{{ __('Deleted') }}</span>@endif
                                    @if ($organization->isSuspended())<span class="badge priority-high">{{ __('Suspended') }}</span>@endif
                                </td>
                                <td>{{ $organization->owner_email ?? '—' }}</td>
                                <td>{{ $organization->plan_name }} <span class="muted text-sm">({{ $organization->plan_state }})</span></td>
                                <td class="num">{{ $organization->users_count }}</td>
                                <td class="num">{{ $organization->projects_count }}</td>
                                <td class="num">{{ \App\Support\Collaboration\AttachmentStore::readableSize($organization->storage_bytes) }}</td>
                                <td class="whitespace-nowrap">{{ $organization->last_active_at ? \Illuminate\Support\Carbon::parse($organization->last_active_at)->diffForHumans() : '—' }}</td>
                                <td class="actions">
                                    @if ($organization->isSuspended())
                                        <form method="POST" action="{{ route('platform.organizations.restore', $organization) }}">
                                            @csrf
                                            <button type="submit" class="link-button">{{ __('Restore') }}</button>
                                        </form>
                                    @else
                                        <form method="POST" action="{{ route('platform.organizations.suspend', $organization) }}" class="inline-form">
                                            @csrf
                                            <label>
                                                <span class="sr-only">{{ __('Reason for suspending :name', ['name' => $organization->name]) }}</span>
                                                <input type="text" name="reason" required maxlength="500" placeholder="{{ __('Reason') }}">
                                            </label>
                                            <button type="submit" class="link-button danger">{{ __('Suspend') }}</button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="mt-4">{{ $organizations->links('partials.pagination') }}</div>
        @endif
    </section>
@endsection
