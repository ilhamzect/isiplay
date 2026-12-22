<?php

namespace App\Domain\Ordering;

use App\Domain\Catalog\SupplierSelector;
use App\Domain\Payment\PaymentOption;
use App\Domain\Payment\PaymentOptions;
use App\Domain\Payment\PaymentService;
use App\Domain\Pricing\PricingEngine;
use App\Domain\Wallet\InsufficientBalance;
use App\Domain\Wallet\WalletService;
use App\Events\OrderPlaced;
use App\Integrations\Payment\PaymentRequest;
use App\Integrations\ProviderRegistry;
use App\Models\Customer;
use App\Models\Integration;
use App\Models\MembershipLevel;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Support\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class CheckoutService
{
    public function __construct(
        private ProviderRegistry $registry,
        private SupplierSelector $suppliers,
        private PricingEngine $pricing,
        private PaymentOptions $paymentOptions,
        private PaymentService $payments,
        private WalletService $wallet,
        private InvoiceNumber $invoices,
        private OrderStateMachine $states,
        private Settings $settings,
    ) {}

    /** Sell price for display, or null when nobody can supply the product right now. */
    /**
     * Price shown on the storefront: what is charged, and the regular price
     * when the product carries its own discount.
     *
     * @return array{price: float, regular: float}|null null = cannot be sold right now
     */
    public function quoteDetail(Product $product, ?Customer $customer = null): ?array
    {
        $supplier = $this->suppliers->primary($product, $this->registry->activeKeys(Integration::TYPE_DISTRIBUTOR));
        if (! $supplier) {
            return null;
        }

        $cost = (float) $supplier->cost_price;

        return [
            'price' => $this->pricing->sellPrice($product, $cost, $customer?->membershipLevel),
            'regular' => $this->pricing->regularPrice($product, $cost, $customer?->membershipLevel),
        ];
    }

    public function quote(Product $product, ?Customer $customer = null): ?float
    {
        $supplier = $this->suppliers->primary($product, $this->registry->activeKeys(Integration::TYPE_DISTRIBUTOR));

        return $supplier
            ? $this->pricing->sellPrice($product, (float) $supplier->cost_price, $customer?->membershipLevel)
            : null;
    }

    /**
     * @param  array<string, mixed>  $target  raw checkout form values
     * @param  string  $paymentOption  "gateway:channel"
     *
     * @throws CheckoutException
     */
    /**
     * Counter sale by an admin (Etalase → POS): the money was already taken
     * outside the system, so the order is created paid and goes straight to
     * fulfilment.
     */
    public function placePos(Product $product, array $target, User $admin, ?string $contactPhone = null): Order
    {
        $product->loadMissing('game')->load('suppliers');

        if (! $product->is_active || ! $product->game?->is_active) {
            throw new CheckoutException('Produk ini sedang tidak dijual.');
        }

        $supplier = $this->suppliers->primary($product, $this->registry->activeKeys(Integration::TYPE_DISTRIBUTOR));
        if (! $supplier) {
            throw new CheckoutException('Stok produk ini sedang kosong.');
        }

        $price = $this->pricing->sellPrice($product, (float) $supplier->cost_price);

        $order = Order::create([
            'invoice' => $this->invoices->next(),
            'contact_phone' => $contactPhone,
            'game_id' => $product->game_id,
            'product_id' => $product->id,
            'product_name' => $product->game->name.' - '.$product->name,
            'quantity' => 1,
            'target' => $this->cleanTarget($product->game->input_fields ?? [], $target),
            'cost_price' => $supplier->cost_price,
            'price' => $price,
            'fee' => 0,
            'total' => $price,
            'payment_gateway' => 'pos',
            'payment_channel' => 'cash',
            'payment_ref' => 'POS',
            'payment_payload' => ['channel_name' => 'Kasir (POS)'],
            'source' => 'pos',
            'meta' => ['pos_by' => $admin->id],
        ]);

        OrderPlaced::dispatch($order);
        $this->payments->markPaid($order, 'Dijual lewat kasir oleh '.$admin->name.'.', userId: $admin->id);

        return $order->refresh();
    }

    public function place(
        Product $product,
        array $target,
        string $paymentOption,
        ?Customer $customer = null,
        ?string $contactPhone = null,
        ?string $contactEmail = null,
        string $source = 'web',
    ): Order {
        // Suppliers are re-read on purpose: availability may have changed since the page rendered.
        $product->loadMissing('game')->load('suppliers');

        if (! $product->is_active || ! $product->game?->is_active) {
            throw new CheckoutException('Produk ini sedang tidak dijual.');
        }

        $supplier = $this->suppliers->primary($product, $this->registry->activeKeys(Integration::TYPE_DISTRIBUTOR));
        if (! $supplier) {
            throw new CheckoutException('Stok produk ini sedang kosong.');
        }

        $target = $this->cleanTarget($product->game->input_fields ?? [], $target);
        $price = $this->pricing->sellPrice($product, (float) $supplier->cost_price, $customer?->membershipLevel);

        $option = $this->paymentOptions->find($paymentOption, $price, $customer);
        if (! $option) {
            throw new CheckoutException('Metode pembayaran tidak tersedia.');
        }

        $fee = $option->channel->feeFor($price);
        $expiry = (int) $this->settings->get('order.payment_expiry_minutes', 60);

        $order = Order::create([
            'invoice' => $this->invoices->next(),
            'customer_id' => $customer?->id,
            'contact_phone' => $contactPhone ?: $customer?->phone,
            'contact_email' => $contactEmail ?: $customer?->email,
            'game_id' => $product->game_id,
            'product_id' => $product->id,
            'product_name' => $product->game->name.' - '.$product->name,
            'quantity' => 1,
            'target' => $target,
            'cost_price' => $supplier->cost_price,
            'price' => $price,
            'fee' => $fee,
            'total' => $price + $fee,
            'payment_gateway' => $option->gateway,
            'payment_channel' => $option->channel->code,
            'expires_at' => now()->addMinutes($expiry),
            'source' => $source,
        ]);

        return $this->startPayment($order, $option, $customer, $expiry);
    }

    /**
     * Wallet top-up: the buyer pays $amount (+ channel fee) and gets $amount as balance.
     *
     * @throws CheckoutException
     */
    public function placeTopup(Customer $customer, float $amount, string $paymentOption): Order
    {
        $min = (float) $this->settings->get('wallet.topup_min', 10000);
        $max = (float) $this->settings->get('wallet.topup_max', 5000000);

        if (! $this->settings->get('wallet.topup_enabled', true)) {
            throw new CheckoutException('Top up saldo sedang tidak tersedia.');
        }
        if ($amount < $min || $amount > $max) {
            throw new CheckoutException('Nominal top up antara '.rupiah($min).' dan '.rupiah($max).'.');
        }

        return $this->placeAccountOrder($customer, Order::TYPE_TOPUP, 'Top Up Saldo '.rupiah($amount), $amount, $paymentOption, allowWallet: false);
    }

    /** @throws CheckoutException */
    public function placeUpgrade(Customer $customer, MembershipLevel $level, string $paymentOption): Order
    {
        if (! $level->is_active || (float) $level->upgrade_price <= 0) {
            throw new CheckoutException('Level ini tidak bisa dibeli.');
        }
        if ($level->rank <= ($customer->membershipLevel?->rank ?? -1)) {
            throw new CheckoutException('Kamu sudah berada di level ini atau lebih tinggi.');
        }

        return $this->placeAccountOrder($customer, Order::TYPE_MEMBERSHIP, 'Upgrade Membership '.$level->name, (float) $level->upgrade_price, $paymentOption, ['level_id' => $level->id]);
    }

    private function placeAccountOrder(Customer $customer, string $type, string $name, float $amount, string $paymentOption, array $meta = [], bool $allowWallet = true): Order
    {
        $option = $this->paymentOptions->find($paymentOption, $amount, $customer, $allowWallet);
        if (! $option) {
            throw new CheckoutException('Metode pembayaran tidak tersedia.');
        }

        $fee = $option->channel->feeFor($amount);
        $expiry = (int) $this->settings->get('order.payment_expiry_minutes', 60);

        $order = Order::create([
            'invoice' => $this->invoices->next(),
            'type' => $type,
            'meta' => $meta ?: null,
            'customer_id' => $customer->id,
            'contact_phone' => $customer->phone,
            'contact_email' => $customer->email,
            'product_name' => $name,
            'target' => [],
            'price' => $amount,
            'fee' => $fee,
            'total' => $amount + $fee,
            'payment_gateway' => $option->gateway,
            'payment_channel' => $option->channel->code,
            'expires_at' => now()->addMinutes($expiry),
        ]);

        return $this->startPayment($order, $option, $customer, $expiry);
    }

    private function startPayment(Order $order, PaymentOption $option, ?Customer $customer, int $expiry): Order
    {
        if ($option->gateway === 'wallet') {
            return $this->payWithWallet($order, $customer);
        }

        $gateway = null;
        try {
            $gateway = $this->registry->payment($option->gateway);
            $instruction = $gateway->create(new PaymentRequest(
                reference: $order->invoice,
                amount: (float) $order->total,
                channel: $option->channel->code,
                customerName: $customer?->name ?: 'Pelanggan',
                customerPhone: $order->contact_phone,
                customerEmail: $order->contact_email,
                description: $order->product_name,
                returnUrl: route('store.order', $order->invoice),
                expiryMinutes: $expiry,
            ));
        } catch (Throwable $e) {
            $this->states->transition($order, OrderStatus::Cancelled, 'Gagal membuat pembayaran: '.$e->getMessage());
            // The real request and response, as sent and received (credentials
            // masked by the RedactSecrets tap). Readable in admin → Log Sistem.
            $exchange = $gateway instanceof \App\Integrations\Payment\BaseGateway ? $gateway->lastExchange() : null;
            Log::error('Payment could not be created', ['invoice' => $order->invoice, 'gateway' => $option->gateway, 'channel' => $option->channel->code, 'error' => $e->getMessage(),
                'request' => $exchange['request'] ?? null,
                'response' => $exchange['response'] ?? null]);

            throw new CheckoutException('Pembayaran tidak bisa dibuat saat ini. Coba metode lain.', previous: $e);
        }

        $order->update([
            'payment_ref' => $instruction->gatewayRef,
            'payment_payload' => [
                'qr_string' => $instruction->qrString,
                'qr_image_url' => $instruction->qrImageUrl,
                'va_number' => $instruction->vaNumber,
                'redirect_url' => $instruction->redirectUrl,
                'note' => $instruction->note,
                'channel_name' => $option->channel->name,
                'account' => $instruction->raw['account'] ?? null,
            ],
            'expires_at' => $instruction->expiresAt ?? $order->expires_at,
        ]);

        OrderPlaced::dispatch($order);

        return $order;
    }

    private function payWithWallet(Order $order, Customer $customer): Order
    {
        try {
            DB::transaction(function () use ($order, $customer) {
                $this->wallet->debit($customer, WalletService::BALANCE, (float) $order->total, 'purchase', $order, 'Pembelian '.$order->invoice);
                $order->update(['payment_ref' => $order->invoice, 'payment_payload' => ['channel_name' => 'Saldo Akun']]);
            });
        } catch (InsufficientBalance) {
            $this->states->transition($order, OrderStatus::Cancelled, 'Saldo tidak cukup.');

            throw new CheckoutException('Saldo akun tidak cukup.');
        }

        $this->payments->markPaid($order, 'Dibayar dengan saldo akun.');

        return $order;
    }

    /**
     * Keep only the fields the game defines, trimmed; reject missing required ones.
     *
     * @return array<string, string>
     */
    private function cleanTarget(array $fields, array $input): array
    {
        $clean = [];

        foreach ($fields as $field) {
            $key = $field['key'];
            $value = trim((string) ($input[$key] ?? ''));

            if ($value === '' && ($field['required'] ?? true)) {
                throw new CheckoutException(($field['label'] ?? $key).' wajib diisi.');
            }
            if (mb_strlen($value) > 100) {
                throw new CheckoutException(($field['label'] ?? $key).' terlalu panjang.');
            }
            if ($value !== '' && ($field['type'] ?? 'text') === 'select' && ! empty($field['options'])) {
                $allowed = array_map(fn ($o) => (string) (is_array($o) ? ($o['value'] ?? '') : $o), $field['options']);
                if (! in_array($value, $allowed, true)) {
                    throw new CheckoutException(($field['label'] ?? $key).' tidak valid.');
                }
            }
            if ($value !== '') {
                $clean[$key] = $value;
            }
        }

        if (isset($input['nickname']) && is_string($input['nickname'])) {
            $clean['nickname'] = mb_substr(trim($input['nickname']), 0, 100);
        }

        return $clean;
    }
}
