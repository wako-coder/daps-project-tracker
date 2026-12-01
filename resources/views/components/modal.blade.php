{{-- A dialog opened by dispatching `open-modal` with its name, closed with Escape or the backdrop. --}}
@props(['name', 'title'])

<div x-data="{ show: false }" x-cloak x-show="show"
     x-on:open-modal.window="if ($event.detail === '{{ $name }}') show = true"
     x-on:close-modal.window="show = false"
     x-on:keydown.escape.window="show = false"
     class="fixed inset-0 z-40 flex items-center justify-center p-4"
     role="dialog" aria-modal="true" aria-labelledby="modal-{{ $name }}-title">
    <div class="absolute inset-0 bg-black/50" x-on:click="show = false"></div>

    <div class="card relative z-10 mb-0 w-full max-w-lg" x-trap.noscroll="show">
        <h2 id="modal-{{ $name }}-title">{{ $title }}</h2>
        {{ $slot }}
    </div>
</div>
