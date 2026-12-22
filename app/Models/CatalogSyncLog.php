<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CatalogSyncLog extends Model
{
    protected $fillable = [
        'distributor', 'status', 'created_count', 'updated_count', 'disabled_count',
        'changes', 'error', 'started_at', 'finished_at',
    ];

    protected function casts(): array
    {
        return [
            'changes' => 'array',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }
}
