<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PriceRule extends Model
{
    public const SCOPE_GLOBAL = 'global';

    public const SCOPE_CATEGORY = 'category';

    public const SCOPE_GAME = 'game';

    public const SCOPE_PRODUCT = 'product';

    public const TYPE_PERCENT = 'percent'; // cost * (1 + value/100)

    public const TYPE_FLAT = 'flat';       // cost + value

    public const TYPE_FIXED = 'fixed';     // value, regardless of cost

    protected $fillable = ['scope', 'scope_id', 'membership_level_id', 'type', 'value', 'min_profit', 'is_active'];

    protected function casts(): array
    {
        return [
            'value' => 'decimal:4',
            'min_profit' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    public function membershipLevel(): BelongsTo
    {
        return $this->belongsTo(MembershipLevel::class);
    }
}
