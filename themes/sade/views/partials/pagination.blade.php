@if ($paginator->hasPages())
    <nav role="navigation" aria-label="{{ __('Sayfalama') }}" class="mt-10 flex items-center justify-center gap-1">
        @if ($paginator->onFirstPage())
            <span class="btn btn-outline opacity-40" aria-disabled="true">{{ __('Önceki') }}</span>
        @else
            <a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="btn btn-outline">{{ __('Önceki') }}</a>
        @endif

        @if (method_exists($paginator, 'lastPage'))
            <span class="px-4 text-sm text-muted">{{ __(':current / :last', ['current' => $paginator->currentPage(), 'last' => $paginator->lastPage()]) }}</span>
        @endif

        @if ($paginator->hasMorePages())
            <a href="{{ $paginator->nextPageUrl() }}" rel="next" class="btn btn-outline">{{ __('Sonraki') }}</a>
        @else
            <span class="btn btn-outline opacity-40" aria-disabled="true">{{ __('Sonraki') }}</span>
        @endif
    </nav>
@endif
