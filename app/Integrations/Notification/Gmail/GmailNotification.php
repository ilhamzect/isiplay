<?php

namespace App\Integrations\Notification\Gmail;

use App\Integrations\Notification\Smtp\SmtpNotification;
use App\Integrations\Support\CredentialField;

/**
 * Email through a Gmail / Google Workspace account. Same as SMTP with the
 * server settings filled in, so the owner only needs the address and an
 * App Password (Google refuses the normal account password over SMTP).
 */
class GmailNotification extends SmtpNotification
{
    public static function key(): string
    {
        return 'gmail';
    }

    public static function label(): string
    {
        return 'Gmail';
    }

    public static function credentialFields(): array
    {
        return [
            new CredentialField('email', 'Alamat Gmail', help: 'Akun Gmail atau Google Workspace pengirim email, mis. tokoanda@gmail.com.'),
            new CredentialField('password', 'App Password', 'password',
                help: 'Bukan password akun. Aktifkan Verifikasi 2 Langkah di akun Google, lalu buat App Password di myaccount.google.com/apppasswords (16 huruf).'),
            new CredentialField('from_name', 'Nama pengirim', required: false, help: 'Kosongkan untuk memakai nama toko.'),
        ];
    }

    protected function cred(string $key): string
    {
        return match ($key) {
            'host' => 'smtp.gmail.com',
            'port' => '587',
            'encryption' => 'tls',
            'username', 'from_address' => parent::cred('email'),
            // Google shows the App Password in groups of four: "abcd efgh ijkl mnop".
            'password' => str_replace(' ', '', parent::cred('password')),
            default => parent::cred($key),
        };
    }
}
