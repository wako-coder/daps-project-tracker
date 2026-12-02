@extends('layouts.app')

@section('title', $title)

@section('content')
    <article class="card">
        <h1>{{ $title }}</h1>

        {{-- This text is a starting draft written by the developers. It must be reviewed by a lawyer before the service takes payment. --}}
        <p class="notice notice-error">{{ __('Draft. This text has not yet been reviewed by a lawyer.') }}</p>

        @foreach ($sections as $heading => $paragraphs)
            <h2>{{ $heading }}</h2>
            @foreach ($paragraphs as $paragraph)
                <p>{{ $paragraph }}</p>
            @endforeach
        @endforeach

        <p class="muted text-sm">{{ __('Last updated: :date', ['date' => $updated]) }}</p>
    </article>
@endsection
