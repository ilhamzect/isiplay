<?php

namespace App\Integrations\Payment;

use App\Models\Order;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Psr\Http\Message\MessageInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

abstract class BaseGateway implements PaymentGateway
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

    protected function sandbox(): bool
    {
        return ($this->credentials['mode'] ?? 'production') === 'sandbox';
    }

    /** @var array{request: string, response: ?string}|null */
    private ?array $lastExchange = null;

    protected function http(): PendingRequest
    {
        // Every call to the provider is kept as sent and as answered, so a
        // failure can be logged with the real request and response.
        return Http::timeout(30)->connectTimeout(10)->acceptJson()
            ->withRequestMiddleware(function (RequestInterface $request) {
                $this->lastExchange = ['request' => $request->getMethod().' '.$request->getUri()."\n".self::raw($request), 'response' => null];

                return $request;
            })
            ->withResponseMiddleware(function (ResponseInterface $response) {
                $this->lastExchange = [
                    'request' => $this->lastExchange['request'] ?? '',
                    'response' => 'HTTP/'.$response->getProtocolVersion().' '.$response->getStatusCode().' '.$response->getReasonPhrase()."\n".self::raw($response),
                ];

                return $response;
            });
    }

    /** Headers, a blank line, then the body, exactly as they are. */
    private static function raw(MessageInterface $message): string
    {
        $text = '';
        foreach ($message->getHeaders() as $name => $values) {
            $text .= $name.': '.implode(', ', $values)."\n";
        }
        $body = $message->getBody();
        $content = (string) $body;
        if ($body->isSeekable()) {
            $body->rewind();
        }

        return $text."\n".$content;
    }

    /**
     * The last request this gateway sent and the provider's answer, raw
     * (response null: none came back, e.g. a timeout).
     *
     * @return array{request: string, response: ?string}|null
     */
    public function lastExchange(): ?array
    {
        return $this->lastExchange;
    }

    /** True when the gateway confirms payment inside create() (wallet). */
    public function isInstant(): bool
    {
        return false;
    }

    /**
     * Body a gateway expects back from a verified webhook; null = the default
     * `{success: true}`.
     */
    public function webhookResponse(PaymentStatus $status, ?Order $order): ?array
    {
        return null;
    }
}
