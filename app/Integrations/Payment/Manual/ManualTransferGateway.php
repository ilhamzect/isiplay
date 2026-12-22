<?php

namespace App\Integrations\Payment\Manual;

use App\Integrations\Payment\BaseGateway;
use App\Integrations\Payment\PaymentChannel;
use App\Integrations\Payment\PaymentInstruction;
use App\Integrations\Payment\PaymentRequest;
use App\Integrations\Payment\PaymentStatus;
use App\Integrations\Support\TestResult;
use Illuminate\Http\Request;

/**
 * Bank / e-wallet transfer confirmed by an admin. Accounts live in the
 * integration's settings: accounts = [{code, bank, number, holder}].
 */
class ManualTransferGateway extends BaseGateway
{
    public static function key(): string
    {
        return 'manual';
    }

    public static function label(): string
    {
        return 'Transfer Manual';
    }

    public static function credentialFields(): array
    {
        return [];
    }

    public function testConnection(): TestResult
    {
        return $this->accounts() === []
            ? TestResult::fail('Tambahkan minimal satu rekening tujuan.')
            : TestResult::ok(count($this->accounts()).' rekening aktif.');
    }

    /** @return list<array{code:string,bank:string,number:string,holder:string}> */
    public function accounts(): array
    {
        return array_values((array) ($this->settings['accounts'] ?? []));
    }

    public function channels(): array
    {
        return array_map(
            fn (array $a) => new PaymentChannel($a['code'], $a['bank'], 'manual'),
            $this->accounts(),
        );
    }

    public function create(PaymentRequest $request): PaymentInstruction
    {
        $account = collect($this->accounts())->firstWhere('code', $request->channel);

        return new PaymentInstruction(
            gatewayRef: $request->reference,
            expiresAt: now()->addMinutes($request->expiryMinutes),
            raw: ['account' => $account],
        );
    }

    public function status(string $gatewayRef, string $reference): PaymentStatus
    {
        return new PaymentStatus(PaymentStatus::PENDING, $reference, $gatewayRef);
    }

    public function parseWebhook(Request $request): ?PaymentStatus
    {
        return null;
    }
}
