<?php

namespace App\Integrations\Notification;

abstract class BaseNotification implements NotificationProvider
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
}
