<?php

namespace App\Http\Controllers\Webhook;

use App\Domain\Payment\PaymentService;
use App\Http\Controllers\Controller;
use App\Integrations\ProviderRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

class PaymentWebhookController extends Controller
{
    public function __invoke(Request $request, string $gateway, ProviderRegistry $registry, PaymentService $payments): JsonResponse
    {
        try {
            $provider = $registry->payment($gateway);
            $status = $provider->parseWebhook($request);
        } catch (InvalidArgumentException) {
            abort(404);
        }

        // Signature didn't verify — say so, without detail.
        if (! $status) {
            return response()->json(['success' => false], 403);
        }

        $order = $payments->apply($status, $gateway);

        return response()->json(
            method_exists($provider, 'webhookResponse') ? ($provider->webhookResponse($status, $order) ?? ['success' => true]) : ['success' => true]
        );
    }
}
