@extends('layouts.app')

@section('title', __('Risks and issues of :project', ['project' => $project->name]))

@section('content')
    @php($levels = ['high' => __('High'), 'medium' => __('Medium'), 'low' => __('Low')])
    @php($statuses = ['open' => __('Open'), 'mitigating' => __('Being handled'), 'closed' => __('Closed')])

    <p class="crumbs">
        <a href="{{ route('organizations.index') }}">{{ __('Organizations') }}</a> /
        <a href="{{ route('organizations.show', $organization) }}">{{ $organization->name }}</a> /
        <a href="{{ route('projects.show', [$organization, $project]) }}">{{ $project->name }}</a> /
        {{ __('Risks and issues') }}
    </p>

    @include('projects.partials.header')

    <h1>{{ __('Risks and issues') }}</h1>

    <section class="card">
        <dl class="stats">
            <div><dt>{{ __('High') }} <small>(15–25)</small></dt><dd class="{{ $counts['high'] ? 'danger' : '' }}">{{ $counts['high'] }}</dd></div>
            <div><dt>{{ __('Medium') }} <small>(8–14)</small></dt><dd>{{ $counts['medium'] }}</dd></div>
            <div><dt>{{ __('Low') }} <small>(1–7)</small></dt><dd>{{ $counts['low'] }}</dd></div>
            <div><dt>{{ __('Open issues') }}</dt><dd>{{ $counts['issues'] }}</dd></div>
        </dl>
        <p class="muted text-sm">{{ __('Score = likelihood × impact, each from 1 to 5. An issue is already happening, so its likelihood is 5.') }}</p>
    </section>

    <section class="card">
        <nav class="filter" aria-label="{{ __('Show') }}">
            <a href="{{ route('risks.index', [$organization, $project]) }}" @class(['current' => ! $showClosed])>{{ __('Open') }}</a>
            <a href="{{ route('risks.index', [$organization, $project, 'closed' => 1]) }}" @class(['current' => $showClosed])>{{ __('Including closed') }}</a>
        </nav>

        @if ($risks->isEmpty())
            <p class="empty">{{ __('Nothing in the register yet.') }}</p>
        @else
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>{{ __('Entry') }}</th>
                            <th class="num">{{ __('Score') }}</th>
                            <th>{{ __('Status') }}</th>
                            <th>{{ __('Owner') }}</th>
                            <th>{{ __('Review by') }}</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($risks as $risk)
                            <tr>
                                <td>
                                    <span class="badge">{{ $risk->kind === 'issue' ? __('Issue') : __('Risk') }}</span>
                                    <strong>{{ $risk->title }}</strong>
                                    @if ($risk->response)<br><span class="muted text-sm">{{ Str::limit($risk->response, 140) }}</span>@endif
                                </td>
                                <td class="num">
                                    <span @class(['badge', 'priority-high' => $risk->level() === 'high', 'badge-in_progress' => $risk->level() === 'medium'])>{{ $risk->score() }} · {{ $levels[$risk->level()] }}</span>
                                </td>
                                <td>{{ $statuses[$risk->status] }}</td>
                                <td>{{ $risk->owner?->name ?? '—' }}</td>
                                <td @class(['danger' => $risk->review_date?->isPast() && $risk->status !== 'closed'])>{{ \App\Support\Dates::format($risk->review_date) ?? '—' }}</td>
                                <td class="actions">
                                    @if ($role->canWrite())
                                        <a href="{{ route('risks.edit', [$organization, $project, $risk]) }}">{{ __('Edit') }}</a>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="mt-4">{{ $risks->links('partials.pagination') }}</div>
        @endif

        @if ($role->canWrite())
            <h3>{{ __('Add to the register') }}</h3>
            <form method="POST" action="{{ route('risks.store', [$organization, $project]) }}" class="stack">
                @csrf
                @include('risks.partials.fields', ['risk' => null])
                <div><button type="submit" class="button">{{ __('Add') }}</button></div>
            </form>
        @endif
    </section>
@endsection
