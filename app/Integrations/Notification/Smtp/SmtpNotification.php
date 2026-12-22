<?php

namespace App\Integrations\Notification\Smtp;

use App\Integrations\Notification\BaseNotification;
use App\Integrations\Support\CredentialField;
use App\Integrations\Support\TestResult;
use Illuminate\Mail\Mailer;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Transport\Smtp\SmtpTransport;
use Throwable;

/** Email through the store owner's own SMTP account (hosting mailbox, Gmail app password, …). */
class SmtpNotification extends BaseNotification
{
    public static function key(): string
    {
        return 'smtp';
    }

    public static function label(): string
    {
        return 'Email (SMTP lain)';
    }

    public static function channel(): string
    {
        return self::EMAIL;
    }

    public static function credentialFields(): array
    {
        return [
            new CredentialField('host', 'Host SMTP'),
            new CredentialField('port', 'Port'),
            new CredentialField('encryption', 'Enkripsi', 'select', options: ['tls' => 'STARTTLS (587)', 'ssl' => 'SSL (465)', 'none' => 'Tanpa enkripsi']),
            new CredentialField('username', 'Username'),
            new CredentialField('password', 'Password', 'password'),
            new CredentialField('from_address', 'Email pengirim'),
            new CredentialField('from_name', 'Nama pengirim', required: false),
        ];
    }

    public function testConnection(): TestResult
    {
        if (! filter_var($this->cred('from_address'), FILTER_VALIDATE_EMAIL)) {
            return TestResult::fail('Email pengirim tidak valid.');
        }

        try {
            $transport = $this->mailer()->getSymfonyTransport();
            if ($transport instanceof SmtpTransport) {
                $transport->start();
                $transport->stop();
            }
        } catch (Throwable $e) {
            return TestResult::fail($e->getMessage());
        }

        return TestResult::ok('Server SMTP menerima login.');
    }

    public function send(string $to, string $subject, string $body): void
    {
        $this->mailer()->raw($body, function (Message $message) use ($to, $subject) {
            $message->to($to)->subject($subject)
                ->from($this->cred('from_address'), $this->cred('from_name') ?: setting('store.name', config('app.name')));
        });
    }

    private function mailer(): Mailer
    {
        return Mail::build([
            'transport' => 'smtp',
            'host' => $this->cred('host'),
            'port' => (int) $this->cred('port'),
            // Symfony: "smtps" = implicit TLS; plain "smtp" upgrades with STARTTLS when offered.
            'scheme' => $this->cred('encryption') === 'ssl' ? 'smtps' : 'smtp',
            'username' => $this->cred('username'),
            'password' => $this->cred('password'),
            'timeout' => 20,
        ]);
    }
}
