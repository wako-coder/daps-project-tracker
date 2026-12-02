@props(['title' => null, 'narrow' => false])

<section {{ $attributes->class(['card', 'card-narrow' => $narrow]) }}>
    @if ($title)
        <h2>{{ $title }}</h2>
    @endif

    {{ $slot }}
</section>
