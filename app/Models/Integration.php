<?php

namespace App\Models;

use App\Casts\EncryptedCredentials;
use App\Integrations\ProviderRegistry;
use App\Support\Redactor;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Integration extends Model
{
    protected static function booted(): void
    {
        $forget = function () {
            app(ProviderRegistry::class)->forgetActive();
            Redactor::forget();
        };
        static::saving(function (Integration $i) {
            $message = Redactor::text($i->last_test_message);
            // The credentials being saved right now aren't in the Redactor's list yet.
            foreach ((array) $i->credentials as $value) {
                if (is_string($value) && strlen(trim($value)) >= 8 && $message !== null) {
                    $message = str_replace(trim($value), Redactor::MASK, $message);
                }
            }
            $i->last_test_message = $message;
        });
        static::saved($forget);
        static::deleted($forget);
    }

    public const TYPE_DISTRIBUTOR = 'distributor';

    public const TYPE_PAYMENT = 'payment';

    public const TYPE_NOTIFICATION = 'notification';

    public const TYPE_STORAGE = 'storage';

    protected $fillable = [
        'type', 'provider', 'name', 'credentials', 'settings', 'is_active',
        'last_tested_at', 'last_test_ok', 'last_test_message',
    ];

    protected $hidden = ['credentials'];

    protected function casts(): array
    {
        return [
            'credentials' => EncryptedCredentials::class,
            'settings' => 'array',
            'is_active' => 'boolean',
            'last_test_ok' => 'boolean',
            'last_tested_at' => 'datetime',
        ];
    }

    /** Saved with another APP_KEY (reinstall onto an old database): enter them again. */
    public function credentialsUnreadable(): bool
    {
        return EncryptedCredentials::unreadable($this->getRawOriginal('credentials'));
    }

    /** @return \Illuminate\Support\Collection<int, self> */
    public static function unreadable(): \Illuminate\Support\Collection
    {
        return static::query()->whereNotNull('credentials')->get()->filter->credentialsUnreadable()->values();
    }

    public function scopeActive(Builder $q): void
    {
        $q->where('is_active', true);
    }

    public function scopeOfType(Builder $q, string $type): void
    {
        $q->where('type', $type);
    }
}
