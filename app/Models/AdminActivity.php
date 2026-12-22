<?php

namespace App\Models;

use App\Support\Redactor;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One admin action (a form submit, a login). Read in admin → Log Aktivitas. */
class AdminActivity extends Model
{
    public const UPDATED_AT = null;

    /** Rows older than this are removed now and then. */
    public const KEEP_DAYS = 180;

    protected $table = 'admin_activity';

    protected $fillable = ['user_id', 'action', 'method', 'path', 'status', 'details', 'ip'];

    protected static function booted(): void
    {
        static::saving(fn (AdminActivity $a) => $a->details = Redactor::payload($a->details));
    }

    protected function casts(): array
    {
        return ['details' => 'array'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function record(string $action, ?int $userId, array $details = [], ?string $method = null, ?string $path = null, ?int $status = null): void
    {
        static::create([
            'user_id' => $userId, 'action' => $action, 'method' => $method, 'path' => $path ? mb_substr($path, 0, 255) : null,
            'status' => $status, 'details' => $details ?: null, 'ip' => request()?->ip(),
        ]);

        // Prune without needing cron: roughly once per 200 writes.
        if (random_int(1, 200) === 1) {
            static::where('created_at', '<', now()->subDays(self::KEEP_DAYS))->delete();
        }
    }
}
