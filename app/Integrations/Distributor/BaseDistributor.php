<?php

namespace App\Integrations\Distributor;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;

abstract class BaseDistributor implements DistributorProvider
{
    /** @var array<string, mixed> */
    protected array $credentials = [];

    /** @var array<string, mixed> */
    protected array $settings = [];

    public function configure(array $credentials, array $settings = []): static
    {
        $this->credentials = $credentials;
        $this->settings = $settings;

        return $this;
    }

    protected function cred(string $key): string
    {
        return trim((string) ($this->credentials[$key] ?? ''));
    }

    protected function http(): PendingRequest
    {
        return Http::timeout(30)->connectTimeout(10)->acceptJson();
    }

    /**
     * The list in a price-list answer. An error must never pass for an empty
     * list: the importer would mark every item of the store as out of stock.
     *
     * @return list<array<string, mixed>>
     *
     * @throws RuntimeException
     */
    protected function listFrom(mixed $data, ?string $error, int $httpStatus = 200): array
    {
        if ($httpStatus >= 400 || ! is_array($data) || ! array_is_list($data)) {
            throw new RuntimeException(static::label().': '.($error ?: 'daftar harga tidak bisa diambil (HTTP '.$httpStatus.')'));
        }

        return $data;
    }

    public function parseCallback(Request $request): ?FulfilmentResult
    {
        return null;
    }

    /**
     * Canonical checkout keys are `user_id` and `zone`; anything else in
     * $target is passed through for adapters that need it.
     */
    protected function userId(array $target): string
    {
        return trim((string) ($target['user_id'] ?? reset($target) ?: ''));
    }

    protected function zone(array $target): string
    {
        return trim((string) ($target['zone'] ?? ''));
    }
}
