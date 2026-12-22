<?php

namespace App\Domain\Catalog;

use App\Integrations\Distributor\SupplierProduct;
use App\Integrations\ProviderRegistry;
use App\Models\CatalogSyncLog;
use App\Models\Game;
use App\Models\GameCategory;
use App\Models\Product;
use App\Models\ProductSupplier;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Pulls a distributor's price list into games / products / product_suppliers.
 *
 * - A supplier row is identified by (distributor, supplier_sku).
 * - A new SKU attaches to an existing product of the same game with the same
 *   name (so a second distributor becomes a fallback supplier), otherwise it
 *   creates the product.
 * - SKUs that disappeared from the price list are marked unavailable, never
 *   deleted (orders reference them).
 *
 * The work is split so a web request never has to do all of it: begin()
 * downloads the price list once and parks it in the cache, step() writes the
 * next batch, and the last step closes the run. import() runs the same steps
 * back to back for the scheduler and the queue.
 */
class CatalogImporter
{
    public const BATCH = 25;

    private const TTL_MINUTES = 30;

    public function __construct(private ProviderRegistry $registry) {}

    /**
     * @param  list<string>|null  $games  distributor game names to import; null = all
     * @param  bool  $createNew  false = only refresh cost/availability of known SKUs
     */
    public function import(string $distributor, ?array $games = null, bool $createNew = true): CatalogSyncLog
    {
        try {
            $run = $this->begin($distributor, $games, $createNew);
        } catch (Throwable $e) {
            return CatalogSyncLog::create([
                'distributor' => $distributor, 'status' => 'failed', 'error' => $e->getMessage(),
                'started_at' => now(), 'finished_at' => now(),
            ]);
        }

        do {
            $progress = $this->step($run['token'], 200);
        } while (! $progress['finished']);

        return CatalogSyncLog::findOrFail($run['log_id']);
    }

    /** Refresh prices for the games already imported from this distributor. */
    public function sync(string $distributor): CatalogSyncLog
    {
        $games = ProductSupplier::where('distributor', $distributor)->get()
            ->map(fn (ProductSupplier $s) => $s->meta['game_name'] ?? null)
            ->filter()->unique()->values()->all();

        return $this->import($distributor, $games ?: null, createNew: $games !== []);
    }

    /**
     * Download the price list and open a run.
     *
     * @param  list<string>|null  $games
     * @param  bool  $refreshGames  an admin asked for these games: also re-read the account check
     *                              flag and a missing poster of games that already exist
     * @return array{token: string, log_id: int, total: int}
     *
     * @throws Throwable when the distributor can't be reached; nothing is logged as running then
     */
    public function begin(string $distributor, ?array $games = null, bool $createNew = true, ?int $userId = null, bool $refreshGames = false): array
    {
        $items = [];
        foreach ($this->registry->distributor($distributor)->catalog($games) as $item) {
            $items[$item->sku] = $this->pack($item); // a SKU listed twice counts once
        }

        // A run whose browser tab was closed never reaches its last step.
        CatalogSyncLog::where('distributor', $distributor)->where('status', 'running')
            ->where('started_at', '<', now()->subMinutes(self::TTL_MINUTES))
            ->update(['status' => 'failed', 'error' => 'Tidak selesai.', 'finished_at' => now()]);

        $log = CatalogSyncLog::create(['distributor' => $distributor, 'status' => 'running', 'started_at' => now()]);
        $token = Str::random(40);

        $this->put($token, [
            'distributor' => $distributor,
            'games' => $games,
            'create_new' => $createNew,
            'refresh_games' => $refreshGames,
            'games_seen' => [],
            'user_id' => $userId,
            'log_id' => $log->id,
            'items' => array_values($items),
            'offset' => 0,
            'created' => 0,
            'updated' => 0,
            'changes' => [],
        ]);

        return ['token' => $token, 'log_id' => $log->id, 'total' => count($items)];
    }

    /**
     * Write the next batch of a run opened by begin().
     *
     * @return array{done: int, total: int, created: int, updated: int, disabled: int, finished: bool, log_id: int}
     */
    public function step(string $token, int $size = self::BATCH, ?int $userId = null): array
    {
        $state = Cache::get($this->key($token));

        if (! is_array($state) || ($state['user_id'] !== null && $state['user_id'] !== $userId)) {
            throw new RuntimeException('Sesi import tidak ditemukan atau sudah kedaluwarsa. Ulangi dari awal.');
        }

        $log = CatalogSyncLog::findOrFail($state['log_id']);
        $total = count($state['items']);
        $batch = array_slice($state['items'], $state['offset'], max(1, $size));

        try {
            DB::transaction(function () use (&$state, $batch) {
                $this->write($state, $batch);
            });
        } catch (Throwable $e) {
            $log->update(['status' => 'failed', 'error' => $e->getMessage(), 'finished_at' => now()]);
            Cache::forget($this->key($token));

            throw $e;
        }

        $state['offset'] += count($batch);
        $finished = $state['offset'] >= $total;
        $disabled = 0;

        if ($finished) {
            $disabled = $this->disableMissing($state['distributor'], array_column($state['items'], 'sku'), $state['games']);

            $log->update([
                'status' => 'success',
                'created_count' => $state['created'],
                'updated_count' => $state['updated'],
                'disabled_count' => $disabled,
                'changes' => array_slice($state['changes'], 0, 500),
                'finished_at' => now(),
            ]);
            Cache::forget($this->key($token));
        } else {
            $this->put($token, $state);
        }

        return [
            'done' => $state['offset'], 'total' => $total,
            'created' => $state['created'], 'updated' => $state['updated'], 'disabled' => $disabled,
            'finished' => $finished, 'log_id' => $log->id,
        ];
    }

    /** @param  list<array<string, mixed>>  $batch */
    private function write(array &$state, array $batch): void
    {
        $distributor = $state['distributor'];
        $existing = ProductSupplier::where('distributor', $distributor)
            ->whereIn('supplier_sku', array_column($batch, 'sku'))->get()->keyBy('supplier_sku');

        /** @var array<string, Game> $games */
        $games = [];
        /** @var array<int, Collection<int, Product>> $products products of a game, loaded once per batch */
        $products = [];

        foreach ($batch as $row) {
            $item = $this->unpack($row);
            $supplier = $existing->get($item->sku);

            if ($supplier) {
                $games[$item->gameName] ??= $this->gameFor($item, $state, create: false);

                $oldCost = (float) $supplier->cost_price;
                $wasAvailable = (bool) $supplier->is_available;

                $supplier->fill([
                    'cost_price' => $item->cost,
                    'is_available' => $item->available,
                    'meta' => $this->meta($item),
                    'last_synced_at' => now(),
                ])->save();

                if ($oldCost !== $item->cost || $wasAvailable !== $item->available) {
                    $state['updated']++;
                    $state['changes'][] = [
                        'sku' => $item->sku, 'name' => $item->name,
                        'cost' => [$oldCost, $item->cost],
                        'available' => [$wasAvailable, $item->available],
                    ];
                }

                continue;
            }

            if (! $state['create_new']) {
                continue;
            }

            $game = $games[$item->gameName] ??= $this->gameFor($item, $state);
            $products[$game->id] ??= $game->products()->with('suppliers')->get();

            $product = $this->productFor($item, $distributor, $game, $products[$game->id]);
            $created = $product->suppliers()->create([
                'distributor' => $distributor,
                'supplier_sku' => $item->sku,
                'cost_price' => $item->cost,
                'is_available' => $item->available,
                'priority' => $product->suppliers->count(),
                'meta' => $this->meta($item),
                'last_synced_at' => now(),
            ]);
            $product->suppliers->push($created);
            $state['created']++;
        }
    }

    private function meta(SupplierProduct $item): array
    {
        return $item->meta + ['game_name' => $item->gameName, 'name' => $item->name];
    }

    /** @param  Collection<int, Product>  $products  products of $game with suppliers loaded; a new product is appended */
    private function productFor(SupplierProduct $item, string $distributor, Game $game, Collection $products): Product
    {
        $normalized = $this->normalize($item->name);

        $match = $products->first(
            fn (Product $p) => $this->normalize($p->name) === $normalized
                && ! $p->suppliers->contains('distributor', $distributor)
        );

        if ($match) {
            return $match;
        }

        $product = $game->products()->create([
            'name' => $item->name,
            'sku' => $this->uniqueSku($distributor, $item->sku),
            'type' => Product::TYPE_TOPUP,
            'sla_minutes' => $item->slaMinutes,
            'sort' => (int) round($item->cost), // cheapest first until the admin reorders
        ]);
        $product->setRelation('suppliers', new \Illuminate\Database\Eloquent\Collection);
        $products->push($product);

        return $product;
    }

    /**
     * The game a price-list row belongs to. The distributor's form is the
     * truth for its games, so it is re-applied once per run; the account
     * check flag and the poster only when the game is new or the admin asked.
     */
    private function gameFor(SupplierProduct $item, array &$state, bool $create = true): ?Game
    {
        $slug = Str::slug($item->gameName);
        $game = Game::where('slug', $slug)->first();
        $new = $game === null;

        if ($new) {
            if (! $create) {
                return null;
            }

            $game = Game::create([
                'slug' => $slug,
                'name' => $item->gameName,
                'type' => $item->voucher ? 'voucher' : 'game',
                'game_category_id' => $this->defaultCategory()->id,
                'input_fields' => $item->inputFields ?? $this->presetFields($slug),
                'nickname_check' => (bool) $item->nicknameCheck,
            ]);
        }

        if (in_array($slug, $state['games_seen'], true)) {
            return $game;
        }
        $state['games_seen'][] = $slug;

        if (! $new && $item->inputFields !== null && $game->input_fields != $item->inputFields) {
            $game->input_fields = $item->inputFields;
        }
        if (! $new && $state['refresh_games'] && $item->nicknameCheck !== null) {
            $game->nickname_check = $item->nicknameCheck;
        }
        if (($new || $state['refresh_games']) && ! $game->image && $item->gameImage) {
            $game->image = $this->poster($item->gameImage);
        }
        if ($game->isDirty()) {
            $game->save();
        }

        return $game;
    }

    /** Copy a poster to the uploads disk; any problem just leaves the game without one. */
    private function poster(string $url): ?string
    {
        if (! preg_match('#^https://#i', $url)) {
            return null;
        }

        try {
            $response = Http::timeout(8)->get($url);
            $body = $response->successful() ? $response->body() : '';
            $info = $body !== '' && strlen($body) <= 3 * 1024 * 1024 ? @getimagesizefromstring($body) : false;
            $extension = $info ? ([IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'][$info[2]] ?? null) : null;

            if (! $extension) {
                return null;
            }

            $path = 'games/'.Str::random(40).'.'.$extension;
            Storage::disk('uploads')->put($path, $body);

            return $path;
        } catch (Throwable) {
            return null;
        }
    }

    private function presetFields(string $slug): array
    {
        $preset = config("isiplay.game_presets.$slug", 'default');

        return config("isiplay.input_presets.$preset");
    }

    private ?GameCategory $category = null;

    private function defaultCategory(): GameCategory
    {
        return $this->category ??= GameCategory::firstOrCreate(['slug' => 'top-up-game'], ['name' => 'Top Up Game']);
    }

    private function normalize(string $name): string
    {
        return preg_replace('/\s+/', ' ', mb_strtolower(trim($name)));
    }

    private function uniqueSku(string $distributor, string $sku): string
    {
        $base = Str::limit(strtoupper($distributor).'-'.$sku, 52, '');
        $candidate = $base;
        $i = 1;

        while (Product::where('sku', $candidate)->exists()) {
            $candidate = $base.'-'.(++$i);
        }

        return $candidate;
    }

    /**
     * @param  list<string>  $seen  SKUs present in the price list
     * @param  list<string>|null  $games
     */
    private function disableMissing(string $distributor, array $seen, ?array $games): int
    {
        $seen = array_flip($seen);
        $disabled = 0;

        foreach (ProductSupplier::where('distributor', $distributor)->where('is_available', true)->get() as $supplier) {
            if (isset($seen[$supplier->supplier_sku])) {
                continue;
            }
            // With a game filter, SKUs of other games weren't in the response at all.
            if ($games !== null && ! in_array($supplier->meta['game_name'] ?? null, $games, true)) {
                continue;
            }

            $supplier->update(['is_available' => false, 'last_synced_at' => now()]);
            $disabled++;
        }

        return $disabled;
    }

    private function key(string $token): string
    {
        return 'catalog-import:'.$token;
    }

    private function put(string $token, array $state): void
    {
        Cache::put($this->key($token), $state, now()->addMinutes(self::TTL_MINUTES));
    }

    /** @return array<string, mixed> */
    private function pack(SupplierProduct $item): array
    {
        return [
            'sku' => $item->sku, 'name' => $item->name, 'gameName' => $item->gameName, 'cost' => $item->cost,
            'available' => $item->available, 'gameCode' => $item->gameCode, 'meta' => $item->meta,
            'inputFields' => $item->inputFields, 'slaMinutes' => $item->slaMinutes,
            'nicknameCheck' => $item->nicknameCheck, 'voucher' => $item->voucher, 'gameImage' => $item->gameImage,
        ];
    }

    /** @param  array<string, mixed>  $row */
    private function unpack(array $row): SupplierProduct
    {
        return new SupplierProduct(
            sku: $row['sku'], name: $row['name'], gameName: $row['gameName'], cost: (float) $row['cost'],
            available: (bool) $row['available'], gameCode: $row['gameCode'], meta: $row['meta'],
            inputFields: $row['inputFields'], slaMinutes: $row['slaMinutes'],
            nicknameCheck: $row['nicknameCheck'], voucher: $row['voucher'], gameImage: $row['gameImage'],
        );
    }
}
