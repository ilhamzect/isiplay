<?php

namespace Tests\Support;

use App\Integrations\Notification\BaseNotification;
use App\Integrations\Support\TestResult;
use RuntimeException;

class FakeNotification extends BaseNotification
{
    /** @var list<array{to: string, subject: string, body: string}> */
    public static array $sent = [];

    public static bool $fail = false;

    public static function key(): string
    {
        return 'fake';
    }

    public static function label(): string
    {
        return 'Fake';
    }

    public static function channel(): string
    {
        return self::WHATSAPP;
    }

    public static function credentialFields(): array
    {
        return [];
    }

    public function testConnection(): TestResult
    {
        return TestResult::ok();
    }

    public function send(string $to, string $subject, string $body): void
    {
        if (self::$fail) {
            throw new RuntimeException('provider down');
        }

        self::$sent[] = compact('to', 'subject', 'body');
    }
}
