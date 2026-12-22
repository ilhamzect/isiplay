<?php

namespace App\Models;

use App\Domain\Ordering\OrderStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Order extends Model
{
    // status is not mass-assignable: it only changes through
    // App\Domain\Ordering\OrderStateMachine.
    public const TYPE_PURCHASE = 'purchase';

    public const TYPE_TOPUP = 'topup';

    public const TYPE_MEMBERSHIP = 'membership';

    protected $fillable = [
        'invoice', 'type', 'meta', 'customer_id', 'contact_phone', 'contact_email', 'game_id', 'product_id',
        'product_name', 'quantity', 'target', 'cost_price', 'price', 'discount', 'fee', 'total',
        'payment_gateway', 'payment_channel', 'payment_ref', 'payment_payload', 'expires_at',
        'distributor', 'supplier_sku', 'supplier_ref', 'serial_number', 'source', 'notes',
    ];

    protected $attributes = [
        'status' => 'pending',
        'type' => self::TYPE_PURCHASE,
    ];

    protected function casts(): array
    {
        return [
            'status' => OrderStatus::class,
            'target' => 'array',
            'meta' => 'array',
            'payment_payload' => 'array',
            'tried_distributors' => 'array',
            'cost_price' => 'decimal:2',
            'price' => 'decimal:2',
            'discount' => 'decimal:2',
            'fee' => 'decimal:2',
            'total' => 'decimal:2',
            'paid_at' => 'datetime',
            'expires_at' => 'datetime',
            'fulfilled_at' => 'datetime',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function game(): BelongsTo
    {
        return $this->belongsTo(Game::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function logs(): HasMany
    {
        return $this->hasMany(OrderLog::class)->orderBy('id');
    }

    /** Whether there is someone to ask about this order's status: the gateway while unpaid, the distributor while processing. */
    public function canRefetch(): bool
    {
        return match ($this->status) {
            OrderStatus::Pending => $this->payment_ref && ! in_array($this->payment_gateway, ['manual', 'wallet'], true),
            OrderStatus::Processing => $this->distributor && $this->distributor !== 'manual'
                && ($this->supplier_ref || $this->distributor === 'digiflazz'),
            default => false,
        };
    }

    public function isPurchase(): bool
    {
        return $this->type === self::TYPE_PURCHASE;
    }

    public function profit(): float
    {
        if (! $this->isPurchase()) {
            return 0.0;
        }

        return (float) $this->price * $this->quantity - (float) $this->discount - (float) $this->cost_price * $this->quantity;
    }
}
