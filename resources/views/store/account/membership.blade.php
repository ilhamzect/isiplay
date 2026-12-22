@extends('store.account.shell')

@section('title', 'Membership')

@section('member')
    <div class="row mb-3">
        <div class="col-md-12"><h5 class="mb-1">Membership</h5><p class="mb-0" style="font-size:13px">Total belanja {{ rupiah($customer->total_spend) }}</p></div>
    </div>

    @php($currentRank = $customer->membershipLevel?->rank ?? -1)
    <div class="row">
        @foreach ($levels as $level)
            <div class="col-md-6 mb-3">
                <div class="card account-card h-100">
                    <div class="card-body d-flex flex-column">
                        <div class="d-flex justify-content-between align-items-baseline gap-2">
                            <h5 class="mb-0">{{ $level->name }}</h5>
                            @if ($level->id === $customer->membership_level_id)
                                <span class="status-completed">Level kamu</span>
                            @elseif ((float) $level->upgrade_price > 0)
                                <strong>{{ rupiah($level->upgrade_price) }}</strong>
                            @endif
                        </div>
                        @if ($level->benefits)
                            <ul class="mt-3 mb-0 ps-3" style="font-size:13px">
                                @foreach ($level->benefits as $benefit)<li>{{ $benefit }}</li>@endforeach
                            </ul>
                        @endif
                        @if ($level->min_total_spend !== null && $level->rank > $currentRank)
                            <p class="mt-3 mb-0" style="font-size:12px">Naik otomatis setelah total belanja {{ rupiah($level->min_total_spend) }}.</p>
                        @endif

                        @if ($level->rank > $currentRank && (float) $level->upgrade_price > 0)
                            <form method="post" action="{{ route('store.membership.upgrade', $level) }}" class="mt-auto pt-3">
                                @csrf
                                <label class="form-label" for="pay-{{ $level->id }}">Bayar dengan</label>
                                <select class="form-select mb-3" id="pay-{{ $level->id }}" name="payment" required>
                                    @foreach ($paymentOptions as $option)
                                        @if ($level->upgrade_price >= $option->channel->minAmount && ($option->channel->maxAmount === null || $level->upgrade_price <= $option->channel->maxAmount))
                                            <option value="{{ $option->id() }}">{{ $option->channel->name }}@if ($option->gateway === 'wallet') ({{ rupiah($customer->balance) }})@elseif ($option->channel->feeFor((float) $level->upgrade_price) > 0) (+{{ rupiah($option->channel->feeFor((float) $level->upgrade_price)) }})@endif</option>
                                        @endif
                                    @endforeach
                                </select>
                                <button class="btn my-btn-primary w-100" type="submit">Upgrade ke {{ $level->name }}</button>
                            </form>
                        @endif
                    </div>
                </div>
            </div>
        @endforeach
    </div>
@endsection
