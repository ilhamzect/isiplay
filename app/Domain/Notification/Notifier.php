<?php

namespace App\Domain\Notification;

use App\Domain\Ordering\OrderStateMachine;
use App\Integrations\Notification\NotificationProvider;
use App\Integrations\ProviderRegistry;
use App\Models\Integration;
use App\Models\Order;
use App\Support\Settings;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Sends order messages over every active notification provider (WhatsApp,
 * email). Delivery problems are logged and swallowed: a notification must
 * never break an order.
 */
class Notifier
{
    public function __construct(
        private ProviderRegistry $registry,
        private Settings $settings,
        private OrderStateMachine $states,
    ) {}

    /** @param string $event one of the keys in config('isiplay.notifications.templates') */
    public function order(Order $order, string $event): void
    {
        $template = $this->template($event);
        if ($template === null) {
            return;
        }

        $body = $this->render($template, $order);
        $subject = $this->subject($event, $order);

        $sent = $this->deliver($order->contact_phone, $order->contact_email, $subject, $body);
        if ($sent !== []) {
            $this->states->log($order, 'notification', $event.' → '.implode(', ', $sent));
        }

        if (in_array($event, (array) config('isiplay.notifications.admin_events'), true)) {
            $this->admin($subject, "[Admin] {$body}");
        }
    }

    /** The customer message that matches each order status (what "resend invoice" sends). */
    public const STATUS_EVENTS = [
        'pending' => 'order_created',
        'paid' => 'order_paid',
        'processing' => 'order_paid',
        'success' => 'order_success',
        'failed' => 'order_failed',
        'refunded' => 'order_refunded',
    ];

    /**
     * Send the buyer the message for the order's current status again (admin
     * action). Never copies the store owner.
     *
     * @return list<string>|null provider keys that accepted it; null when the
     *                           status has no message or its template is off
     */
    public function resend(Order $order, ?int $userId = null): ?array
    {
        $event = self::STATUS_EVENTS[$order->status->value] ?? null;
        $template = $event ? $this->template($event) : null;
        if ($template === null) {
            return null;
        }

        $sent = $this->deliver($order->contact_phone, $order->contact_email, $this->subject($event, $order), $this->render($template, $order));
        $this->states->log($order, 'notification', 'Kirim ulang '.$event.' → '.($sent === [] ? 'tidak terkirim' : implode(', ', $sent)), userId: $userId);

        return $sent;
    }

    /** Message to the store owner's own WhatsApp / email, when configured. */
    public function admin(string $subject, string $body): void
    {
        $phone = (string) $this->settings->get('notify.admin_whatsapp', '');
        $email = (string) $this->settings->get('notify.admin_email', '');

        if ($phone !== '' || $email !== '') {
            $this->deliver($phone, $email, $subject, $body);
        }
    }

    /**
     * @return list<string> provider keys that accepted the message
     */
    public function deliver(?string $phone, ?string $email, string $subject, string $body): array
    {
        $sent = [];

        foreach (Integration::ofType(Integration::TYPE_NOTIFICATION)->active()->get() as $integration) {
            try {
                /** @var NotificationProvider $provider */
                $provider = $this->registry->fromIntegration($integration);
                $to = $provider::channel() === NotificationProvider::EMAIL ? $email : $phone;

                if (! $to) {
                    continue;
                }

                $provider->send($to, $subject, $body);
                $sent[] = $integration->provider;
            } catch (Throwable $e) {
                Log::warning("Notification via {$integration->provider} failed: ".$e->getMessage());
            }
        }

        return $sent;
    }

    public function hasChannel(?string $channel = null): bool
    {
        foreach (Integration::ofType(Integration::TYPE_NOTIFICATION)->active()->pluck('provider') as $key) {
            $class = $this->registry->available(Integration::TYPE_NOTIFICATION)[$key] ?? null;
            if ($class && ($channel === null || $class::channel() === $channel)) {
                return true;
            }
        }

        return false;
    }

    /** Stored template, falling back to the shipped default. Null = event switched off. */
    public function template(string $event): ?string
    {
        $default = config("isiplay.notifications.templates.{$event}");
        if ($default === null) {
            return null;
        }

        $custom = $this->settings->get('notify.templates', [])[$event] ?? null;
        if (is_array($custom)) {
            if (! ($custom['enabled'] ?? true)) {
                return null;
            }

            return trim((string) ($custom['body'] ?? '')) !== '' ? $custom['body'] : $default;
        }

        return $default;
    }

    public function render(string $template, Order $order): string
    {
        $target = collect($order->target ?? [])->except('nickname')->implode(' / ');

        return strtr($template, [
            '{store}' => (string) $this->settings->get('store.name', config('app.name')),
            '{invoice}' => $order->invoice,
            '{product}' => $order->product_name,
            '{target}' => $target,
            '{nickname}' => (string) ($order->target['nickname'] ?? ''),
            '{total}' => rupiah($order->total),
            '{status}' => $order->status->label(),
            '{payment}' => (string) ($order->payment_payload['channel_name'] ?? $order->payment_channel),
            '{sn}' => (string) $order->serial_number,
            '{url}' => route('store.order', $order->invoice),
        ]);
    }

    private function subject(string $event, Order $order): string
    {
        $label = config("isiplay.notifications.subjects.{$event}", 'Pesanan');

        return "{$label} {$order->invoice}";
    }
}
