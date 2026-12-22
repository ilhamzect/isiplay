<?php

namespace App\Support;

use App\Models\Integration;
use Throwable;

/**
 * Keeps provider secrets out of anything an admin can read or a log file
 * stores: order log payloads, test-connection messages, laravel.log.
 *
 * Two passes: keys that look secret are masked wherever they appear in an
 * array, and the actual credential values saved in `integrations` are masked
 * wherever they appear in text (an API echoing the key back, an exception
 * message that contains a URL with a token…).
 */
class Redactor
{
    public const MASK = '••••';

    private const SECRET_KEY = '/(pass(word)?|secret|token|api[_-]?key|private[_-]?key|server[_-]?key|signature|^sign$|^key$|authorization|^pin$|cookie)/i';

    /** @var list<string>|null */
    private static ?array $values = null;

    private static bool $loading = false;

    /**
     * @param  array<mixed>|null  $data
     * @return array<mixed>|null
     */
    public static function payload(?array $data): ?array
    {
        if ($data === null) {
            return null;
        }

        foreach ($data as $key => $value) {
            if (is_string($key) && preg_match(self::SECRET_KEY, $key) && (is_scalar($value) && $value !== '' && $value !== null)) {
                $data[$key] = self::MASK;
            } elseif (is_array($value)) {
                $data[$key] = self::payload($value);
            } elseif (is_string($value)) {
                $data[$key] = self::text($value);
            }
        }

        return $data;
    }

    public static function text(?string $text): ?string
    {
        if ($text === null || $text === '') {
            return $text;
        }

        foreach (self::values() as $secret) {
            $text = str_replace($secret, self::MASK, $text);
        }

        return $text;
    }

    /** Call after credentials change so the next redaction sees the new values. */
    public static function forget(): void
    {
        self::$values = null;
    }

    /** @return list<string> */
    private static function values(): array
    {
        if (self::$values !== null || self::$loading) {
            return self::$values ?? [];
        }

        self::$loading = true;
        try {
            $values = [];
            foreach (Integration::query()->get(['credentials']) as $integration) {
                foreach ((array) $integration->credentials as $value) {
                    // Short values (a "1", a username like "admin") would mask ordinary words.
                    if (is_string($value) && strlen(trim($value)) >= 8) {
                        $values[] = trim($value);
                    }
                }
            }
            // Longest first, so a secret that contains another is masked whole.
            usort($values, fn ($a, $b) => strlen($b) <=> strlen($a));
            self::$values = array_values(array_unique($values));
        } catch (Throwable) {
            self::$values = []; // no database yet (installer) — nothing to mask
        } finally {
            self::$loading = false;
        }

        return self::$values;
    }
}
