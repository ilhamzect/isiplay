@extends('store.account.shell')

@section('title', 'Top Up Saldo')

@section('member')
    <div class="row mb-4">
        <div class="col-md-6"><h5 class="mb-0">Topup Saldo</h5></div>
    </div>

    <form id="formInstant" method="post" action="{{ route('store.topup') }}">
        @csrf
        <input type="hidden" name="payment" id="input-payment" value="{{ old('payment') }}">
        <div class="row">
            @foreach ([20000, 50000, 100000, 200000, 500000, 1000000] as $preset)
                @if ($preset >= $min && $preset <= $max)
                    <div class="instantItemCard col-md-4 col-6" data-amount="{{ $preset }}">
                        <div class="instant-card-option">
                            <div class="instant-title"><span>Saldo</span><h6>{{ rupiah($preset) }}</h6></div>
                        </div>
                    </div>
                @endif
            @endforeach
        </div>
        <div class="instant-card-product card mt-2">
            <div class="card-body">
                <label class="form-label" for="amount">Nominal</label>
                <input class="form-control" id="amount" name="amount" type="number" inputmode="numeric" min="{{ (int) $min }}" max="{{ (int) $max }}" step="1000" value="{{ old('amount') }}" placeholder="{{ (int) $min }}" required>
            </div>
        </div>
    </form>

    @include('store.partials.payment-cards', ['paymentOptions' => $paymentOptions, 'customer' => $customer])

    <div class="row align-items-center mt-4">
        <div class="col-md-9 col-12"><span class="instant-footer-title">Total</span><h5 class="mt-1 instant-footer-price" id="title-price">Rp 0</h5></div>
        <div class="col-md-3 col-12 text-end"><a onclick="payTopup();" class="btn my-btn-primary w-100" role="button">Bayar Sekarang</a></div>
    </div>
@endsection

@push('scripts')
<script>
    $(function () {
        var amount = $('#amount');
        function sync() {
            $('.instant-card-option').removeClass('selected');
            $('.instantItemCard[data-amount="' + amount.val() + '"] .instant-card-option').addClass('selected');
            payCards.refresh(amount.val());
        }
        payCards.onChange(function () {
            var el = payCards.selected();
            $('#input-payment').val(el ? el.data('id') : '');
            $('#title-price').text(rupiah(payCards.total()));
        });
        $('.instantItemCard').on('click', function () { amount.val($(this).data('amount')); sync(); });
        amount.on('input', sync);
        sync();
        if ($('#input-payment').val()) payCards.select($('#input-payment').val());
    });

    function payTopup() {
        var value = +$('#amount').val();
        if (!value || value < {{ (int) $min }} || value > {{ (int) $max }}) return toaster('error', 'Nominal top up {{ rupiah($min) }} - {{ rupiah($max) }}');
        if (!payCards.selected()) return toaster('error', 'Pilih Metode Pembayaran');
        document.getElementById('formInstant').submit();
    }
</script>
@endpush
