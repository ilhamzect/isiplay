<?php

namespace App\Http\Controllers\Webhook;

use App\Domain\Fulfilment\FulfilmentService;
use App\Domain\Ordering\OrderStatus;
use App\Http\Controllers\Controller;
use App\Integrations\Distributor\FulfilmentResult;
use App\Integrations\ProviderRegistry;
use App\Models\Order;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

class DistributorWebhookController extends Controller
{
    public function __invoke(Request $request, string $distributor, ProviderRegistry $registry, FulfilmentService $fulfilment): JsonResponse
    {
        try {
            $result = $registry->distributor($distributor)->parseCallback($request);
        } catch (InvalidArgumentException) {
            abort(404);
        }

        if (! $result || ! $result->supplierRef) {
            return response()->json(['success' => false], 403);
        }

        // supplierRef is either the distributor's id or the reference we sent
        // (invoice, or invoice-N on a retry).
        $invoice = preg_replace('/-\d+$/', '', $result->supplierRef);

        $order = Order::where('distributor', $distributor)
            ->where('status', OrderStatus::Processing->value)
            ->where(fn ($q) => $q->where('supplier_ref', $result->supplierRef)->orWhere('invoice', $invoice))
            ->first();

        if ($order && $result->state !== FulfilmentResult::PROCESSING) {
            $fulfilment->apply($order, $result);

            if ($order->status === OrderStatus::Failed) {
                $fulfilment->fulfil($order);
            }
        }

        return response()->json(['success' => true]);
    }
}
