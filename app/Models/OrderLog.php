<?php

namespace App\Models;

use App\Support\Redactor;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['order_id', 'from_status', 'to_status', 'event', 'message', 'payload', 'user_id'];

    protected static function booted(): void
    {
        // Raw webhook / distributor payloads are shown in admin: never keep secrets in them.
        static::saving(function (OrderLog $log) {
            $log->payload = Redactor::payload($log->payload);
            $log->message = Redactor::text($log->message);
        });
    }

    protected function casts(): array
    {
        return ['payload' => 'array'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
