<?php

namespace App\Http\Controllers\Store;

use App\Domain\Catalog\SupplierSelector;
use App\Domain\Ordering\CheckoutException;
use App\Domain\Ordering\CheckoutService;
use App\Domain\Payment\PaymentOptions;
use App\Http\Controllers\Controller;
use App\Integrations\ProviderRegistry;
use App\Models\Game;
use App\Models\Integration;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Throwable;

class GameController extends Controller
{
    /** Order of the payment groups on the game page, with the legacy theme's headings. */
    private const PAYMENT_GROUPS = [
        'wallet' => 'Rekomendasi',
        'qris' => 'Rekomendasi',
        'va' => 'Virtual Account',
        'ewallet' => 'E-Wallet',
        'retail' => 'Outlet',
        'manual' => 'Bank Transfer',
    ];

    public function show(Game $game, CheckoutService $checkout, PaymentOptions $options): View
    {
        abort_unless($game->is_active, 404);

        $customer = auth('customer')->user();

        $products = $game->products()->active()->with(['game', 'suppliers'])->orderBy('sort')->orderBy('id')->get()
            ->map(function (Product $p) use ($checkout, $customer) {
                $quote = $checkout->quoteDetail($p, $customer);

                return $quote ? ['product' => $p] + $quote : null;
            })
            ->filter()->values();

        $payments = collect($options->for(0, $customer))
            ->groupBy(fn ($o) => self::PAYMENT_GROUPS[$o->channel->group] ?? 'Lainnya')
            ->sortBy(fn ($group, $label) => array_search($label, array_values(array_unique(self::PAYMENT_GROUPS)), true));

        return view('store.game', [
            'game' => $game,
            'products' => $products,
            // Items without a group come last, under no heading.
            'groups' => $products->pluck('product.group_name')->filter()->unique()->values(),
            // Amount filters (min/max) are applied client-side per selected product.
            'payments' => $payments,
            'customer' => $customer,
        ]);
    }

    public function checkout(Request $request, Game $game, CheckoutService $checkout): RedirectResponse
    {
        $data = $request->validate([
            'product_id' => ['required', 'integer'],
            'payment' => ['required', 'string', 'max:80'],
            'target' => ['required', 'array'],
            'target.*' => ['nullable', 'string', 'max:100'],
            'phone' => ['required', 'string', 'regex:/^[0-9+][0-9]{8,15}$/'],
            'email' => ['nullable', 'email', 'max:150'],
        ], ['phone.regex' => 'Nomor WhatsApp tidak valid.']);

        $product = $game->products()->active()->find($data['product_id']);
        if (! $product) {
            return back()->withInput()->withErrors(['product_id' => 'Pilih nominal terlebih dahulu.']);
        }

        try {
            $order = $checkout->place($product, $data['target'], $data['payment'], auth('customer')->user(), $data['phone'], $data['email'] ?? null);
        } catch (CheckoutException $e) {
            return back()->withInput()->withErrors(['checkout' => $e->getMessage()]);
        }

        return redirect()->route('store.order', $order->invoice);
    }

    public function nickname(Request $request, Game $game, ProviderRegistry $registry, SupplierSelector $suppliers): JsonResponse
    {
        if (! $game->nickname_check) {
            return response()->json(['nickname' => null]);
        }

        $product = $game->products()->active()->with('suppliers')->find($request->integer('product_id'))
            ?? $game->products()->active()->with('suppliers')->first();
        $supplier = $product ? $suppliers->primary($product, $registry->activeKeys(Integration::TYPE_DISTRIBUTOR)) : null;

        if (! $supplier) {
            return response()->json(['nickname' => null]);
        }

        $target = collect((array) $request->input('target', []))
            ->only(array_column($game->input_fields ?? [], 'key'))
            ->map(fn ($v) => mb_substr(trim((string) $v), 0, 100))->all();

        try {
            $nickname = $registry->distributor($supplier->distributor)->checkNickname($supplier->supplier_sku, $target, $supplier->meta ?? []);
        } catch (Throwable) {
            $nickname = null;
        }

        return response()->json(['nickname' => $nickname]);
    }
}
