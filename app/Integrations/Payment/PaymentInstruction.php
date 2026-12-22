<?php

namespace App\Integrations\Payment;

use DateTimeInterface;

/**
 * What the buyer needs to pay: one of qrString / qrImageUrl / vaNumber /
 * redirectUrl. qrImageUrl is for gateways that hand out a QR picture
 * instead of its text (Winpay QRIS: qrContent null, qrUrl set). note is one
 * plain-text line shown with it (e.g. Mandiri's company code).
 */
final class PaymentInstruction
{
    public function __construct(
        public readonly string $gatewayRef,
        public readonly ?string $qrString = null,
        public readonly ?string $vaNumber = null,
        public readonly ?string $redirectUrl = null,
        public readonly float $fee = 0,
        public readonly ?DateTimeInterface $expiresAt = null,
        public readonly array $raw = [],
        public readonly ?string $qrImageUrl = null,
        public readonly ?string $note = null,
    ) {}
}
