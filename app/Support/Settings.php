<?php

namespace App\Support;

use App\Models\Option;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * Store settings backed by the `option` table, cached as one map.
 * Values are JSON-encoded so arrays/bools/numbers round-trip.
 */
class Settings
{
    private const CACHE_KEY = 'isiplay.settings';

    /** @var array<string, mixed>|null */
    private ?array $loaded = null;

    public function get(string $key, mixed $default = null): mixed
    {
        $all = $this->all();

        return array_key_exists($key, $all) ? $all[$key] : $default;
    }

    public function set(string $key, mixed $value): void
    {
        Option::updateOrCreate(['option_name' => $key], ['value' => json_encode($value)]);
        $this->flush();
    }

    /** @param array<string, mixed> $values */
    public function setMany(array $values): void
    {
        foreach ($values as $key => $value) {
            Option::updateOrCreate(['option_name' => $key], ['value' => json_encode($value)]);
        }
        $this->flush();
    }

    public function forget(string $key): void
    {
        Option::where('option_name', $key)->delete();
        $this->flush();
    }

    /** @return array<string, mixed> */
    public function all(): array
    {
        if ($this->loaded !== null) {
            return $this->loaded;
        }

        $cached = Cache::get(self::CACHE_KEY);
        if (is_array($cached)) {
            return $this->loaded = $cached;
        }

        // Before install there may be no table, or no database at all — don't cache that.
        try {
            if (! Schema::hasTable('option')) {
                return $this->loaded = [];
            }
        } catch (\Throwable) {
            return $this->loaded = [];
        }

        // Isiplay's own keys are always dotted ("store.name"). Undotted rows are
        // left over from older installs and are never loaded here.
        $values = Option::where('option_name', 'like', '%.%')->pluck('value', 'option_name')
            ->map(function ($raw) {
                $decoded = json_decode((string) $raw, true);

                // Rows written by something other than this class may not be
                // JSON — keep them as-is.
                return json_last_error() === JSON_ERROR_NONE ? $decoded : $raw;
            })
            ->all();

        Cache::forever(self::CACHE_KEY, $values);

        return $this->loaded = $values;
    }

    public function flush(): void
    {
        $this->loaded = null;
        Cache::forget(self::CACHE_KEY);
    }
}
