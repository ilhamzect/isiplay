<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Catalog\CatalogImporter;
use App\Domain\Catalog\SupplierSelector;
use App\Domain\Ordering\CheckoutException;
use App\Domain\Ordering\CheckoutService;
use App\Domain\Ordering\OrderStatus;
use App\Domain\Pricing\PricingEngine;
use App\Http\Controllers\Controller;
use App\Integrations\ProviderRegistry;
use App\Models\CatalogSyncLog;
use App\Models\Game;
use App\Models\Integration;
use App\Models\PriceRule;
use App\Models\Product;
use App\Models\ProductSupplier;
use App\Support\Redactor;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

/**
 * Etalase: the game catalog as the store owner manages it. Games come from a
 * distributor (pulled by brand name) or are made by hand as a "service"; both
 * live in the same list and differ only by type and by who fulfils them.
 */
class GameController extends Controller
{
    public const MANUAL = 'manual';

    public function __construct(private ProviderRegistry $registry) {}

    // ── Etalase ─────────────────────────────────────────────────────────────

    public function index(): View
    {
        return view('admin.games.index', [
            'games' => Game::withCount('products')->orderBy('sort')->orderBy('name')->get(),
            'types' => Game::TYPES,
        ]);
    }

    /** Star (favourite) and eye (visible) buttons on a game card. */
    public function toggle(Request $request, Game $game): JsonResponse
    {
        $field = $request->validate(['field' => ['required', Rule::in(['is_featured', 'is_active'])]])['field'];
        $game->update([$field => ! $game->{$field}]);

        return response()->json(['value' => $game->{$field}]);
    }

    // ── Add from a distributor ──────────────────────────────────────────────

    public function source(Request $request): View
    {
        $distributors = collect($this->registry->activeKeys(Integration::TYPE_DISTRIBUTOR))
            ->reject(fn (string $key) => $key === self::MANUAL)
            ->mapWithKeys(fn (string $key) => [$key => $this->registry->available(Integration::TYPE_DISTRIBUTOR)[$key]::label()]);

        $selected = $distributors->has($request->query('distributor')) ? $request->query('distributor') : $distributors->keys()->first();
        $brands = [];
        $error = null;

        if ($selected) {
            try {
                $brands = $this->registry->distributor($selected)->games();
                sort($brands, SORT_NATURAL | SORT_FLAG_CASE);
            } catch (Throwable $e) {
                $error = $e->getMessage();
            }
        }

        return view('admin.games.source', [
            'distributors' => $distributors,
            'selected' => $selected,
            'brands' => $brands,
            'error' => $error,
            'types' => Game::TYPES,
            'owned' => Game::pluck('name')->map(fn ($n) => mb_strtolower($n))->all(),
        ]);
    }

    /**
     * Step 1 of pulling games: download the price list of the chosen brands.
     * The rows are written by pullStep(), one batch per request, so a big
     * brand never runs into the PHP time limit.
     */
    public function pull(Request $request, CatalogImporter $importer): JsonResponse
    {
        $data = $request->validate([
            'distributor' => ['required', 'string', Rule::in($this->registry->activeKeys(Integration::TYPE_DISTRIBUTOR))],
            'brands' => ['required', 'array', 'min:1', 'max:30'],
            'brands.*' => ['string', 'max:150'],
            'type' => ['required', Rule::in(array_keys(Game::TYPES))],
        ], ['brands.required' => 'Pilih minimal satu game.']);

        @set_time_limit(120);

        try {
            $run = $importer->begin($data['distributor'], array_values($data['brands']), userId: $request->user()->id, refreshGames: true);
        } catch (Throwable $e) {
            return response()->json(['message' => 'Gagal menarik data dari distributor: '.$e->getMessage()], 502);
        }

        return response()->json(['token' => $run['token'], 'total' => $run['total']]);
    }

    public function pullStep(Request $request, CatalogImporter $importer): JsonResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string', 'size:40'],
            'type' => ['required', Rule::in(array_keys(Game::TYPES))],
        ]);

        @set_time_limit(120);

        try {
            $progress = $importer->step($data['token'], CatalogImporter::BATCH, $request->user()->id);
        } catch (Throwable $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        if ($progress['finished']) {
            // Games made by this run start as "game"; give them the type picked on the form.
            $startedAt = CatalogSyncLog::find($progress['log_id'])?->started_at;
            if ($startedAt && $data['type'] !== 'game') {
                Game::where('created_at', '>=', $startedAt->copy()->subSecond())->where('type', 'game')->update(['type' => $data['type']]);
            }

            $request->session()->flash('ok', "{$progress['created']} item baru, {$progress['updated']} diperbarui. Harga dan stok ikut sinkron otomatis tiap jam.");
        }

        return response()->json($progress + ['redirect' => $progress['finished'] ? route('admin.games.index') : null]);
    }

    // ── Hand-made game (service) ────────────────────────────────────────────

    public function create(): View
    {
        return view('admin.games.form', [
            'game' => new Game(['is_active' => true, 'type' => Game::TYPE_SERVICE, 'input_fields' => []]),
            'types' => Game::TYPES,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $game = new Game(['is_active' => true]);
        $this->save($game, $request);

        return redirect()->route('admin.games.edit', $game)->with('ok', 'Game dibuat. Tambahkan item di bawah.');
    }

    // ── Game details ────────────────────────────────────────────────────────

    public function edit(Game $game, PricingEngine $pricing): View
    {
        $active = $this->registry->activeKeys(Integration::TYPE_DISTRIBUTOR);
        $rules = PriceRule::where('scope', PriceRule::SCOPE_PRODUCT)->whereNull('membership_level_id')
            ->whereIn('scope_id', $game->products()->pluck('id'))->get()->keyBy('scope_id');

        $products = $game->products()->with('suppliers')->orderBy('sort')->orderBy('id')->get()
            // The pricing engine reads the product's game; hand it over instead of one query per row.
            ->map(fn (Product $p) => $this->row($p->setRelation('game', $game), $pricing, $rules->get($p->id), $active));

        return view('admin.games.edit', [
            'game' => $game,
            'types' => Game::TYPES,
            'products' => $products,
            'groups' => $products->pluck('group')->filter()->unique()->values(),
            // A distributor that defines the form (VCGamers) re-applies it on every sync.
            'formLocked' => $this->formFromDistributor($game),
            'sources' => $this->syncSources($game),
        ]);
    }

    /**
     * Distributors this game's items come from, with their last sync.
     *
     * @return Collection<string, array{label: string, active: bool, last: ?Carbon, error: ?string}>
     */
    private function syncSources(Game $game): Collection
    {
        $active = $this->registry->activeKeys(Integration::TYPE_DISTRIBUTOR);

        return $this->suppliersOf($game)->toBase()
            ->selectRaw('distributor, max(last_synced_at) as last')->groupBy('distributor')->orderBy('distributor')->get()
            ->mapWithKeys(function ($row) use ($active) {
                $last = $row->last ? Carbon::parse($row->last) : null;
                $log = CatalogSyncLog::where('distributor', $row->distributor)->where('status', '!=', 'running')->latest('id')->first();

                return [$row->distributor => [
                    'label' => $this->distributorLabel($row->distributor),
                    'active' => in_array($row->distributor, $active, true),
                    'last' => $last,
                    // Only a failure newer than the last good sync still matters.
                    'error' => $log?->status === 'failed' && (! $last || $log->started_at?->gt($last)) ? ($log->error ?: 'Tidak diketahui.') : null,
                ]];
            });
    }

    private function suppliersOf(Game $game): Builder
    {
        return ProductSupplier::whereIn('product_id', $game->products()->select('id'))->where('distributor', '!=', self::MANUAL);
    }

    /**
     * "Re-sync" on a game: download the price lists its items come from. The
     * rows are written by syncStep(), one batch per request, like pull().
     * One distributor being down doesn't stop the others.
     */
    public function sync(Request $request, Game $game, CatalogImporter $importer): JsonResponse
    {
        $active = $this->registry->activeKeys(Integration::TYPE_DISTRIBUTOR);
        $brands = $this->suppliersOf($game)->whereIn('distributor', $active)->get(['distributor', 'meta'])
            ->groupBy('distributor')
            ->map(fn ($rows) => $rows->map(fn (ProductSupplier $s) => $s->meta['game_name'] ?? null)->filter()->unique()->values()->all())
            ->filter();

        if ($brands->isEmpty()) {
            return response()->json(['message' => 'Item game ini tidak berasal dari distributor yang aktif.'], 422);
        }

        @set_time_limit(120);

        $runs = $errors = [];
        foreach ($brands as $distributor => $names) {
            try {
                $run = $importer->begin($distributor, $names, userId: $request->user()->id);
                $runs[] = ['token' => $run['token'], 'total' => $run['total']];
            } catch (Throwable $e) {
                $errors[] = $this->registry->available(Integration::TYPE_DISTRIBUTOR)[$distributor]::label().': '.Redactor::text($e->getMessage());
            }
        }

        return $runs === []
            ? response()->json(['message' => 'Gagal menarik data dari distributor. '.implode(' ', $errors)], 502)
            : response()->json(['runs' => $runs, 'errors' => $errors]);
    }

    public function syncStep(Request $request, Game $game, CatalogImporter $importer): JsonResponse
    {
        $data = $request->validate(['token' => ['required', 'string', 'size:40']]);

        @set_time_limit(120);

        try {
            return response()->json($importer->step($data['token'], CatalogImporter::BATCH, $request->user()->id));
        } catch (Throwable $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    private function formFromDistributor(Game $game): bool
    {
        return $this->suppliersOf($game)->where('meta', 'like', '%"field_map"%')->exists();
    }

    public function update(Request $request, Game $game): RedirectResponse
    {
        if ($this->formFromDistributor($game)) {
            $request->request->remove('fields_present');
        }

        $this->save($game, $request);

        return back()->with('ok', 'Pengaturan disimpan.');
    }

    /**
     * Remove a game with its items. Finished orders keep their own copy of the
     * product name; a game with orders still on their way can't go yet.
     */
    public function destroy(Game $game): RedirectResponse
    {
        $open = $game->orders()->whereIn('status', [OrderStatus::Pending->value, OrderStatus::Paid->value, OrderStatus::Processing->value])->count();
        if ($open > 0) {
            return back()->with('error', "Masih ada {$open} pesanan yang belum selesai untuk game ini. Sembunyikan dulu, hapus setelah pesanannya selesai.");
        }

        $productIds = $game->products()->pluck('id');
        $files = $game->products()->whereNotNull('image')->pluck('image')->push($game->image, $game->banner)->filter()->unique();

        DB::transaction(function () use ($game, $productIds) {
            PriceRule::where('scope', PriceRule::SCOPE_PRODUCT)->whereIn('scope_id', $productIds)->delete();
            PriceRule::where('scope', PriceRule::SCOPE_GAME)->where('scope_id', $game->id)->delete();
            $game->delete(); // items and their suppliers go with it
        });

        // An item icon set in bulk can be shared with another game.
        foreach ($files as $file) {
            if (! Product::where('image', $file)->exists()) {
                Storage::disk('uploads')->delete($file);
            }
        }

        return redirect()->route('admin.games.index')->with('ok', "{$game->name} dihapus beserta {$productIds->count()} item.");
    }

    private function save(Game $game, Request $request): void
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'type' => ['required', Rule::in(array_keys(Game::TYPES))],
            'description' => ['nullable', 'string', 'max:5000'],
            'instructions' => ['nullable', 'string', 'max:5000'],
            'image' => ['nullable', 'image', 'max:2048'],
            'banner' => ['nullable', 'image', 'max:4096'],
            'fields' => ['nullable', 'array', 'max:8'],
            'fields.*.key' => ['required_with:fields', 'string', 'max:40', 'regex:/^[a-z0-9_]+$/'],
            'fields.*.label' => ['required_with:fields', 'string', 'max:60'],
            'fields.*.type' => ['required_with:fields', Rule::in(['text', 'select'])],
            'fields.*.options' => ['nullable', 'string', 'max:500'],
        ], ['fields.*.key.regex' => 'Form Key hanya boleh huruf kecil, angka, dan garis bawah.']);

        $game->fill([
            'name' => $data['name'],
            'slug' => $game->slug ?: $this->uniqueSlug($data['name']),
            'type' => $data['type'],
            'description' => $data['description'] ?? null,
            'instructions' => $data['instructions'] ?? null,
            'nickname_check' => $request->boolean('nickname_check'),
        ]);

        if ($request->has('fields_present')) {
            $game->input_fields = collect($data['fields'] ?? [])->map(fn (array $f) => array_filter([
                'key' => $f['key'],
                'label' => $f['label'],
                'type' => $f['type'],
                'required' => true,
                'options' => $f['type'] === 'select'
                    ? array_values(array_filter(array_map('trim', explode(',', (string) ($f['options'] ?? '')))))
                    : null,
            ], fn ($v) => $v !== null))->values()->all();
        } elseif ($game->input_fields === null) {
            $game->input_fields = config('isiplay.input_presets.default');
        }

        foreach (['image', 'banner'] as $field) {
            if ($request->hasFile($field)) {
                if ($game->{$field}) {
                    Storage::disk('uploads')->delete($game->{$field});
                }
                $game->{$field} = $request->file($field)->store('games', 'uploads');
            }
        }

        $game->save();
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'game';
        $slug = $base;
        $i = 1;
        while (Game::where('slug', $slug)->exists()) {
            $slug = $base.'-'.(++$i);
        }

        return $slug;
    }

    // ── Items ───────────────────────────────────────────────────────────────

    /** "Add Item": a hand-made item, fulfilled by an admin. */
    public function storeProduct(Request $request, Game $game, PricingEngine $pricing): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'cost_price' => ['required', 'numeric', 'min:0'],
        ]);

        $product = $game->products()->create([
            'name' => $data['name'],
            'type' => $game->type === Game::TYPE_SERVICE ? Product::TYPE_SERVICE : Product::TYPE_TOPUP,
            'sku' => 'M-'.strtoupper(Str::random(8)),
            'sort' => (int) $data['cost_price'],
        ]);
        $product->suppliers()->create(['distributor' => self::MANUAL, 'supplier_sku' => $product->sku, 'cost_price' => $data['cost_price']]);

        return response()->json(['row' => $this->row($product->load('suppliers'), $pricing, null, $this->registry->activeKeys(Integration::TYPE_DISTRIBUTOR))]);
    }

    /** Inline edit of one row; only the fields that were sent change. */
    public function updateProduct(Request $request, Product $product, PricingEngine $pricing): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:150'],
            'is_active' => ['sometimes', 'boolean'],
            'discount_price' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'cost_price' => ['sometimes', 'numeric', 'min:0'],
            'price_mode' => ['sometimes', Rule::in(['default', 'fixed', 'percent', 'flat'])],
            'price_value' => ['required_if:price_mode,fixed,percent,flat', 'nullable', 'numeric', 'min:0'],
            'image' => ['sometimes', 'image', 'max:1024'],
        ]);

        $product->fill(array_intersect_key($data, array_flip(['name', 'is_active'])));

        if (array_key_exists('discount_price', $data)) {
            $product->discount_price = (float) $data['discount_price'] > 0 ? $data['discount_price'] : null;
        }

        if ($request->hasFile('image')) {
            if ($product->image) {
                Storage::disk('uploads')->delete($product->image);
            }
            $product->image = $request->file('image')->store('products', 'uploads');
        }

        $product->save();

        if (isset($data['cost_price'])) {
            // Only hand-made items have a cost the admin decides.
            $product->suppliers()->where('distributor', self::MANUAL)->update(['cost_price' => $data['cost_price']]);
        }

        if (isset($data['price_mode'])) {
            $this->applyPriceMode($product, $data['price_mode'], (float) ($data['price_value'] ?? 0));
        }

        $pricing->refresh();

        return response()->json(['row' => $this->row($product->load('suppliers'), $pricing, $this->productRule($product), $this->registry->activeKeys(Integration::TYPE_DISTRIBUTOR))]);
    }

    public function destroyProduct(Product $product): JsonResponse
    {
        abort_unless($product->suppliers()->where('distributor', '!=', self::MANUAL)->doesntExist(), 422, 'Item dari distributor tidak bisa dihapus, sembunyikan saja.');
        abort_if($product->orders()->exists(), 422, 'Item ini sudah pernah dipesan, sembunyikan saja.');

        PriceRule::where('scope', PriceRule::SCOPE_PRODUCT)->where('scope_id', $product->id)->delete();
        $product->delete();

        return response()->json(['ok' => true]);
    }

    /** Bulk actions on the checked rows. */
    public function bulk(Request $request, Game $game, PricingEngine $pricing): JsonResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
            'action' => ['required', Rule::in(['group', 'ungroup', 'price', 'visible', 'image'])],
            'group' => ['required_if:action,group', 'nullable', 'string', 'max:60'],
            'price_mode' => ['required_if:action,price', 'nullable', Rule::in(['default', 'percent', 'flat'])],
            'price_value' => ['nullable', 'numeric', 'min:0'],
            'visible' => ['required_if:action,visible', 'nullable', 'boolean'],
            'image' => ['required_if:action,image', 'nullable', 'image', 'max:1024'],
        ]);

        $products = $game->products()->whereIn('id', $data['ids'])->get();

        match ($data['action']) {
            'group' => $products->each->update(['group_name' => trim($data['group'])]),
            'ungroup' => $products->each->update(['group_name' => null]),
            'visible' => $products->each->update(['is_active' => (bool) $data['visible']]),
            'price' => $products->each(fn (Product $p) => $this->applyPriceMode($p, $data['price_mode'], (float) ($data['price_value'] ?? 0))),
            'image' => $this->bulkImage($products, $request),
        };

        return response()->json(['ok' => true, 'count' => $products->count()]);
    }

    private function bulkImage($products, Request $request): void
    {
        $path = $request->file('image')->store('products', 'uploads');
        // One file shared by the rows: it is only removed when no row uses it any more.
        $products->each->update(['image' => $path]);
    }

    private function applyPriceMode(Product $product, string $mode, float $value): void
    {
        $match = ['scope' => PriceRule::SCOPE_PRODUCT, 'scope_id' => $product->id, 'membership_level_id' => null];

        if ($mode === 'default') {
            PriceRule::where($match)->delete();

            return;
        }

        PriceRule::updateOrCreate($match, ['type' => $mode, 'value' => $value, 'min_profit' => null, 'is_active' => true]);
    }

    private function productRule(Product $product): ?PriceRule
    {
        return PriceRule::where(['scope' => PriceRule::SCOPE_PRODUCT, 'scope_id' => $product->id])->whereNull('membership_level_id')->first();
    }

    private function distributorLabel(string $key): string
    {
        $class = $this->registry->available(Integration::TYPE_DISTRIBUTOR)[$key] ?? null;

        return $class ? $class::label() : $key;
    }

    /** One row of the item list. */
    private function row(Product $p, PricingEngine $pricing, ?PriceRule $rule, array $activeDistributors): array
    {
        // The supplier checkout would use now; when nobody can deliver, the first in line.
        $supplier = app(SupplierSelector::class)->primary($p, $activeDistributors)
            ?? $p->suppliers->sortBy([['priority', 'asc'], ['cost_price', 'asc']])->first(fn ($s) => in_array($s->distributor, $activeDistributors, true)) ?? $p->suppliers->first();
        $cost = (float) ($supplier?->cost_price ?? 0);
        $manual = $p->suppliers->isNotEmpty() && $p->suppliers->every(fn ($s) => $s->distributor === self::MANUAL);

        return [
            'id' => $p->id,
            'sku' => $supplier?->supplier_sku ?? $p->sku,
            'name' => $p->name,
            'image' => $p->image ? upload_url($p->image) : null,
            'group' => $p->group_name,
            'distributor' => $supplier ? $this->distributorLabel($supplier->distributor) : null,
            'others' => $p->suppliers->pluck('distributor')->unique()->reject(fn ($d) => $d === $supplier?->distributor)
                ->map(fn ($d) => $this->distributorLabel($d))->values()->all(),
            'manual' => $manual,
            'cost' => $cost,
            'regular' => $pricing->regularPrice($p, $cost),
            'price' => $pricing->sellPrice($p, $cost),
            'discount' => $p->discount_price !== null ? (float) $p->discount_price : null,
            'mode' => $rule ? $rule->type : 'default',
            'mode_value' => $rule ? (float) $rule->value : null,
            'available' => (bool) ($supplier?->is_available ?? false),
            'visible' => (bool) $p->is_active,
        ];
    }

    // ── POS ─────────────────────────────────────────────────────────────────

    public function pos(Game $game, CheckoutService $checkout): View
    {
        $products = $game->products()->active()->with(['game', 'suppliers'])->orderBy('sort')->orderBy('id')->get()
            ->map(fn (Product $p) => ['product' => $p, 'price' => $checkout->quote($p)])
            ->filter(fn ($row) => $row['price'] !== null)->values();

        return view('admin.games.pos', ['game' => $game, 'products' => $products]);
    }

    public function sell(Request $request, Game $game, CheckoutService $checkout): RedirectResponse
    {
        $data = $request->validate([
            'product_id' => ['required', 'integer'],
            'target' => ['nullable', 'array'],
            'target.*' => ['nullable', 'string', 'max:100'],
            'phone' => ['nullable', 'string', 'regex:/^[0-9+][0-9]{8,15}$/'],
            'password' => ['required', 'current_password:web'],
        ], [
            'product_id.required' => 'Pilih item terlebih dahulu.',
            'password.current_password' => 'Password admin salah.',
            'phone.regex' => 'Nomor WhatsApp tidak valid.',
        ]);

        $product = $game->products()->active()->find($data['product_id']);
        if (! $product) {
            return back()->withInput($request->except('password'))->withErrors(['product_id' => 'Item tidak ditemukan.']);
        }

        try {
            $order = $checkout->placePos($product, $data['target'] ?? [], $request->user(), $data['phone'] ?? null);
        } catch (CheckoutException $e) {
            return back()->withInput($request->except('password'))->withErrors(['product_id' => $e->getMessage()]);
        }

        return redirect()->route('admin.orders.show', $order)->with('ok', 'Pesanan kasir dibuat dan langsung diproses.');
    }

    // ── Change log ──────────────────────────────────────────────────────────

    public function changes(): View
    {
        return view('admin.games.changes', ['logs' => CatalogSyncLog::latest('id')->paginate(20)]);
    }
}
