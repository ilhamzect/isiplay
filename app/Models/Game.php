<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Game extends Model
{
    /** Storefront filter tabs, in display order. */
    public const TYPES = [
        'game' => 'Game',
        'voucher' => 'Voucher',
        'app' => 'Aplikasi',
        'service' => 'Service',
        'ppob' => 'Lainnya',
    ];

    public const TYPE_SERVICE = 'service';

    protected $fillable = [
        'game_category_id', 'name', 'slug', 'type', 'publisher', 'image', 'banner', 'description',
        'instructions', 'input_fields', 'nickname_check', 'is_featured', 'is_active', 'sort',
    ];

    protected function casts(): array
    {
        return [
            'input_fields' => 'array',
            'nickname_check' => 'boolean',
            'is_featured' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(GameCategory::class, 'game_category_id');
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function scopeActive(Builder $q): void
    {
        $q->where('is_active', true);
    }
}
