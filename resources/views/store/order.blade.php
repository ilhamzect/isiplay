@extends('store.layouts.app')

@section('title', 'Pesanan '.$order->invoice)

@php
    use App\Domain\Ordering\OrderStatus as S;
    $st = $order->status;
    $pay = $order->payment_payload ?? [];
    $whatsapp = preg_replace('/\D/', '', (string) setting('store.whatsapp'));
    $labels = ['user_id' => 'User ID', 'zone' => 'Zone / Server', 'nickname' => 'Nickname'];
    $info = match (true) {
        $st === S::Paid => ['Informasi Paid', 'Pembayaran Anda telah kami terima. Saat ini, pesanan Anda sedang menunggu antrian untuk diproses. Mohon bersabar.'],
        $st === S::Processing => ['Informasi Processing', 'Pesanan Anda sedang dalam proses. Kami sedang mengerjakannya dengan segera.'],
        $st === S::Success => ['Informasi Completed', $order->isPurchase() ? 'Pesanan Anda telah berhasil diproses! Jika item belum diterima, silakan hubungi Admin untuk bantuan lebih lanjut.' : 'Pesanan Anda telah berhasil diproses dan sudah aktif di akunmu.'],
        $st === S::Refunded => ['Informasi Refund', 'Pesanan tidak dapat diproses dan dana sudah dikembalikan.'],
        $st === S::Failed => ['Informasi Failed', 'Pesanan gagal diproses. Silahkan hubungi Admin dan simpan nomor invoice ini.'],
        $st === S::Expired, $st === S::Cancelled => ['Informasi', 'Pesanan ini sudah '.($st === S::Expired ? 'kedaluwarsa' : 'dibatalkan').'. Silakan buat pesanan baru.'],
        default => null,
    };
@endphp

@push('meta')<meta name="robots" content="noindex">@endpush

@section('legacy')
<div class="container mt-4 mb-5" id="tracking-content">
    <div class="row">
        <div class="col-12 mb-4">
            <div class="row align-items-center">
                <div class="col-9"><h5>Order Tracking #<strong>{{ $order->invoice }}</strong></h5></div>
                <div class="col-3 text-end"><a href="{{ route('store.order', $order->invoice) }}" class="btn my-btn-secondary store-btn-outline" aria-label="Muat ulang"><i class="uil uil-sync"></i></a></div>
            </div>
        </div>

        <div class="col-md-3 mb-4">
            <div class="card mb-4">
                <div class="card-body">
                    <h6 class="mb-3">Tanggal Pembelian</h6>
                    <p class="mb-0"><strong>{{ $order->created_at->format('d M Y H:i') }}</strong></p>
                </div>
            </div>
            <div class="card">
                <div class="card-body">
                    <h6 class="mb-3">Status Order</h6>
                    @include('store.partials.status', ['status' => $st])
                    @if ($st === S::Paid || $st === S::Processing)
                        <div class="mt-3"><span class="spinnerLoading store-spinner" role="status" aria-label="Memproses"></span></div>
                    @endif
                    @if ($info)
                        <div class="mt-4 status-desc">
                            <p style="font-size: 14px;"><i class="uil uil-map-marker-info"></i> &nbsp; <strong>{{ $info[0] }}</strong></p>
                            <p style="font-size: 12px;">{{ $info[1] }}</p>
                        </div>
                    @endif
                    @if ($order->serial_number)
                        <div class="mt-3"><h6>Serial / Kode</h6><div class="store-sn">{{ $order->serial_number }}</div></div>
                    @endif
                    @if ($whatsapp)
                        <div class="mt-4">
                            <h6>Butuh Bantuan ?</h6>
                            <a href="https://api.whatsapp.com/send/?phone={{ $whatsapp }}" target="_blank" rel="noopener" class="btn my-btn-primary"><i class="uil uil-whatsapp"></i> &nbsp; Customer Services</a>
                        </div>
                    @endif
                </div>
            </div>
        </div>

        <div class="col-md-9">
            @if ($st === S::Pending)
                <div class="card mb-4">
                    <div class="card-body text-center">
                        <h6>Selesaikan Pembayaran</h6>
                        <h3 class="text-white mb-1">{{ rupiah($order->total) }}</h3>
                        <p class="mb-1">{{ $pay['channel_name'] ?? $order->payment_channel }}</p>
                        @if ($order->expires_at)
                            <p class="mb-0" style="font-size:13px">Bayar sebelum <strong id="deadline" data-at="{{ $order->expires_at->toIso8601String() }}">{{ $order->expires_at->format('H:i') }}</strong></p>
                        @endif

                        @if ($qrSvg)
                            <div class="store-qr">{!! $qrSvg !!}</div>
                            <p class="mb-0" style="font-size:13px">Scan dengan aplikasi bank / e-wallet apa pun.</p>
                        @elseif ($qrImage)
                            <div class="store-qr store-qr-img"><img src="{{ $qrImage }}" alt="QRIS" width="220" referrerpolicy="no-referrer"></div>
                            <p class="mb-0" style="font-size:13px">Scan dengan aplikasi bank / e-wallet apa pun.</p>
                        @endif

                        @if (! empty($pay['va_number']))
                            <div class="input-group mt-3 mx-auto" style="max-width:420px">
                                <input class="form-control text-center" readonly value="{{ $pay['va_number'] }}" id="va" aria-label="Nomor pembayaran">
                                <button class="btn my-btn-primary" type="button" data-copy="va">Salin</button>
                            </div>
                        @endif

                        @if (! empty($pay['account']))
                            <table class="mx-auto mt-3 text-start store-kv">
                                <tr><td>Transfer ke</td><td>&nbsp; : &nbsp;{{ $pay['account']['bank'] }}</td></tr>
                                <tr><td>Nomor</td><td>&nbsp; : &nbsp;<strong>{{ $pay['account']['number'] }}</strong></td></tr>
                                <tr><td>Atas nama</td><td>&nbsp; : &nbsp;{{ $pay['account']['holder'] }}</td></tr>
                            </table>
                            <p class="mt-3 mb-0" style="font-size:13px">Transfer tepat sesuai nominal. Pesanan diproses setelah admin memverifikasi.</p>
                        @endif

                        @if (! empty($pay['note']))
                            <p class="mt-3 mb-0" style="font-size:13px">{{ $pay['note'] }}</p>
                        @endif

                        {{-- E-wallets give a QR for desktop and a link that opens the app on a phone: show both. --}}
                        @if (! empty($pay['redirect_url']) && ((! $qrSvg && ! $qrImage && empty($pay['va_number'])) || str_starts_with((string) $order->payment_channel, 'ewallet_')))
                            <a class="btn my-btn-primary mt-3" href="{{ $pay['redirect_url'] }}" rel="noopener">Payment Now</a>
                        @endif
                    </div>
                </div>
            @endif

            <div class="card">
                <div class="card-body">
                    <div class="card">
                        <div class="card-body">
                            <h6 class="mb-2">Account Information</h6>
                            <p class="mb-1"><strong>Email</strong> &nbsp; : <span>{{ $order->contact_email ?: '-' }}</span></p>
                            <p class="mb-1"><strong>Phone</strong> &nbsp; : <span>{{ $order->contact_phone ?: '-' }}</span></p>
                            @foreach ((array) $order->target as $key => $value)
                                <p class="mb-1"><strong>{{ $labels[$key] ?? \Illuminate\Support\Str::headline($key) }}</strong> &nbsp; : <span>{{ $value }}</span></p>
                            @endforeach
                        </div>
                    </div>
                    <div class="card mt-4">
                        <div class="card-body">
                            <h6>Product</h6>
                            <div class="row mt-4 align-items-center">
                                <div class="col-md-2 col-3">
                                    <img src="{{ $order->game?->image ? upload_url($order->game->image) : asset('assets/store/legacy/img/default.png') }}" alt="" style="width: 100%; border-radius:.5rem;">
                                </div>
                                <div class="col-md-8 col-9">
                                    <h6>{{ $order->game?->name ?? $order->product_name }}</h6>
                                    @if ($order->game)
                                        <p class="mb-0">{{ \Illuminate\Support\Str::after($order->product_name, $order->game->name.' - ') }}</p>
                                    @endif
                                </div>
                            </div>
                            <div class="row">
                                <div class="col-12"><hr></div>
                                <div class="col-12 mb-2"><div class="row"><div class="col-6"><h6 style="font-weight:300;">Subtotal</h6></div><div class="col-6 text-end"><h6 style="font-weight:300;">{{ rupiah($order->price) }}</h6></div></div></div>
                                <div class="col-12 mb-2"><div class="row"><div class="col-6"><h6 style="font-weight:300;">Discount</h6></div><div class="col-6 text-end"><h6 style="font-weight:300;">{{ rupiah($order->discount) }}</h6></div></div></div>
                                <div class="col-12 mb-2"><div class="row"><div class="col-6"><h6 style="font-weight:300;">Payment Method Fee</h6></div><div class="col-6 text-end"><h6 style="font-weight:300;">{{ rupiah($order->fee) }}</h6></div></div></div>
                                <div class="col-12 mt-4 mb-2"><div class="row"><div class="col-6"><h6>Total</h6></div><div class="col-6 text-end"><h6>{{ rupiah($order->total) }}</h6></div></div></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
(() => {
    document.querySelectorAll('[data-copy]').forEach(btn => btn.addEventListener('click', async () => {
        const el = document.getElementById(btn.dataset.copy);
        try { await navigator.clipboard.writeText(el.value); } catch { el.select(); document.execCommand('copy'); }
        btn.textContent = 'Tersalin';
        setTimeout(() => btn.textContent = 'Salin', 1500);
    }));

    const current = @json($st->value);
    if (!['pending', 'paid', 'processing'].includes(current)) return;

    const deadline = document.getElementById('deadline');
    if (deadline) {
        const at = new Date(deadline.dataset.at).getTime();
        const tick = () => {
            const s = Math.max(0, Math.floor((at - Date.now()) / 1000));
            deadline.textContent = `${String(Math.floor(s / 3600)).padStart(2, '0')}:${String(Math.floor(s % 3600 / 60)).padStart(2, '0')}:${String(s % 60).padStart(2, '0')}`;
        };
        tick(); setInterval(tick, 1000);
    }

    const poll = async () => {
        if (document.hidden) return;
        try {
            const res = await fetch(@json(route('store.order.status', $order->invoice)), { headers: { 'Accept': 'application/json' } });
            if (res.ok && (await res.json()).status !== current) location.reload();
        } catch {}
    };
    setInterval(poll, 5000);
})();
</script>
@endpush
