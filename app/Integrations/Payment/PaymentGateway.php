<?php

namespace App\Integrations\Payment;

use App\Integrations\Support\Provider;
use Illuminate\Http\Request;

interface PaymentGateway extends Provider
{
    /** @return list<PaymentChannel> */
    public function channels(): array;

    public function create(PaymentRequest $request): PaymentInstruction;

    public function status(string $gatewayRef, string $reference): PaymentStatus;

    /** Verify signature + parse a webhook; null when invalid. */
    public function parseWebhook(Request $request): ?PaymentStatus;

    /** True when payment is confirmed inside create() (wallet). */
    public function isInstant(): bool;
}
