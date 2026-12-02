@extends('layouts.app')

@section('title', __('Notifications'))

@section('content')
    <div class="heading-row">
        <h1>{{ __('Notifications') }}</h1>
        @if (auth()->user()->unreadNotifications()->exists())
            <form method="POST" action="{{ route('notifications.read-all') }}">
                @csrf
                <button type="submit" class="button button-quiet">{{ __('Mark all as read') }}</button>
            </form>
        @endif
    </div>

    <section class="card">
        @if ($notifications->isEmpty())
            <p class="empty">{{ __('No notifications yet.') }}</p>
        @else
            <ul class="m-0 list-none p-0">
                @foreach ($notifications as $notification)
                    <li class="border-b border-line py-3 first:pt-0 last:border-b-0 last:pb-0">@include('notifications.partials.item')</li>
                @endforeach
            </ul>

            <div class="mt-4">{{ $notifications->links('partials.pagination') }}</div>
        @endif
    </section>

    @include('notifications.partials.preferences')
@endsection
