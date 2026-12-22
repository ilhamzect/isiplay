@if ($paginator->hasPages())
    <div class="d-flex justify-content-between align-items-center mt-3">
        <span style="font-size:13px">Halaman {{ $paginator->currentPage() }} dari {{ $paginator->lastPage() }}</span>
        <div class="d-flex gap-2">
            @if (! $paginator->onFirstPage())<a class="btn my-btn-primary" href="{{ $paginator->previousPageUrl() }}">Sebelumnya</a>@endif
            @if ($paginator->hasMorePages())<a class="btn my-btn-primary" href="{{ $paginator->nextPageUrl() }}">Berikutnya</a>@endif
        </div>
    </div>
@endif
