<?php

namespace App\Integrations\Notification;

use App\Integrations\Support\Provider;

interface NotificationProvider extends Provider
{
    public const WHATSAPP = 'whatsapp';

    public const EMAIL = 'email';

    /** Which address this provider delivers to: whatsapp (phone) or email. */
    public static function channel(): string;

    /** @throws \Throwable when the message could not be handed to the provider */
    public function send(string $to, string $subject, string $body): void;
}
