<?php

namespace App\Http\Controllers\Store;

use App\Domain\Ordering\OrderStatus;
use App\Domain\Payment\PaymentService;
use App\Http\Controllers\Controller;
use App\Models\Order;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class OrderController extends Controller
{
    /** The invoice number is the buyer's key to this page — it is long and random. */
    public function show(string $invoice): View
    {
        $order = Order::where('invoice', $invoice)->firstOrFail();
        $pending = $order->status === OrderStatus::Pending;
        $qr = $pending ? ($order->payment_payload['qr_string'] ?? null) : null;
        // A QR picture from the gateway, when it gives no QR text.
        $qrImage = $pending && ! $qr ? ($order->payment_payload['qr_image_url'] ?? null) : null;

        return view('store.order', [
            'order' => $order,
            'qrSvg' => $qr ? (new Writer(new ImageRenderer(new RendererStyle(260, 1), new SvgImageBackEnd)))->writeString($qr) : null,
            'qrImage' => is_string($qrImage) && str_starts_with($qrImage, 'https://') ? $qrImage : null,
        ]);
    }

    public function status(string $invoice, PaymentService $payments): JsonResponse
    {
        $order = Order::where('invoice', $invoice)->firstOrFail();

        // Buyer is staring at the page: ask the gateway now rather than wait for cron.
        if ($order->status === OrderStatus::Pending && $order->updated_at->lt(now()->subSeconds(20))) {
            $order->touch();
            $payments->refresh($order);
            $order->refresh();
        }

        return response()->json(['status' => $order->status->value, 'label' => $order->status->label()]);
    }

    public function track(Request $request): View|RedirectResponse
    {
        $invoice = strtoupper(trim((string) $request->query('invoice', '')));

        if ($invoice === '') {
            return view('store.track', ['notFound' => false]);
        }

        return Order::where('invoice', $invoice)->exists()
            ? redirect()->route('store.order', $invoice)
            : view('store.track', ['notFound' => true]);
    }
}
