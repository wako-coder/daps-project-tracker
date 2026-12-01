@props(['variant' => 'primary', 'href' => null])

@php($classes = ['button', 'button-quiet' => $variant === 'quiet', 'button-danger' => $variant === 'danger'])

@if ($href)
    <a href="{{ $href }}" {{ $attributes->class($classes) }}>{{ $slot }}</a>
@else
    <button {{ $attributes->merge(['type' => 'submit'])->class($classes) }}>{{ $slot }}</button>
@endif
