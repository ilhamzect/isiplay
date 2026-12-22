{{-- Payment method cards of the legacy theme.
     $paymentOptions: list<PaymentOption>, $customer: ?Customer.
     The page script calls window.payCards.refresh(amount) and reads window.payCards.selected(). --}}
@php($headings = ['wallet' => 'Rekomendasi', 'qris' => 'Rekomendasi', 'va' => 'Virtual Account', 'ewallet' => 'E-Wallet', 'retail' => 'Outlet', 'manual' => 'Bank Transfer', 'lainnya' => 'Lainnya'])
@php($order = array_values(array_unique($headings)))
@php($grouped = collect($paymentOptions)->groupBy(fn ($o) => $headings[$o->channel->group] ?? 'Lainnya')->sortBy(fn ($g, $label) => array_search($label, $order, true)))
<div id="payment" class="row mt-4">
    <div class="col-md-12">
        <div class="instant-card-product card">
            <div class="card-header"><h6 class="mb-0">Payment Method</h6></div>
            <div class="card-body">
                @forelse ($grouped as $label => $options)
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

@once
@push('scripts')
<script>
    window.payCards = (function () {
        var amount = 0, onChange = function () {};
        function fee(el) { return +el.data('fee-flat') + amount * (+el.data('fee-percent')) / 100; }
        function allowed(el) {
            if (amount < +el.data('min')) return false;
            if (el.data('max') !== '' && amount > +el.data('max')) return false;
            if (el.data('balance') !== undefined && +el.data('balance') < amount) return false;
            return true;
        }
        function selected() { var el = $('#payment .instant-bank-option.selected').first(); return el.length ? el : null; }
        function refresh(value) {
            amount = +value || 0;
            $('#payment .card[data-id]').each(function () {
                var el = $(this), ok = !amount || allowed(el), f = fee(el);
                el.toggleClass('instant-bank-option', ok).toggleClass('instant-bank-option-disabled', !ok);
                if (!ok) el.removeClass('selected');
                el.find('.bank-price').text(amount ? rupiah(amount + f) : '-');
                el.find('.bank-fee').text(!amount ? '' : (!ok ? (el.data('balance') !== undefined && amount >= +el.data('min') ? 'Saldo tidak cukup' : 'Tidak tersedia') : (f > 0 ? '+ ' + rupiah(f) + ' Biaya layanan' : '+ 0 Biaya layanan')));
            });
            onChange();
        }
        $(document).on('click', '#payment .instant-bank-option', function () {
            $('#payment .card[data-id]').removeClass('selected');
            $(this).addClass('selected');
            onChange();
        });
        return {
            refresh: refresh,
            selected: selected,
            total: function () { var el = selected(); return amount + (el ? fee(el) : 0); },
            select: function (id) { $('#payment .instant-bank-option').filter(function () { return $(this).data('id') === id; }).trigger('click'); },
            onChange: function (fn) { onChange = fn; },
        };
    })();
</script>
@endpush
@endonce
