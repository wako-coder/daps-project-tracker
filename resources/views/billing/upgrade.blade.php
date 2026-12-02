@extends('layouts.app')

@section('title', $feature)

@section('content')
    <section class="card card-narrow">
        <h1>{{ $feature }}</h1>
        <p>{{ __(':feature is part of the :needs plan. :organization is on the :current plan.', ['feature' => $feature, 'needs' => $needs, 'organization' => $organization->name, 'current' => $current]) }}</p>
        <p class="muted text-sm">{{ __('Anything already entered is kept, and comes back as it was when the plan includes it again.') }}</p>
        @if ($role->canManage() && Route::has('billing.show'))
            <p><a class="button" href="{{ route('billing.show', $organization) }}">{{ __('See plans') }}</a></p>
        @else
            <p class="muted">{{ __('Ask the owner of :organization to change the plan.', ['organization' => $organization->name]) }}</p>
        @endif
    </section>
@endsection
