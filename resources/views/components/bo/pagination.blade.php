<nav class="flex items-center justify-between gap-3 border-t border-line px-5 py-3.5 text-sm" aria-label="Pagination">
    <p class="text-ink-muted">
        {{ $paginator->firstItem() ?? 0 }}–{{ $paginator->lastItem() ?? 0 }} sur <span class="font-semibold text-ink">{{ $paginator->total() }}</span>
    </p>
    <div class="flex items-center gap-1">
        @if ($paginator->onFirstPage())
            <span class="btn-outline btn-sm opacity-40" aria-disabled="true">Précédent</span>
        @else
            <a href="{{ $paginator->previousPageUrl() }}" class="btn-outline btn-sm" rel="prev">Précédent</a>
        @endif
        @if ($paginator->hasPages())
            @foreach ($elements as $element)
                @if (is_string($element))
                    <span class="hidden px-2 text-ink-muted sm:inline">…</span>
                @endif
                @if (is_array($element))
                    @foreach ($element as $page => $url)
                        @if ($page == $paginator->currentPage())
                            <span class="hidden h-8 min-w-8 items-center justify-center rounded-lg bg-kimia-noir px-2 text-xs font-semibold text-white sm:inline-flex" aria-current="page">{{ $page }}</span>
                        @else
                            <a href="{{ $url }}" class="hidden h-8 min-w-8 items-center justify-center rounded-lg px-2 text-xs font-medium text-ink-muted hover:bg-surface-raised sm:inline-flex">{{ $page }}</a>
                        @endif
                    @endforeach
                @endif
            @endforeach
        @elseif ($paginator->total() > 0)
            <span class="flex h-8 min-w-8 items-center justify-center rounded-lg bg-kimia-noir px-2 text-xs font-semibold text-white" aria-current="page">{{ $paginator->currentPage() }}</span>
        @endif
        @if ($paginator->hasMorePages())
            <a href="{{ $paginator->nextPageUrl() }}" class="btn-outline btn-sm" rel="next">Suivant</a>
        @else
            <span class="btn-outline btn-sm opacity-40" aria-disabled="true">Suivant</span>
        @endif
    </div>
</nav>
