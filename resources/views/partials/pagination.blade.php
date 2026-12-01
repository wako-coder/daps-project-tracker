@if ($paginator->hasPages())
    <nav class="flex items-center justify-between gap-4 text-sm" aria-label="{{ __('Pages') }}">
        @if ($paginator->onFirstPage())
            <span class="muted">{{ __('Previous') }}</span>
        @else
            <a href="{{ $paginator->previousPageUrl() }}" rel="prev">{{ __('Previous') }}</a>
        @endif

        <span class="muted">{{ __('Page :current of :last', ['current' => $paginator->currentPage(), 'last' => $paginator->lastPage()]) }}</span>

        @if ($paginator->hasMorePages())
            <a href="{{ $paginator->nextPageUrl() }}" rel="next">{{ __('Next') }}</a>
        @else
            <span class="muted">{{ __('Next') }}</span>
        @endif
    </nav>
@endif
