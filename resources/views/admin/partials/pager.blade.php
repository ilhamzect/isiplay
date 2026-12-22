{{-- Server-side pages: same look as the client-side pager in admin.js. --}}
@if ($paginator->total() > 0)
    <div class="pager">
        <span class="pager-info">{{ $paginator->firstItem() }}–{{ $paginator->lastItem() }} dari {{ $paginator->total() }}</span>
        @if ($paginator->hasPages())
            @php($current = $paginator->currentPage())
            @php($last = $paginator->lastPage())
            @php($shown = collect([1, $last, $current - 1, $current, $current + 1])->filter(fn ($p) => $p >= 1 && $p <= $last)->unique()->sort()->values())
            <div class="pager-nav">
                @if ($paginator->onFirstPage())
                    <span class="pager-btn" aria-disabled="true" style="opacity:.4;display:grid;place-items:center">‹</span>
                @else
                    <a class="pager-btn" style="display:grid;place-items:center;text-decoration:none" href="{{ $paginator->previousPageUrl() }}" aria-label="Halaman sebelumnya">‹</a>
                @endif
                @foreach ($shown as $i => $p)
                    @if ($i > 0 && $p - $shown[$i - 1] > 1)<span class="pager-gap">…</span>@endif
                    <a class="pager-btn @if ($p === $current) current @endif" style="display:grid;place-items:center;text-decoration:none" href="{{ $paginator->url($p) }}" @if ($p === $current) aria-current="page" @endif>{{ $p }}</a>
                @endforeach
                @if ($paginator->hasMorePages())
                    <a class="pager-btn" style="display:grid;place-items:center;text-decoration:none" href="{{ $paginator->nextPageUrl() }}" aria-label="Halaman berikutnya">›</a>
                @else
                    <span class="pager-btn" aria-disabled="true" style="opacity:.4;display:grid;place-items:center">›</span>
                @endif
            </div>
        @endif
    </div>
@endif
