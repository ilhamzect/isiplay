<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Fulfilment\FulfilmentService;
use App\Domain\Notification\Notifier;
use App\Domain\Ordering\InvalidTransition;
use App\Domain\Ordering\OrderStateMachine;
use App\Domain\Ordering\OrderStatus;
use App\Domain\Payment\PaymentService;
use App\Http\Controllers\Admin\Concerns\SortsTable;
use App\Http\Controllers\Controller;
use App\Models\Order;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class OrderController extends Controller
{
    use SortsTable;

    public function index(Request $request): View
    {
        $orders = Order::query()
            ->when($request->status, fn ($q, $s) => $q->where('status', $s))
            ->when($request->q, fn ($q, $term) => $q->where(fn ($w) => $w
                ->where('invoice', 'like', "%{$term}%")
                ->orWhere('contact_phone', 'like', "%{$term}%")
                ->orWhere('contact_email', 'like', "%{$term}%")
                ->orWhere('product_name', 'like', "%{$term}%")))
            ->tap(fn ($q) => $this->sortTable($q, $request, [
                'invoice' => 'invoice', 'product' => 'product_name', 'gateway' => 'payment_gateway',
                'status' => 'status', 'total' => 'total', 'time' => 'created_at',
            ], 'time'))
            ->paginate(30)->withQueryString();

        return view('admin.orders.index', ['orders' => $orders, 'statuses' => OrderStatus::cases()]);
    }

    public function show(Order $order): View
    {
        return view('admin.orders.show', ['order' => $order->load(['customer', 'logs'])]);
    }

    public function action(Request $request, Order $order, string $action, PaymentService $payments, FulfilmentService $fulfilment, OrderStateMachine $states): RedirectResponse
    {
        $userId = $request->user()->id;

        try {
            $message = match ($action) {
                'paid' => $payments->markPaid($order, 'Ditandai lunas oleh admin.', userId: $userId)
                    ? 'Order ditandai lunas dan dikirim ke distributor.' : 'Order sudah lunas.',
                'retry' => $this->retry($order, $fulfilment),
                'complete' => $this->complete($order, $request, $fulfilment, $userId),
                'refund' => $fulfilment->refund($order, $userId, 'Refund ke saldo oleh admin.')
                    ? 'Dana dikembalikan ke saldo pelanggan.' : 'Tidak bisa refund otomatis: order tanpa akun pelanggan atau bukan pembelian game. Kembalikan dana secara manual lalu tandai.',
                'refunded' => $fulfilment->markRefunded($order, $userId)
                    ? 'Order ditandai sudah direfund.' : 'Order sudah berstatus refund.',
                'cancel' => $states->transition($order, OrderStatus::Cancelled, 'Dibatalkan admin.', userId: $userId)
                    ? 'Order dibatalkan.' : 'Order sudah dibatalkan.',
                'resend' => $this->resend($order, $userId),
                'refetch' => $this->refetch($order, $payments, $fulfilment),
                'fail' => $states->transition($order, OrderStatus::Failed, 'Ditandai gagal oleh admin.', userId: $userId)
                    ? 'Order ditandai gagal.' : 'Order sudah gagal.',
                default => abort(404),
            };
        } catch (InvalidTransition $e) {
            return back()->with('error', 'Aksi tidak berlaku untuk status order saat ini.');
        }

        return back()->with('ok', $message);
    }

    private function resend(Order $order, int $userId): string
    {
        $sent = app(Notifier::class)->resend($order, $userId);

        return match (true) {
            $sent === null => 'Tidak ada pesan untuk status ini, atau templatenya dimatikan di Notifikasi.',
            $sent === [] => 'Invoice tidak terkirim: belum ada channel notifikasi aktif, kontak pembeli kosong, atau pengiriman gagal (lihat log).',
            default => 'Invoice dikirim ulang lewat '.implode(', ', $sent).'.',
        };
    }

    /** Ask the gateway (pending) or distributor (processing) for the latest status now. */
    private function refetch(Order $order, PaymentService $payments, FulfilmentService $fulfilment): string
    {
        if (! $order->canRefetch()) {
            throw InvalidTransition::make($order->invoice, $order->status, $order->status);
        }

        $before = $order->status;
        $before === OrderStatus::Pending ? $payments->refresh($order) : $fulfilment->refresh($order);
        $now = $order->fresh()->status;

        return $now === $before
            ? 'Status dicek ulang: masih '.$now->label().'.'
            : 'Status diperbarui: '.$before->label().' → '.$now->label().'.';
    }

    private function retry(Order $order, FulfilmentService $fulfilment): string
    {
        if ($order->status !== OrderStatus::Failed && $order->status !== OrderStatus::Paid) {
            throw InvalidTransition::make($order->invoice, $order->status, OrderStatus::Processing);
        }

        // Admin retry may reuse distributors that failed earlier.
        $order->forceFill(['tried_distributors' => []])->save();
        $fulfilment->fulfil($order);

        return 'Order dikirim ulang. Status sekarang: '.$order->fresh()->status->label().'.';
    }

    private function complete(Order $order, Request $request, FulfilmentService $fulfilment, int $userId): string
    {
        $fulfilment->completeManually($order, $request->input('serial_number'), $userId);

        return 'Order ditandai berhasil.';
    }
}
