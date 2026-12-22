<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Ordering\OrderStatus;
use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Game;
use App\Models\Order;
use App\Support\Onboarding;
use App\Support\Settings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/** Store performance: sales, profit, trend and what sells, for a chosen period. */
class DashboardController extends Controller
{
    private const RANGES = ['today' => 'Hari ini', '7d' => '7 hari', '30d' => '30 hari', '90d' => '90 hari'];

    /** Sales = what the buyer paid for the product, without the payment fee. */
    private const SALES = 'price * quantity - discount';

    private const PROFIT = 'price * quantity - discount - cost_price * quantity';

    public function __invoke(Request $request): View
    {
        $range = array_key_exists($request->query('range'), self::RANGES) ? $request->query('range') : '7d';
        $days = ['today' => 1, '7d' => 7, '30d' => 30, '90d' => 90][$range];

        $to = now()->endOfDay();
        $from = now()->subDays($days - 1)->startOfDay();
        $previousFrom = $from->copy()->subDays($days);
        $previousTo = $from->copy()->subSecond();

        $now = $this->totals($from, $to);
        $before = $this->totals($previousFrom, $previousTo);

        $placed = Order::where('type', Order::TYPE_PURCHASE)->whereBetween('created_at', [$from, $to]);
        $byStatus = (clone $placed)->selectRaw('status, count(*) as c')->groupBy('status')->pluck('c', 'status');
        $settled = $byStatus->only(['success', 'failed', 'refunded'])->sum();

        return view('admin.dashboard', [
            'ranges' => self::RANGES,
            'range' => $range,
            'totals' => $now,
            'failedCount' => (int) ($byStatus['failed'] ?? 0),
            'placedCount' => (int) $byStatus->sum(),
            'cards' => [
                ['label' => 'Omzet', 'value' => rupiah($now['sales']), 'change' => $this->change($now['sales'], $before['sales'])],
                ['label' => 'Profit', 'value' => rupiah($now['profit']), 'change' => $this->change($now['profit'], $before['profit'])],
                ['label' => 'Pesanan sukses', 'value' => number_format($now['orders'], 0, ',', '.'), 'change' => $this->change($now['orders'], $before['orders'])],
                ['label' => 'Rata-rata per pesanan', 'value' => rupiah($now['orders'] ? $now['sales'] / $now['orders'] : 0), 'change' => $this->change(
                    $now['orders'] ? $now['sales'] / $now['orders'] : 0, $before['orders'] ? $before['sales'] / $before['orders'] : 0,
                )],
            ],
            'margin' => $now['sales'] > 0 ? $now['profit'] / $now['sales'] * 100 : null,
            'successRate' => $settled > 0 ? ($byStatus['success'] ?? 0) / $settled * 100 : null,
            'byStatus' => $byStatus,
            'newCustomers' => Customer::whereBetween('created_at', [$from, $to])->count(),
            'trend' => $this->trend(max($days, 7)),
            'topGames' => $this->top('game_id', $from, $to),
            'topProducts' => $this->top('product_id', $from, $to),
            'payments' => $this->success($from, $to)
                ->selectRaw('payment_gateway, payment_channel, count(*) as orders, sum('.self::SALES.') as sales')
                ->groupBy('payment_gateway', 'payment_channel')->orderByDesc('sales')->limit(6)->get(),
            'attention' => [
                'paid' => Order::where('status', OrderStatus::Paid->value)->count(),
                'processing' => Order::where('status', OrderStatus::Processing->value)->where('updated_at', '<', now()->subMinutes(30))->count(),
                'failed' => Order::where('status', OrderStatus::Failed->value)->count(),
            ],
            'latestOrders' => Order::latest('id')->limit(8)->get(),
            'onboarding' => $request->user()->role === 'staff' ? null : app(Onboarding::class)->pending(),
        ]);
    }

    private function success(Carbon $from, Carbon $to): Builder
    {
        return Order::where('type', Order::TYPE_PURCHASE)->where('status', OrderStatus::Success->value)->whereBetween('created_at', [$from, $to]);
    }

    /** @return array{sales: float, profit: float, orders: int} */
    private function totals(Carbon $from, Carbon $to): array
    {
        $row = $this->success($from, $to)
            ->selectRaw('count(*) as orders, coalesce(sum('.self::SALES.'), 0) as sales, coalesce(sum('.self::PROFIT.'), 0) as profit')
            ->toBase()->first();

        return ['sales' => (float) $row->sales, 'profit' => (float) $row->profit, 'orders' => (int) $row->orders];
    }

    /** Percent change against the period before; null when there is nothing to compare with. */
    private function change(float $now, float $before): ?float
    {
        return $before > 0 ? ($now - $before) / $before * 100 : null;
    }

    /** Sales and profit per day, oldest first, with empty days filled in. */
    private function trend(int $days): array
    {
        $from = now()->subDays($days - 1)->startOfDay();
        $rows = $this->success($from, now()->endOfDay())
            ->selectRaw('date(created_at) as day, sum('.self::SALES.') as sales, sum('.self::PROFIT.') as profit, count(*) as orders')
            ->groupBy('day')->toBase()->get()->keyBy('day');

        $trend = [];
        for ($d = $from->copy(); $d->lte(now()); $d->addDay()) {
            $row = $rows->get($d->toDateString());
            $trend[] = [
                'label' => $d->format('d/m'),
                'sales' => (float) ($row->sales ?? 0),
                'profit' => (float) ($row->profit ?? 0),
                'orders' => (int) ($row->orders ?? 0),
            ];
        }

        return $trend;
    }

    /** Best sellers by sales, grouped by game or by item. */
    private function top(string $column, Carbon $from, Carbon $to)
    {
        $name = $column === 'game_id' ? null : 'product_name';

        $rows = $this->success($from, $to)->whereNotNull($column)
            ->selectRaw($column.' as id, '.($name ? 'max(product_name) as name, ' : '').'count(*) as orders, sum('.self::SALES.') as sales, sum('.self::PROFIT.') as profit')
            ->groupBy($column)->orderByDesc('sales')->limit(5)->toBase()->get();

        if ($column === 'game_id') {
            $games = Game::whereIn('id', $rows->pluck('id'))->pluck('name', 'id');
            $rows->each(fn ($r) => $r->name = $games[$r->id] ?? 'Game dihapus');
        }

        return $rows;
    }

    /** "Sembunyikan" on the getting-started checklist. */
    public function hideOnboarding(Settings $settings): RedirectResponse
    {
        $settings->set(Onboarding::HIDDEN, true);

        return back()->with('ok', 'Panduan disembunyikan.');
    }
}
