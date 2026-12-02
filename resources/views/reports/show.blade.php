@extends('layouts.app')

@section('title', $report->title())

@section('content')
    <p class="crumbs">
        <a href="{{ route('organizations.index') }}">{{ __('Organizations') }}</a> /
        <a href="{{ route('organizations.show', $organization) }}">{{ $organization->name }}</a> /
        <a href="{{ route('reports.index', $organization) }}">{{ __('Reports') }}</a> /
        {{ $report->title() }}
    </p>

    <div class="heading-row">
        <h1>{{ $report->title() }}</h1>
        <div class="actions">
            @foreach ($formats as $format)
                <a class="button button-quiet" href="{{ request()->fullUrlWithQuery(['format' => $format]) }}">{{ $format === 'pdf' ? __('Download PDF') : __('Download Excel') }}</a>
            @endforeach
        </div>
    </div>

    @include('reports.partials.'.$type, ['report' => $report])

    @if ($type === 'budget')
        <section class="card">
            <div class="grid gap-6 pt-8 sm:grid-cols-2">
                <p class="border-t border-line pt-2">{{ __('Prepared by') }}</p>
                <p class="border-t border-line pt-2">{{ __('Approved by') }}</p>
            </div>
        </section>
    @endif
@endsection
