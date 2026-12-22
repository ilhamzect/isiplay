<?php

namespace Tests\Feature\Domain;

use App\Domain\Wallet\InsufficientBalance;
use App\Domain\Wallet\WalletService;
use App\Models\Customer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WalletServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_credit_and_debit_are_ledgered(): void
    {
        $customer = Customer::create(['name' => 'Budi', 'email' => 'budi@example.test']);
        $wallet = app(WalletService::class);

        $wallet->credit($customer, 'balance', 50000, 'topup');
        $tx = $wallet->debit($customer, 'balance', 12500, 'purchase');

        $this->assertSame('37500.00', $customer->fresh()->balance);
        $this->assertSame('37500.00', $tx->balance_after);
        $this->assertSame(2, $customer->walletTransactions()->count());
    }

    public function test_debit_more_than_balance_throws_and_changes_nothing(): void
    {
        $customer = Customer::create(['name' => 'Budi', 'email' => 'budi@example.test']);
        $wallet = app(WalletService::class);
        $wallet->credit($customer, 'coin', 100, 'reward');

        try {
            $wallet->debit($customer, 'coin', 150, 'purchase');
            $this->fail('Expected InsufficientBalance');
        } catch (InsufficientBalance) {
        }

        $this->assertSame('100.00', $customer->fresh()->coin);
        $this->assertSame(1, $customer->walletTransactions()->count());
    }
}
