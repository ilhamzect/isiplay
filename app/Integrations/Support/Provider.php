<?php

namespace App\Integrations\Support;

/** Shared surface of every pluggable provider (distributor, payment, …). */
interface Provider
{
    /** Stable key stored in integrations.provider, e.g. "vip", "midtrans". */
    public static function key(): string;

    public static function label(): string;

    /** @return list<CredentialField> */
    public static function credentialFields(): array;

    /** @param array<string, mixed> $credentials */
    public function configure(array $credentials, array $settings = []): static;

    public function testConnection(): TestResult;
}
