@extends('admin.layouts.app')

@section('title', 'Dashboard')

@php
    $period = $range === 'today' ? 'Hari ini' : $ranges[$range].' terakhir';
    $change = fn (?float $c) => $c === null ? null : ['up' => $c >= 0, 'text' => ($c >= 0 ? '▲ ' : '▼ ').number_format(abs($c), 1, ',', '.').'%'];
    $salesChange = $change($cards[0]['change']);

    $maxSales = collect($trend)->max('sales');
    $topIndex = $maxSales > 0 ? collect($trend)->search(fn ($d) => $d['sales'] == $maxSales) : null;
    $labelEvery = max(1, (int) ceil(count($trend) / 8));

    $attentionTotal = array_sum($attention);
    $paySales = max(1, (float) $payments->sum('sales'));
    $best = $topProducts->first();
@endphp

@section('content')
<div class="dash">
    @if ($onboarding)
        @php($doneCount = collect($onboarding)->where('done', true)->count())
        <div class="card card-pad onboard">
            <div class="onboard-head">
                <div>
                    <h3>Mulai jualan</h3>
                    <p class="muted">{{ $doneCount }} dari {{ count($onboarding) }} langkah selesai. Daftar ini centang sendiri begitu langkahnya beres.</p>
                </div>
                <form method="post" action="{{ route('admin.onboarding.hide') }}">@csrf
                    <button class="btn" type="submit">Sembunyikan</button>
                </form>
            </div>
            <div class="onboard-bar"><span style="width:{{ round($doneCount / count($onboarding) * 100) }}%"></span></div>
            <ol class="onboard-steps">
                @foreach ($onboarding as $step)
                    <li @class(['is-done' => $step['done']])>
                        <span class="onboard-check">@if ($step['done']){{ lucide('check') }}@endif</span>
                        <div>
                            <strong>{{ $step['label'] }}</strong>
                            <div class="muted">{{ $step['help'] }}</div>
                        </div>
                        @unless ($step['done'])
                            <a class="btn" href="{{ $step['url'] }}" @if ($step['key'] === 'order') target="_blank" rel="noopener" @endif>{{ lucide($step['icon']) }} {{ $step['action'] }}@if ($step['key'] === 'order') {{ lucide('external-link') }}@endif</a>
                        @endunless
                    </li>
                @endforeach
            </ol>
        </div>
    @endif

    @unless (\App\Support\WebCron::cronActive())
        <div class="alert" style="background:var(--warn-bg);border-color:var(--warn-bg);color:var(--ink)">
            <strong>Cron belum terpasang.</strong> Toko tetap jalan: pengecekan pembayaran dan pesanan dijalankan saat ada pengunjung.
            Agar tepat waktu walau toko sepi, pasang salah satu cron di bawah (<a href="{{ route('admin.settings.edit') }}#cron">pengaturan cron</a>):
            @include('admin.partials.cron-setup')
        </div>
    @endunless

    <section class="dash-head">
        <div class="dash-total">
            <span class="kpi-label">Omzet {{ mb_strtolower($period) }}</span>
            <h1 class="dash-title">{{ rupiah($totals['sales']) }}</h1>
            <span class="kpi-note">@if ($salesChange)<span class="{{ $salesChange['up'] ? 'up' : 'down' }}">{{ $salesChange['text'] }}</span> dari periode sebelumnya @else Belum ada pembanding @endif</span>
        </div>
        <nav class="pills" aria-label="Periode">
            @foreach ($ranges as $key => $label)
                <a class="pill @if ($key === $range) active @endif" href="{{ route('admin.dashboard', ['range' => $key]) }}" @if ($key === $range) aria-current="page" @endif style="text-decoration:none">{{ $label }}</a>
            @endforeach
        </nav>
    </section>

    <section class="dash-kpis" aria-label="Ringkasan">
        <div class="dash-kpi">
            <span class="kpi-label">Pesanan sukses</span>
            <span class="kpi-value">{{ number_format($totals['orders'], 0, ',', '.') }}</span>
            <span class="kpi-note">dari {{ number_format($placedCount, 0, ',', '.') }} pesanan masuk</span>
        </div>
        <div class="dash-kpi">
            <span class="kpi-label">Profit</span>
            <span class="kpi-value">{{ $cards[1]['value'] }}</span>
            <span class="kpi-note">Margin {{ $margin !== null ? number_format($margin, 1, ',', '.').'%' : '-' }}</span>
        </div>
        <div class="dash-kpi">
            <span class="kpi-label">Tingkat sukses</span>
            <span class="kpi-value">{{ $successRate !== null ? number_format($successRate, 1, ',', '.').'%' : '-' }}</span>
            <span class="kpi-note">{{ number_format($failedCount, 0, ',', '.') }} gagal dari {{ number_format($placedCount, 0, ',', '.') }} pesanan</span>
        </div>
        <div class="dash-kpi">
            <span class="kpi-label">Rata-rata pesanan</span>
            <span class="kpi-value">{{ $cards[3]['value'] }}</span>
            <span class="kpi-note">{{ number_format($newCustomers, 0, ',', '.') }} pelanggan baru</span>
        </div>
    </section>

    <section class="dash-row">
        <div class="dash-chart">
            <div class="dash-chart-head">
                <h2 class="section-label">Omzet harian</h2>
                <span class="muted">@if ($topIndex !== null) Tertinggi {{ $trend[$topIndex]['label'] }} · {{ rupiah($maxSales) }} @else Belum ada penjualan @endif</span>
            </div>
            <div class="bars" role="img" aria-label="Grafik omzet harian, {{ count($trend) }} hari terakhir" @if (count($trend) > 31) style="gap:2px" @endif>
                @foreach ($trend as $i => $day)
                    <div @class(['bar', 'is-top' => $i === $topIndex, 'is-zero' => $day['sales'] <= 0]) title="{{ $day['label'] }} · {{ rupiah($day['sales']) }} · profit {{ rupiah($day['profit']) }} · {{ $day['orders'] }} pesanan">
                        <span style="height:{{ $maxSales > 0 ? max(1, round($day['sales'] / $maxSales * 100, 1)) : 1 }}%"></span>
                    </div>
                @endforeach
                @if ($topIndex !== null)
                    <span class="sticker" aria-hidden="true" style="left:{{ round(($topIndex + 0.5) / count($trend) * 100, 2) }}%">Tertinggi!</span>
                @endif
            </div>
            <div class="bar-labels" aria-hidden="true" @if (count($trend) > 31) style="gap:2px" @endif>
                @foreach ($trend as $i => $day)
                    <span @class(['is-top' => $i === $topIndex])>{{ ($i % $labelEvery === 0 || $i === $topIndex) ? $day['label'] : '' }}</span>
                @endforeach
            </div>
        </div>

        <a href="{{ route('admin.orders.index') }}" @class(['attention', 'is-calm' => $attentionTotal === 0])>
            <span class="attention-head">Perlu ditangani <span class="attention-go">{{ lucide('arrow-up-right') }}</span></span>
            <span class="attention-count">{{ $attentionTotal }}</span>
            <span class="attention-list">
                @if ($attentionTotal === 0)
                    <span>Semua pesanan aman. Tidak ada yang menunggu.</span>
                @else
                    <span>{{ $attention['paid'] }} pesanan sudah dibayar, belum diproses</span>
                    <span>{{ $attention['processing'] }} pesanan diproses lebih dari 30 menit</span>
                    <span>{{ $attention['failed'] }} pesanan gagal menunggu keputusan</span>
                @endif
            </span>
        </a>
    </section>

    <section class="dash-cols">
        <div>
            <h2 class="section-label">Game terlaris</h2>
            @forelse ($topGames as $i => $row)
                <div class="rank">
                    <span class="rank-no">{{ str_pad($i + 1, 2, '0', STR_PAD_LEFT) }}</span>
                    <span class="rank-name">{{ $row->name }}</span>
                    <span class="rank-val">{{ number_format($row->orders, 0, ',', '.') }} pesanan<br>{{ rupiah($row->sales) }}</span>
                </div>
            @empty
                <div class="dash-empty">Belum ada penjualan.</div>
            @endforelse
        </div>
        <div>
            <h2 class="section-label">Cara bayar</h2>
            @if ($payments->isEmpty())
                <div class="dash-empty">Belum ada penjualan.</div>
            @else
                <div class="pay-pills">
                    @foreach ($payments as $row)
                        <span class="pay-pill" title="{{ number_format($row->orders, 0, ',', '.') }} pesanan · {{ rupiah($row->sales) }}">{{ ucfirst($row->payment_gateway) }}@if ($row->payment_channel && ! in_array($row->payment_gateway, ['wallet', 'pos'], true)) · {{ str_replace('_', ' ', $row->payment_channel) }}@endif {{ round($row->sales / $paySales * 100) }}%</span>
                    @endforeach
                </div>
            @endif
        </div>
        <div class="best">
            @if ($best)
                <div class="best-text">Item terlaris: <u style="text-underline-offset:4px">{{ $best->name }}</u><br><span class="muted" style="font-size:14px">Profit {{ rupiah($best->profit) }}</span></div>
                <div class="best-value">{{ number_format($best->orders, 0, ',', '.') }}×</div>
            @else
                <div class="best-text">Item terlaris muncul di sini setelah ada penjualan.</div>
            @endif
        </div>
    </section>

    <section>
        <div class="dash-table-head">
            <h2 class="section-label">Pesanan terbaru</h2>
            <a class="btn" href="{{ route('admin.orders.index') }}">Semua pesanan</a>
        </div>
        @if ($latestOrders->isEmpty())
            <div class="dash-empty">Belum ada pesanan.</div>
        @else
            <div class="table-wrap">
            <table class="dash-orders" data-datatable data-sort-all data-search="false">
                <thead><tr><th>Invoice</th><th>Produk</th><th>Bayar</th><th class="num">Total</th><th>Waktu</th><th>Status</th></tr></thead>
                <tbody>
                @foreach ($latestOrders as $order)
                    <tr>
                        <td><a href="{{ route('admin.orders.show', $order) }}"><strong>{{ $order->invoice }}</strong></a></td>
                        <td>{{ $order->product_name }}</td>
                        <td>{{ $order->payment_gateway ? ucfirst($order->payment_gateway) : '—' }}</td>
                        <td class="num">{{ rupiah($order->total) }}</td>
                        <td data-value="{{ $order->created_at->timestamp }}">{{ $order->created_at->diffForHumans() }}</td>
                        <td><span class="badge badge-{{ $order->status->value }}">{{ $order->status->label() }}</span></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            </div>
        @endif
    </section>

    {{ \App\Support\Addons\Hooks::render('admin.dashboard') }}
</div>
@endsection
