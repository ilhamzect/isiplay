<?php

namespace App\Domain\Wallet;

use App\Models\Customer;
use App\Models\WalletTransaction;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * The only writer of customers.balance / customers.coin. Each change locks the
 * customer row, updates the column and appends a ledger row in one transaction.
 */
class WalletService
{
    public const BALANCE = 'balance';

    public const COIN = 'coin';

    public function credit(Customer $customer, string $wallet, float $amount, string $reason, ?Model $reference = null, ?string $description = null, ?int $userId = null): WalletTransaction
    {
        return $this->move($customer, $wallet, 'credit', $amount, $reason, $reference, $description, $userId);
    }

    /** @throws InsufficientBalance */
    public function debit(Customer $customer, string $wallet, float $amount, string $reason, ?Model $reference = null, ?string $description = null, ?int $userId = null): WalletTransaction
    {
        return $this->move($customer, $wallet, 'debit', $amount, $reason, $reference, $description, $userId);
    }

    private function move(Customer $customer, string $wallet, string $direction, float $amount, string $reason, ?Model $reference, ?string $description, ?int $userId): WalletTransaction
    {
        if (! in_array($wallet, [self::BALANCE, self::COIN], true)) {
            throw new InvalidArgumentException("Unknown wallet [$wallet].");
        }
        if ($amount <= 0) {
            throw new InvalidArgumentException('Amount must be positive.');
        }

        return DB::transaction(function () use ($customer, $wallet, $direction, $amount, $reason, $reference, $description, $userId) {
            $locked = Customer::whereKey($customer->getKey())->lockForUpdate()->firstOrFail();
            $current = (float) $locked->{$wallet};

            if ($direction === 'debit' && $current + 1e-9 < $amount) {
                throw new InsufficientBalance("Insufficient {$wallet}: has {$current}, needs {$amount}.");
            }

            $after = round($direction === 'credit' ? $current + $amount : $current - $amount, 2);

            $locked->forceFill([$wallet => $after])->save();
            $customer->setAttribute($wallet, $locked->{$wallet});

            return WalletTransaction::create([
                'customer_id' => $locked->id,
                'wallet' => $wallet,
                'direction' => $direction,
                'amount' => $amount,
                'balance_after' => $after,
                'reason' => $reason,
                'reference_type' => $reference?->getMorphClass(),
                'reference_id' => $reference?->getKey(),
                'description' => $description,
                'created_by' => $userId,
            ]);
        });
    }
}
