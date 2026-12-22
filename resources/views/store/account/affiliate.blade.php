@extends('store.account.shell')

@section('title', 'Afiliasi')

@section('member')
    <div class="row mb-3">
        <div class="col-md-12"><h5 class="mb-1">Afiliasi</h5>
            <p class="mb-0" style="font-size:13px">Komisi {{ rtrim(rtrim(number_format($percent, 2, ',', '.'), '0'), ',') }}% dari {{ $base === 'price' ? 'harga' : 'profit' }} setiap pesanan teman yang mendaftar lewat tautanmu.</p>
        </div>
    </div>

    <div class="card account-card mb-3">
        <div class="card-body">
            <label class="form-label" for="ref-link">Tautan kamu</label>
            <div class="input-group">
                <input class="form-control" readonly value="{{ $link }}" id="ref-link">
                <button class="btn my-btn-primary" type="button" id="copy-ref">Salin</button>
            </div>
        </div>
    </div>

    <div class="row">
        <div class="col-md-6 mb-3"><div class="card account-card"><div class="card-body"><h6 class="mb-2">Teman Terdaftar</h6><h4 class="mb-0">{{ $referrals }}</h4></div></div></div>
        <div class="col-md-6 mb-3"><div class="card account-card"><div class="card-body"><h6 class="mb-2">Total Komisi</h6><h4 class="mb-0">{{ rupiah($earned) }}</h4></div></div></div>
    </div>

    <div class="card account-card">
        <div class="card-body responsiveTable">
            <h6 class="mb-3">Riwayat Komisi</h6>
            @if ($commissions->isEmpty())
                <p class="mb-0">Belum ada komisi.</p>
            @else
                <table class="table table-bordered store-table mb-0">
                    <thead><tr><th>Date</th><th>Product</th><th>Status</th><th>Amount</th></tr></thead>
                    <tbody>
                    @foreach ($commissions as $c)
                        <tr>
                            <td class="text-nowrap">{{ $c->created_at->format('d M Y H:i') }}</td>
                            <td>{{ $c->order?->product_name ?? 'Pesanan' }}</td>
                            <td><span class="status-{{ $c->status === 'cancelled' ? 'canceled' : 'completed' }}">{{ $c->status === 'cancelled' ? 'Dibatalkan' : 'Masuk' }}</span></td>
                            <td class="text-nowrap">+{{ number_format((float) $c->amount, 0, ',', '.') }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            @endif
        </div>
    </div>
@endsection

@push('scripts')
<script>
document.getElementById('copy-ref').addEventListener('click', async e => {
    const el = document.getElementById('ref-link');
    try { await navigator.clipboard.writeText(el.value); } catch { el.select(); document.execCommand('copy'); }
    e.target.textContent = 'Tersalin';
    setTimeout(() => e.target.textContent = 'Salin', 1500);
});
</script>
@endpush
