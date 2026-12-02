@props(['href', 'active' => false])

<a href="{{ $href }}"
   @if ($active) aria-current="page" @endif
   {{ $attributes->class([
       'nav-link rounded px-2 py-2 text-sm no-underline',
       'nav-link-active font-semibold text-ink' => $active,
       'text-muted hover:text-ink' => ! $active,
   ]) }}>{{ $slot }}</a>
