@extends('store.layouts.app')

@section('title', 'Top Up '.$game->name)
@if ($game->image)
    @section('og_image', upload_url($game->image))
@endif
@section('description', \Illuminate\Support\Str::limit(strip_tags((string) $game->description), 150) ?: 'Top up '.$game->name.' murah dan cepat.')

@php
    $poster = $game->image ? upload_url($game->image) : asset('assets/store/legacy/img/default.png');
    $whatsapp = preg_replace('/\D/', '', (string) setting('store.whatsapp'));
    $speed = function (?int $minutes) {
        if (! $minutes) return null;
        return $minutes <= 5 ? ['thunder', 'Instant'] : ($minutes <= 10 ? ['thunder', 'Cepat'] : ['snail', 'Lambat']);
    };
@endphp

@push('meta')
<style>
    @if ($game->banner)
    .product-banner { background-image: linear-gradient(var(--bg-overlay-start), var(--background-primary)), url('{{ upload_url($game->banner) }}'); }
    @endif
</style>
@endpush

@section('legacy')
{{-- Confirmation --}}
<div id="form-modal-card" class="confirm-modal" style="display: none;" role="dialog" aria-modal="true" aria-labelledby="confirmTitle" onclick="if (event.target === this) closeModal();">
    <div class="confirm-box">
        <div id="confirmationLoading" class="confirm-loading" style="display: none;">
            <div class="spinLoadingItem"><span class="spinnerLoading"></span></div>
            <p>Membuat pesanan…</p>
        </div>
        <div id="confirmationWrapper">
            <div class="confirm-head">
                <h5 id="confirmTitle">Konfirmasi Pesanan</h5>
                <button type="button" class="confirm-close" onclick="closeModal();" aria-label="Tutup"><i class="uil uil-times"></i></button>
            </div>
            <div class="confirm-rows" id="userInfo"></div>
            <div class="confirm-rows">
                <div class="confirm-row"><span>Produk</span><b>{{ $game->name }}</b></div>
                <div class="confirm-row"><span>Item</span><b id="confirmItem">-</b></div>
                <div class="confirm-row"><span>Pembayaran</span><b id="confirmPayment">-</b></div>
            </div>
            <div class="confirm-total"><span>Total bayar</span><b id="confirmTotal">-</b></div>
            <div class="confirm-actions">
                <button type="button" class="btn my-btn-secondary" onclick="closeModal();">Batal</button>
                <button type="button" class="btn my-btn-primary" onclick="makePayment();">Konfirmasi &amp; bayar</button>
            </div>
        </div>
    </div>
</div>

<div class="container-fluid px-0">
    <div class="col-md-12 mb-4">
        <div id="productBanner" class="product-banner"></div>
        <div class="container">
            <div class="row product-info">
                <div class="col-md-2">
                    <div class="product-thumbnail">
                        <div class="img-product">
                            <img class="img-product instant-img-product mb-4" src="{{ $poster }}" alt="{{ $game->name }}" style="width:100%;">
                        </div>
                    </div>
                </div>
                <div class="col-md-10">
                    <h3 class="mb-3" id="product-title">{{ $game->name }}</h3>
                    <ul class="list-group list-group-horizontal subtitle-list-info gap-3">
                        <li class="list-group-item"><i class="fa-solid fa-bolt"></i> &nbsp; Instant Top Up</li>
                        <li class="list-group-item"><i class="fa-solid fa-shield"></i> &nbsp; Pembayaran Aman</li>
                        <li class="list-group-item"><i class="fa-solid fa-headset"></i> &nbsp; 24/7 Support</li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="container mb-5">
    @if ($errors->any())
        <div class="alert alert-danger infoUsername mb-4" role="alert" style="height:auto">{{ $errors->first() }}</div>
    @endif

    <div class="row">
        <div class="col-md-9 mb-4">
            <div id="product" class="row">
                @if ($products->isEmpty())
                    <div id="emptyData" class="col-md-12 text-center mt-4 mb-4">
                        <img src="{{ asset('assets/store/legacy/img/empty.png') }}" alt="" style="width: 50px;">
                        <h6 class="mt-4">Tidak ada produk</h6>
                    </div>
                @else
                    <div class="col-md-12">
                        @if ($groups->isNotEmpty())
                            <div id="filter-wrapper" class="mt-2">
                                <div class="filterGame mb-4">
                                    <div id="filterGame" class="d-flex gap-3">
                                        <div id="filter_all" class="sidebar-menu-item active filterBtn"><a onclick="filterCategory('all')">Semua</a></div>
                                        @foreach ($groups as $i => $label)
                                            <div id="filter_cat_{{ $i }}" class="sidebar-menu-item filterBtn"><a onclick="filterCategory({{ $i }})">{{ $label }}</a></div>
                                        @endforeach
                                    </div>
                                </div>
                            </div>
                        @endif

                        @if ($products->count() > 24)
                            <div class="store-item-search mb-3">
                                <input type="search" id="item-search" class="form-control" placeholder="Cari item ..." aria-label="Cari item" autocomplete="off">
                            </div>
                        @endif

                        @php($sections = $groups->map(fn ($label, $i) => ['id' => $i, 'label' => $label, 'rows' => $products->filter(fn ($r) => $r['product']->group_name === $label)])
                            ->push(['id' => 'rest', 'label' => null, 'rows' => $products->filter(fn ($r) => ! $groups->contains($r['product']->group_name))])
                            ->filter(fn ($s) => $s['rows']->isNotEmpty()))

                        @foreach ($sections as $section)
                            <div id="instantCategory-{{ $section['id'] }}" class="instant-category-wrapper mb-2">
                                @if ($section['label'])
                                    <div class="instantCategoryLabel mb-2">{{ $section['label'] }}</div>
                                @endif
                                <div class="instant-wrapper row">
                                    @foreach ($section['rows'] as $row)
                                        @php($p = $row['product'])
                                        @php($sla = $speed($p->sla_minutes))
                                        <div class="instantItemCard col-md-4 col-6" data-id="{{ $p->id }}" data-price="{{ $row['price'] }}" data-name="{{ $p->name }}">
                                            @if ($row['regular'] > $row['price'])
                                                <div class="instant-disc-card"><span>{{ round(($row['regular'] - $row['price']) / $row['regular'] * 100) }}% Off</span></div>
                                            @endif
                                            <div class="instant-card-option">
                                                @if ($p->image)
                                                    <div class="instant-card-icon"><img src="{{ upload_url($p->image) }}" alt="" style="width: 100%;"></div>
                                                @endif
                                                <div class="instant-title">
                                                    <span>{{ $p->name }}</span>
                                                    @if ($row['regular'] > $row['price'])
                                                        <h6><s>{{ rupiah($row['regular']) }}</s> &nbsp; {{ rupiah($row['price']) }}</h6>
                                                    @else
                                                        <h6>{{ rupiah($row['price']) }}</h6>
                                                    @endif
                                                    @if ($sla)
                                                        <div class="sla-text"><img src="{{ asset('assets/store/legacy/img/'.$sla[0].'.png') }}" alt="" style="width:14px;">{{ $sla[1] }}</div>
                                                    @endif
                                                </div>
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        @endforeach

                        @if ($products->count() > 24)
                            <div id="item-none" class="text-center py-4" style="display:none"><h6>Item tidak ditemukan</h6></div>
                            <button type="button" class="mt-2 showmoreBtn" id="item-more" style="display:none"><span>Show More</span></button>
                        @endif
                    </div>
                @endif
            </div>

            @if ($products->isNotEmpty())
                @if ($game->instructions)
                    <div class="instant-card-product card mb-4 mt-4 hd">
                        <div class="card-header"><h6 class="mb-0">Payment Instruction</h6></div>
                        <div class="card-body"><div class="payment_instruction">{!! nl2br(e($game->instructions)) !!}</div></div>
                    </div>
                @endif

                <form id="formInstant" method="post" action="{{ route('store.checkout', $game) }}">
                    @csrf
                    <input type="hidden" name="product_id" id="input-product" value="{{ old('product_id') }}">
                    <input type="hidden" name="payment" id="input-payment" value="{{ old('payment') }}">
                    @if ($game->nickname_check)
                        <input type="hidden" name="target[nickname]" id="nick-input">
                    @endif

                    <div id="account" class="row mt-4">
                        <div class="col-md-12 mb-4">
                            <div class="instant-card-product card">
                                <div class="card-header"><h6 class="mb-0">Account Information</h6></div>
                                <div class="card-body">
                                    <div id="option-form" class="row">
                                        @foreach ($game->input_fields ?? [] as $field)
                                            <div class="col-md-6 mb-3">
                                                <label class="form-label" for="t-{{ $field['key'] }}">{{ $field['label'] }}</label>
                                                @if (($field['type'] ?? 'text') === 'select' && ! empty($field['options']))
                                                    <select class="userInfoInput form-select input-valid" id="t-{{ $field['key'] }}" name="target[{{ $field['key'] }}]" data-alias="{{ $field['label'] }}">
                                                        @foreach ($field['options'] as $option)
                                                            @php($value = is_array($option) ? ($option['value'] ?? '') : $option)
                                                            <option value="{{ $value }}" @selected(old('target.'.$field['key']) == $value)>{{ is_array($option) ? ($option['label'] ?? $value) : $option }}</option>
                                                        @endforeach
                                                    </select>
                                                @else
                                                    <input type="text" class="userInfoInput form-control @if ($field['required'] ?? true) input-valid @endif" id="t-{{ $field['key'] }}"
                                                           name="target[{{ $field['key'] }}]" value="{{ old('target.'.$field['key']) }}" maxlength="100" autocomplete="off"
                                                           data-alias="{{ $field['label'] }}" placeholder="{{ $field['placeholder'] ?? '' }}">
                                                @endif
                                            </div>
                                        @endforeach
                                    </div>
                                    <div id="checkUsernameResults" style="display:none;"></div>
                                    <div id="checkUsername">
                                        @if ($game->nickname_check)
                                            <a onclick="checkForm();" class="btn my-btn-secondary checkUsernameBtn">Check Username</a>
                                        @elseif (! empty($game->input_fields))
                                            <div class="alert alert-warning infoUsername" role="alert">Pastikan Data yang di isi sudah benar dan tepat.</div>
                                        @else
                                            <p class="mb-0">Tidak di perlukan untuk mengisi informasi akun</p>
                                        @endif
                                    </div>
                                    <div id="checkusernameLoading" style="display:none;"><p class="mt-2 mb-2">Memeriksa akun game ...</p></div>
                                </div>
                            </div>
                        </div>

                        <div class="col-md-12">
                            <div class="instant-card-product card">
                                <div class="card-header"><h6 class="mb-0">Customer Information</h6></div>
                                <div class="card-body">
                                    <div class="row">
                                        <div class="col-md-6 mb-3 mb-md-0">
                                            <label class="form-label" for="email">Email</label>
                                            <input type="email" name="email" id="email" class="form-control" value="{{ old('email', $customer?->email) }}" placeholder="mail@mail.com">
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label" for="phone">Whatsapp Number</label>
                                            <input type="tel" name="phone" id="phone" class="form-control input-valid" data-alias="Whatsapp Number" value="{{ old('phone', $customer?->phone) }}" placeholder="08XXXX">
                                        </div>
                                    </div>
                                </div>
                                <div class="boxInfo"><i class="uil uil-info-circle"></i> Bukti transaksi akan dikirim ke email dan Whatsapp di atas</div>
                            </div>
                        </div>
                    </div>
                </form>

                <div id="payment" class="row mt-4">
                    <div class="col-md-12">
                        <div class="instant-card-product card">
                            <div class="card-header"><h6 class="mb-0">Payment Method</h6></div>
                            <div class="card-body">
                                @forelse ($payments as $label => $options)
                                    <h6>{{ $label }}</h6>
                                    <div class="row mt-2 payment-wrapper">
                                        @foreach ($options as $option)
                                            <div class="col-md-3 col-6 mb-3">
                                                <div class="card instant-bank-option" data-id="{{ $option->id() }}" data-name="{{ $option->channel->name }}"
                                                     data-fee-flat="{{ $option->channel->feeFlat }}" data-fee-percent="{{ $option->channel->feePercent }}"
                                                     data-min="{{ $option->channel->minAmount }}" data-max="{{ $option->channel->maxAmount ?? '' }}"
                                                     @if ($option->gateway === 'wallet') data-balance="{{ (float) $customer?->balance }}" @endif>
                                                    <div class="card-body">
                                                        <div class="row">
                                                            <div class="col-md-12">
                                                                @php($logo = \App\Support\PaymentLogo::url($option))
                                                                @if ($logo)
                                                                    <img class="instant-bank-img" src="{{ $logo }}" alt="{{ $option->channel->name }}" title="{{ $option->channel->name }}">
                                                                @else
                                                                    <div class="bank-name">{{ $option->channel->name }}</div>
                                                                @endif
                                                            </div>
                                                            <div class="col-md-12">
                                                                <h6 class="bank-price">-</h6>
                                                                <p class="mb-0 bank-fee"></p>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        @endforeach
                                    </div>
                                @empty
                                    <p class="mb-0">Metode pembayaran belum tersedia.</p>
                                @endforelse
                            </div>
                        </div>
                    </div>
                </div>

                <div id="instant-checkout" class="row mt-5" style="display: none;">
                    <div class="col-md-12">
                        <div class="card instant-footer-card">
                            <div class="card-body">
                                <div class="row align-items-center">
                                    <div class="col-md-2 col-4 instant-footer-thumb"><img src="{{ $poster }}" alt=""></div>
                                    <div class="col-md-7 col-8">
                                        <span id="title-product" class="instant-footer-title"></span>
                                        <h5 class="mt-2 instant-footer-price" id="title-price"></h5>
                                    </div>
                                    <div class="col-md-3 col-12 text-end">
                                        <a onclick="store();" class="btn my-btn-secondary mt-4 w-100">Bayar Sekarang</a>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            @endif
        </div>

        <div class="col-md-3 mb-4">
            <div class="stickySidbar">
                @if ($game->instructions)
                    <div class="instant-card-product card mb-4 hm">
                        <div class="card-header"><h6 class="mb-0">Payment Instruction</h6></div>
                        <div class="card-body"><div class="payment_instruction">{!! nl2br(e($game->instructions)) !!}</div></div>
                    </div>
                @endif

                @if ($game->description)
                    <div class="instant-card-product card mb-4">
                        <div class="card-header">
                            <a class="descriptionOption collapsed" data-bs-toggle="collapse" href="#collapseDescription" role="button" aria-expanded="false" aria-controls="collapseDescription">
                                <div class="d-flex align-items-center justify-content-between">
                                    <div><h6 class="mb-0">Description</h6></div>
                                    <div><i class="uil uil-angle-down"></i></div>
                                </div>
                            </a>
                        </div>
                        <div class="card-body collapse" id="collapseDescription">
                            <p style="font-weight:300;">{!! nl2br(e($game->description)) !!}</p>
                        </div>
                    </div>
                @endif

                @if ($whatsapp)
                    <a href="https://api.whatsapp.com/send/?phone={{ $whatsapp }}" target="_blank" rel="noopener">
                        <div class="instant-card-product card mb-4 instant-info-card">
                            <div class="card-body">
                                <div class="d-flex align-items-center">
                                    <div style="font-size: 32px; width:50px;"><i class="uil uil-headphones"></i></div>
                                    <div>
                                        <h6 class="mb-0"><strong>Butuh Bantuan ?</strong></h6>
                                        <p class="mb-0" style="font-size:12px;">Kamu bisa hubungi whatsapp disini.</p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </a>
                @endif
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    var selectedItem = null, selectedPay = null;

    function payFee(el, price) { return +el.data('fee-flat') + price * (+el.data('fee-percent')) / 100; }

    function payAllowed(el, price) {
        if (price < +el.data('min')) return false;
        if (el.data('max') !== '' && price > +el.data('max')) return false;
        if (el.data('balance') !== undefined && +el.data('balance') < price) return false;
        return true;
    }

    function refreshPayments() {
        var price = selectedItem ? +selectedItem.data('price') : 0;
        $('#payment .card[data-id]').each(function () {
            var el = $(this), fee = payFee(el, price), ok = !selectedItem || payAllowed(el, price);
            el.toggleClass('instant-bank-option', ok).toggleClass('instant-bank-option-disabled', !ok);
            if (!ok) el.removeClass('selected');
            el.find('.bank-price').text(selectedItem ? rupiah(price + fee) : '-');
            el.find('.bank-fee').text(!selectedItem ? '' : (!ok ? (el.data('balance') !== undefined && price >= +el.data('min') ? 'Saldo tidak cukup' : 'Tidak tersedia') : (fee > 0 ? '+ ' + rupiah(fee) + ' Biaya layanan' : '+ 0 Biaya layanan')));
        });
        selectedPay = $('#payment .instant-bank-option.selected').first();
        if (!selectedPay.length) selectedPay = null;
        $('#input-payment').val(selectedPay ? selectedPay.data('id') : '');
        refreshTotal();
    }

    function total() {
        var price = selectedItem ? +selectedItem.data('price') : 0;
        return price + (selectedPay ? payFee(selectedPay, price) : 0);
    }

    function refreshTotal() { $('#title-price').text(rupiah(total())); }

    function selectItem(card) {
        $('.instant-card-option').removeClass('selected');
        card.find('.instant-card-option').addClass('selected');
        selectedItem = card;
        $('#input-product').val(card.data('id'));
        $('#title-product').text(card.data('name'));
        $('#instant-checkout').show();
        refreshPayments();
    }

    $(function () {
        if ($('#filterGame').length) {
            $('#filterGame').slick({ dots: false, infinite: false, arrows: false, speed: 300, slidesToShow: 2, centerMode: false, variableWidth: true });
        }

        $('.instantItemCard').on('click', function () {
            selectItem($(this));
            scrollToDiv('account');
        });

        $('#payment').on('click', '.instant-bank-option', function () {
            $('#payment .card[data-id]').removeClass('selected');
            $(this).addClass('selected');
            refreshPayments();
        });

        $('.userInfoInput').on('input', function () {
            if (this.tagName === 'INPUT') this.value = this.value.replace(/\s+/g, '');
            $('#checkUsername').show();
            $('#checkUsernameResults').hide();
            $('#nick-input').val('');
        });

        // Restore the selection after a failed submit.
        var oldProduct = $('#input-product').val(), oldPay = $('#input-payment').val();
        if (oldProduct) {
            var card = $('.instantItemCard[data-id="' + oldProduct + '"]');
            if (card.length) selectItem(card);
        }
        if (oldPay) $('#payment .card[data-id="' + oldPay + '"].instant-bank-option').trigger('click');
        refreshPayments();
    });

    // Long item lists: search box and "Show More" in steps.
    (function () {
        var search = $('#item-search');
        if (!search.length) return;
        var step = 24, limit = step, category = 'all';

        window.applyItemList = function (reset) {
            if (reset) limit = step;
            var term = search.val().trim().toLowerCase(), shown = 0, matched = 0;
            $('.instantItemCard').each(function () {
                var card = $(this), section = card.closest('.instant-category-wrapper');
                var ok = (category === 'all' || section.attr('id') === 'instantCategory-' + category)
                    && (!term || String(card.data('name')).toLowerCase().indexOf(term) !== -1);
                if (ok) matched++;
                // The picked item stays visible whatever the filter says.
                var visible = (ok && shown < limit) || card.is(selectedItem);
                if (ok && shown < limit) shown++;
                card.toggle(visible);
            });
            $('.instant-category-wrapper').each(function () {
                $(this).toggle($(this).find('.instantItemCard').filter(function () { return this.style.display !== 'none'; }).length > 0);
            });
            $('#item-more').toggle(matched > shown);
            $('#item-none').toggle(matched === 0);
        };
        window.setItemCategory = function (id) { category = String(id); applyItemList(true); };

        search.on('input', function () { applyItemList(true); });
        $('#item-more').on('click', function () { limit += step * 2; applyItemList(false); });
        $(function () { applyItemList(true); });
    })();

    function scrollToDiv(target) { document.getElementById(target).scrollIntoView({ behavior: 'smooth' }); }

    function filterCategory(id) {
        $('.filterBtn').removeClass('active');
        $(id === 'all' ? '#filter_all' : '#filter_cat_' + id).addClass('active');
        if (window.setItemCategory) return setItemCategory(id);
        $('.instant-category-wrapper').each(function () {
            $(this).toggle(id === 'all' || this.id === 'instantCategory-' + id);
        });
    }

    function emptyField() {
        var missing = null;
        $('#formInstant .input-valid').each(function () {
            if (!missing && !String($(this).val() || '').trim()) missing = $(this);
        });
        return missing;
    }

    function store() {
        if (!selectedItem) { scrollToDiv('product'); return toaster('error', 'Pilih satu product item'); }
        var missing = emptyField();
        if (missing) { scrollToDiv('account'); return toaster('error', missing.data('alias') + ' tidak boleh kosong!'); }
        if (!selectedPay) { scrollToDiv('payment'); return toaster('error', 'Pilih Metode Pembayaran'); }

        var rows = $();
        $('.userInfoInput').each(function () {
            rows = rows.add($('<div class="confirm-row">').append($('<span>').text($(this).data('alias'))).append($('<b>').text($(this).val())));
        });
        $('#userInfo').empty().append(rows).toggle(rows.length > 0);
        $('#confirmItem').text(selectedItem.data('name'));
        $('#confirmPayment').text(selectedPay.data('name'));
        $('#confirmTotal').text(rupiah(total()));
        $('#form-modal-card').fadeIn(150);
        $('body').addClass('confirm-open');
    }
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && $('#form-modal-card').is(':visible')) closeModal(); });

    function closeModal() {
        if ($('#confirmationLoading').is(':visible')) return; // order is being created
        $('#form-modal-card').fadeOut(150);
        $('body').removeClass('confirm-open');
        $('#confirmationLoading').hide();
        $('#confirmationWrapper').show();
    }

    function makePayment() {
        $('#confirmationWrapper').hide();
        $('#confirmationLoading').show();
        document.getElementById('formInstant').submit();
    }

    @if ($game->nickname_check)
    function checkForm() {
        var missing = null;
        $('.userInfoInput.input-valid').each(function () { if (!missing && !String($(this).val() || '').trim()) missing = $(this); });
        if (missing) return toaster('error', missing.data('alias') + ' tidak boleh kosong');

        var body = $('#formInstant').find('.userInfoInput').serializeArray();
        if (selectedItem) body.push({ name: 'product_id', value: selectedItem.data('id') });
        body.push({ name: '_token', value: $('meta[name="csrf-token"]').attr('content') });

        $('#checkUsername').hide();
        $('#checkusernameLoading').show();
        $.post(@json(route('store.nickname', $game)), body)
            .done(function (data) {
                var box = $('<div class="alert infoUsername" role="alert">');
                if (data.nickname) {
                    box.addClass('alert-success').text('Akun di temukan : ' + data.nickname);
                    $('#nick-input').val(data.nickname);
                } else {
                    box.addClass('alert-danger').text('Akun tidak ditemukan');
                }
                $('#checkUsernameResults').empty().append(box).show();
            })
            .fail(function () { $('#checkUsername').show(); toaster('error', 'Gagal memeriksa akun'); })
            .always(function () { $('#checkusernameLoading').hide(); });
    }
    @endif
</script>
@endpush
