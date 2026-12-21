@if ($paginator->hasPages())
    <nav class="flex items-center justify-between gap-3 pt-4" aria-label="Paginação">
        <p class="text-xs text-muted mono">{{ $paginator->firstItem() }}–{{ $paginator->lastItem() }} de {{ $paginator->total() }}</p>
        <div class="flex gap-1.5">
            @if ($paginator->onFirstPage())
                <span class="btn-outline btn-sm opacity-40"><x-icon name="chevron-left" class="size-4"/></span>
            @else
                <a href="{{ $paginator->previousPageUrl() }}" class="btn-outline btn-sm" rel="prev" aria-label="Anterior"><x-icon name="chevron-left" class="size-4"/></a>
            @endif
            <span class="btn-ghost btn-sm mono pointer-events-none">{{ $paginator->currentPage() }} / {{ $paginator->lastPage() }}</span>
            @if ($paginator->hasMorePages())
                <a href="{{ $paginator->nextPageUrl() }}" class="btn-outline btn-sm" rel="next" aria-label="Próxima"><x-icon name="chevron-right" class="size-4"/></a>
            @else
                <span class="btn-outline btn-sm opacity-40"><x-icon name="chevron-right" class="size-4"/></span>
            @endif
        </div>
    </nav>
@endif
