<?php

namespace App\Integrations\Payment\Wallet;

use App\Integrations\Payment\BaseGateway;
use App\Integrations\Payment\PaymentChannel;
use App\Integrations\Payment\PaymentInstruction;
use App\Integrations\Payment\PaymentRequest;
use App\Integrations\Payment\PaymentStatus;
use App\Integrations\Support\TestResult;
use Illuminate\Http\Request;

/**
 * Pay with the customer's store balance. The debit itself is done by
 * CheckoutService (it needs the Customer and the order in one transaction);
 * this class only describes the channel.
 */
class WalletGateway extends BaseGateway
{
    public static function key(): string
    {
        return 'wallet';
    }

    public static function label(): string
    {
        return 'Saldo Akun';
    }

    public static function credentialFields(): array
    {
        return [];
    }

    public function testConnection(): TestResult
    {
        return TestResult::ok('Saldo akun tidak butuh koneksi.');
    }

    public function isInstant(): bool
    {
        return true;
    }

    public function channels(): array
    {
        return [new PaymentChannel('balance', 'Saldo Akun', 'wallet')];
    }

    public function create(PaymentRequest $request): PaymentInstruction
    {
        return new PaymentInstruction(gatewayRef: $request->reference);
    }

    public function status(string $gatewayRef, string $reference): PaymentStatus
    {
        return new PaymentStatus(PaymentStatus::PAID, $reference, $gatewayRef);
    }

    public function parseWebhook(Request $request): ?PaymentStatus
    {
        return null;
    }
}
