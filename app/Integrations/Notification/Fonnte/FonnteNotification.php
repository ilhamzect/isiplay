<?php

namespace App\Integrations\Notification\Fonnte;

use App\Integrations\Notification\BaseNotification;
use App\Integrations\Support\CredentialField;
use App\Integrations\Support\TestResult;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** WhatsApp through fonnte.com (device token). */
class FonnteNotification extends BaseNotification
{
    private const BASE = 'https://api.fonnte.com';

    public static function key(): string
    {
        return 'fonnte';
    }

    public static function label(): string
    {
        return 'WhatsApp (Fonnte)';
    }

    public static function channel(): string
    {
        return self::WHATSAPP;
    }

    public static function credentialFields(): array
    {
        return [new CredentialField('token', 'Token Device', 'password')];
    }

    public function testConnection(): TestResult
    {
        $response = $this->http()->post(self::BASE.'/device');

        if (! $response->successful() || ! $response->json('status')) {
            return TestResult::fail((string) ($response->json('reason') ?? 'Token ditolak Fonnte.'));
        }

        if ($response->json('device_status') !== 'connect') {
            return TestResult::fail('Token valid, tetapi device WhatsApp belum terhubung.');
        }

        return TestResult::ok('Device '.$response->json('device').' terhubung.');
    }

    public function send(string $to, string $subject, string $body): void
    {
        $response = $this->http()->asForm()->post(self::BASE.'/send', [
            'target' => self::normalizePhone($to),
            'message' => $body,
            'countryCode' => '62',
        ]);

        if (! $response->successful() || ! $response->json('status')) {
            throw new RuntimeException('Fonnte: '.($response->json('reason') ?? 'HTTP '.$response->status()));
        }
    }

    /** 0812… / +62812… / 62812… → 62812… */
    public static function normalizePhone(string $phone): string
    {
        $digits = preg_replace('/\D/', '', $phone);

        return str_starts_with($digits, '0') ? '62'.substr($digits, 1) : $digits;
    }

    private function http(): PendingRequest
    {
        return Http::timeout(20)->connectTimeout(10)->withHeaders(['Authorization' => $this->cred('token')]);
    }
}
