{{--
    The Hojiko mark: an H whose crossbar is a tick, work done. The same drawing
    is in public/brand/hojiko-mark.svg (favicons and app icons are made from it).
    <x-logo />            mark and name
    <x-logo :name="false" /> the mark alone
--}}
@props(['name' => true, 'size' => 28])
<span {{ $attributes->merge(['class' => 'inline-flex items-center gap-2']) }}>
    <svg width="{{ $size }}" height="{{ $size }}" viewBox="0 0 64 64" aria-hidden="true" focusable="false" class="shrink-0">
        <rect width="64" height="64" rx="16" fill="var(--brand, #1d5c48)"/>
        <path d="M21 31.5 29.5 39.5 43 25.5" fill="none" stroke="var(--gold, #e3a83b)" stroke-width="6.5" stroke-linecap="round" stroke-linejoin="round"/>
        <rect x="13" y="13" width="10" height="38" rx="5" fill="#fff"/>
        <rect x="41" y="13" width="10" height="38" rx="5" fill="#fff"/>
    </svg>
    @if ($name)
        <span class="font-display text-[1.35em] font-semibold leading-none tracking-tight text-ink">Hojiko</span>
    @endif
</span>
