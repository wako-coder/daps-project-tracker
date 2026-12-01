@props(['tone' => null])

<span {{ $attributes->class(['badge', 'badge-done' => $tone === 'ok', 'priority-high' => $tone === 'danger', 'badge-in_progress' => $tone === 'strong']) }}>{{ $slot }}</span>
