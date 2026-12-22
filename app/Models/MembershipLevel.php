<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MembershipLevel extends Model
{
    protected $fillable = [
        'name', 'slug', 'rank', 'upgrade_price', 'min_total_spend', 'benefits', 'is_default', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'upgrade_price' => 'decimal:2',
            'min_total_spend' => 'decimal:2',
            'benefits' => 'array',
            'is_default' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function customers(): HasMany
    {
        return $this->hasMany(Customer::class);
    }

    public static function default(): ?self
    {
        return static::where('is_default', true)->first();
    }
}
