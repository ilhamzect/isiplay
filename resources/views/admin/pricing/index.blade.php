@extends('admin.layouts.app')

@section('title', 'Harga')

@section('content')
    <div class="page-head"><h1>Aturan Harga</h1></div>
    @include('admin.partials.flash')

    <form method="post" action="{{ route('admin.pricing.store') }}" class="card card-pad" style="margin-bottom:20px">
        @csrf
        <div class="row-4">
            <div class="field"><label>Berlaku untuk</label>
                <select class="input" name="scope" id="scope">
                    <option value="global">Semua produk</option>
                    <option value="category">Kategori</option>
                    <option value="game">Game</option>
                    <option value="product">Satu produk (SKU)</option>
                </select>
            </div>
            <div class="field" data-scope="category" hidden><label>Kategori</label>
                <select class="input" name="category_id"><option value="">—</option>@foreach ($categories as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select>
            </div>
            <div class="field" data-scope="game" hidden><label>Game</label>
                <select class="input" name="game_id"><option value="">—</option>@foreach ($games as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select>
            </div>
            <div class="field" data-scope="product" hidden><label>SKU produk</label><input class="input" name="product_sku"></div>
            <div class="field"><label>Level member</label>
                <select class="input" name="membership_level_id"><option value="">Semua</option>@foreach ($levels as $l)<option value="{{ $l->id }}">{{ $l->name }}</option>@endforeach</select>
            </div>
        </div>
        <div class="row-4" style="align-items:end">
            <div class="field"><label>Jenis</label>
                <select class="input" name="type"><option value="percent">Markup %</option><option value="flat">Markup Rp</option><option value="fixed">Harga tetap</option></select>
            </div>
            <div class="field"><label>Nilai</label><input class="input" name="value" type="number" min="0" step="0.01" required></div>
            <div class="field"><label>Profit minimum (Rp)</label><input class="input" name="min_profit" type="number" min="0" step="1"></div>
            <div class="field"><button class="btn btn-primary" type="submit">Simpan Aturan</button></div>
        </div>
    </form>

    <div class="card">
        @if ($rules->isEmpty())
            <div class="empty">Belum ada aturan. Harga jual memakai markup default di Pengaturan.</div>
        @else
            <div class="table-wrap">
                <table data-datatable data-sort-all data-per-page="25">
                    <thead><tr><th>Berlaku untuk</th><th>Level</th><th>Jenis</th><th class="num">Nilai</th><th class="num">Profit min.</th><th></th></tr></thead>
                    <tbody>
                    @foreach ($rules as $rule)
                        <tr>
                            <td>
                                @if ($rule->scope === 'global') Semua produk
                                @else {{ ['category' => 'Kategori', 'game' => 'Game', 'product' => 'Produk'][$rule->scope] }}: <strong>{{ $names[$rule->scope][$rule->scope_id] ?? '#'.$rule->scope_id }}</strong>
                                @endif
                            </td>
                            <td>{{ $rule->membershipLevel?->name ?? 'Semua' }}</td>
                            <td>{{ ['percent' => 'Markup %', 'flat' => 'Markup Rp', 'fixed' => 'Harga tetap'][$rule->type] }}</td>
                            <td class="num">{{ $rule->type === 'percent' ? rtrim(rtrim($rule->value, '0'), '.').'%' : rupiah($rule->value) }}</td>
                            <td class="num">{{ $rule->min_profit !== null ? rupiah($rule->min_profit) : '—' }}</td>
                            <td class="num">
                                <form method="post" action="{{ route('admin.pricing.destroy', $rule) }}" class="inline">
                                    @csrf @method('delete')
                                    <button class="btn btn-sm btn-danger" type="submit">Hapus</button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    <script>
        const scope = document.getElementById('scope');
        const sync = () => document.querySelectorAll('[data-scope]').forEach(el => el.hidden = el.dataset.scope !== scope.value);
        scope.addEventListener('change', sync); sync();
    </script>
@endsection
