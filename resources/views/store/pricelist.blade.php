@extends('store.layouts.app')

@section('title', 'Daftar Harga'.($game ? ' '.$game->name : ''))

@section('legacy')
<div class="container mt-4 mb-5">
    <div class="row align-items-center mb-3">
        <div class="col-md-7"><h5 class="mb-md-0">Daftar Harga</h5></div>
        @if ($game)
            <div class="col-md-5 account-card" style="background:none !important">
                <form method="get" action="{{ route('store.pricelist') }}">
                    <select class="form-select" id="game" name="game" onchange="this.form.submit()" aria-label="Game">
                        @foreach ($games as $g)<option value="{{ $g->slug }}" @selected($g->id === $game->id)>{{ $g->name }}</option>@endforeach
                    </select>
                </form>
            </div>
        @endif
    </div>

    <div class="card account-card">
        <div class="card-body responsiveTable">
            @if (! $game)
                <p class="mb-0">Belum ada produk.</p>
            @elseif ($rows->isEmpty())
                <p class="mb-0">Produk game ini sedang kosong.</p>
            @else
                @if ($rows->count() > 25)
                    <input type="search" id="price-search" class="form-control mb-3" placeholder="Cari item ..." aria-label="Cari item" autocomplete="off" style="max-width:320px">
                @endif
                <table class="table table-bordered store-table mb-0" id="price-table">
                    <thead><tr><th>Item</th><th>Kategori</th><th class="text-end">Harga</th></tr></thead>
                    <tbody>
                    @foreach ($rows as $row)
                        <tr>
                            <td>{{ $row['name'] }}</td>
                            <td>{{ $row['group'] ?: '-' }}</td>
                            <td class="text-end text-nowrap">
                                @if ($row['regular'] > $row['price'])<s>{{ rupiah($row['regular']) }}</s> &nbsp;@endif
                                <strong>{{ rupiah($row['price']) }}</strong>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            @endif
        </div>
    </div>

    @if ($game)
        <div class="d-flex justify-content-between align-items-center mt-3 gap-2 flex-wrap">
            <div id="price-pager" class="d-flex align-items-center gap-2" style="font-size:13px"></div>
            <a class="btn my-btn-primary ms-auto" href="{{ route('store.game', $game) }}">Top Up {{ $game->name }}</a>
        </div>
    @endif
</div>
@endsection

@push('scripts')
<script>
$(function () {
    var rows = $('#price-table tbody tr'), perPage = 25, page = 1;
    if (rows.length <= perPage) return;

    function draw() {
        var term = ($('#price-search').val() || '').trim().toLowerCase();
        var match = rows.filter(function () { return !term || $(this).text().toLowerCase().indexOf(term) !== -1; });
        var pages = Math.max(1, Math.ceil(match.length / perPage));
        page = Math.min(Math.max(1, page), pages);
        rows.hide();
        match.slice((page - 1) * perPage, page * perPage).show();

        var pager = $('#price-pager').empty();
        pager.append($('<span>').text(match.length ? ((page - 1) * perPage + 1) + '–' + Math.min(match.length, page * perPage) + ' dari ' + match.length : 'Item tidak ditemukan'));
        if (pages > 1) {
            pager.append($('<button type="button" class="btn my-btn-primary py-1 px-2" aria-label="Halaman sebelumnya">‹</button>').prop('disabled', page === 1).on('click', function () { page--; draw(); }));
            pager.append($('<button type="button" class="btn my-btn-primary py-1 px-2" aria-label="Halaman berikutnya">›</button>').prop('disabled', page === pages).on('click', function () { page++; draw(); }));
        }
    }

    $('#price-search').on('input', function () { page = 1; draw(); });
    draw();
});
</script>
@endpush
