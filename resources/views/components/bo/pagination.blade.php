@if ($paginator->hasPages())
<nav class="flex items-center justify-between gap-3 border-t border-line px-5 py-3.5 text-sm" aria-label="Pagination">
    <p class="text-ink-muted">
        {{ $paginator->firstItem() }}–{{ $paginator->lastItem() }} sur <span class="font-semibold text-ink">{{ $paginator->total() }}</span>
    </p>
    <div class="flex items-center gap-1">
        @if ($paginator->onFirstPage())
            <span class="btn-outline btn-sm opacity-40">Précédent</span>
        @else
            <a href="{{ $paginator->previousPageUrl() }}" class="btn-outline btn-sm" rel="prev">Précédent</a>
        @endif
        @foreach ($elements as $element)
            @if (is_string($element))
                <span class="hidden px-2 text-ink-muted sm:inline">…</span>
            @endif
            @if (is_array($element))
                @foreach ($element as $page => $url)
                    @if ($page == $paginator->currentPage())
                        <span class="hidden h-8 min-w-8 items-center justify-center rounded-lg bg-kimia-noir px-2 text-xs font-semibold text-white sm:inline-flex">{{ $page }}</span>
                    @else
                        <a href="{{ $url }}" class="hidden h-8 min-w-8 items-center justify-center rounded-lg px-2 text-xs font-medium text-ink-muted hover:bg-surface-raised sm:inline-flex">{{ $page }}</a>
                    @endif
                @endforeach
            @endif
        @endforeach
        @if ($paginator->hasMorePages())
            <a href="{{ $paginator->nextPageUrl() }}" class="btn-outline btn-sm" rel="next">Suivant</a>
        @else
            <span class="btn-outline btn-sm opacity-40">Suivant</span>
        @endif
    </div>
</nav>
@endif
