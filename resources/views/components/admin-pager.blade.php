@props(['paginator'])
@if ($paginator->hasPages())
    <nav class="flex items-center justify-between gap-3 text-sm" aria-label="Pages">
        @if ($paginator->onFirstPage())
            <span class="qz-btn-ghost px-4 py-1.5 opacity-40">Previous</span>
        @else
            <a href="{{ $paginator->previousPageUrl() }}" class="qz-btn-ghost px-4 py-1.5" rel="prev">Previous</a>
        @endif
        <span class="text-slate-400">Page {{ $paginator->currentPage() }} of {{ $paginator->lastPage() }} · {{ $paginator->total() }} in all</span>
        @if ($paginator->hasMorePages())
            <a href="{{ $paginator->nextPageUrl() }}" class="qz-btn-ghost px-4 py-1.5" rel="next">Next</a>
        @else
            <span class="qz-btn-ghost px-4 py-1.5 opacity-40">Next</span>
        @endif
    </nav>
@endif
