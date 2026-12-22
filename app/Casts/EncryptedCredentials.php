<?php

namespace App\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

/**
 * Same storage as Laravel's `encrypted:array` (JSON, encrypted with APP_KEY),
 * but a value encrypted with another key (a store reinstalled onto its old
 * database with a new APP_KEY) reads as null instead of throwing: the
 * provider simply needs its credentials entered again. Saving over such a
 * value never has to decrypt it first.
 */
class EncryptedCredentials implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?array
    {
        if ($value === null || $value === '') {
            return null;
        }

        try {
            return json_decode(Crypt::decryptString($value), true);
        } catch (DecryptException) {
            return null;
        }
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return $value === null ? null : Crypt::encryptString(json_encode($value));
    }

    /** Stored, but not readable with the current APP_KEY. */
    public static function unreadable(?string $raw, ?\Illuminate\Contracts\Encryption\StringEncrypter $with = null): bool
    {
        if ($raw === null || $raw === '') {
            return false;
        }
        try {
            ($with ?? Crypt::getFacadeRoot())->decryptString($raw);

            return false;
        } catch (DecryptException) {
            return true;
        }
    }
}
