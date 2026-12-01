@props(['href', 'active' => false])

<a href="{{ $href }}"
   @if ($active) aria-current="page" @endif
   {{ $attributes->class([
       'rounded px-2 py-2 text-sm no-underline',
       'bg-page font-semibold text-ink' => $active,
       'text-muted hover:bg-page hover:text-ink' => ! $active,
   ]) }}>{{ $slot }}</a>
