<?php

namespace App\Support;

use App\Models\Game;
use App\Support\Addons\Hooks;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The homepage as an ordered list of sections (setting `home.sections`),
 * edited in Admin → Tampilan → Beranda. Every section is plain data
 * (`id`, `type`, `enabled` + its fields) rendered by
 * `resources/views/store/home/{type}.blade.php` — no HTML is ever stored.
 */
class HomeSections
{
    public const SETTING = 'home.sections';

    public const MAX_SECTIONS = 30;

    public const MAX_FAQ = 30;

    /**
     * label, icon (Lucide), single (at most one on the page), field defaults.
     */
    public const TYPES = [
        'favourites' => ['label' => 'Game Favorit', 'icon' => 'star', 'single' => true,
            'help' => 'Game yang ditandai favorit di Etalase.',
            'fields' => ['title' => 'FAVOURITE']],
        'trending' => ['label' => 'Trending', 'icon' => 'flame', 'single' => true,
            'help' => 'Game terlaris 30 hari terakhir.',
            'fields' => ['title' => 'TRENDING', 'subtitle' => 'Berikut adalah beberapa produk yang paling populer saat ini.', 'limit' => 8]],
        'games' => ['label' => 'Semua Game', 'icon' => 'gamepad-2', 'single' => true,
            'help' => 'Seluruh katalog, dengan tombol filter per jenis dan "Show More".',
            'fields' => ['title' => 'ALL ITEM', 'filter' => true, 'per_page' => 12]],
        'game_grid' => ['label' => 'Grid Game per Jenis', 'icon' => 'layout-grid', 'single' => false,
            'help' => 'Game dari satu jenis saja, mis. hanya Voucher.',
            'fields' => ['title' => 'VOUCHER', 'game_type' => 'voucher', 'limit' => 12]],
        'posts' => ['label' => 'Artikel Terbaru', 'icon' => 'newspaper', 'single' => true,
            'help' => 'Artikel terbit terbaru.',
            'fields' => ['title' => 'Artikel Terbaru & Berita Game', 'subtitle' => 'Tetap terhubung dengan dunia game! Jelajahi panduan lengkap untuk meningkatkan pengalaman bermain, serta berita terbaru tentang promo, update top-up, dan komunitas gamer.', 'limit' => 3]],
        'banner' => ['label' => 'Banner Gambar', 'icon' => 'image', 'single' => false,
            'help' => 'Satu gambar lebar, boleh diberi link.',
            'fields' => ['image' => null, 'url' => null, 'alt' => null]],
        'text' => ['label' => 'Teks', 'icon' => 'type', 'single' => false,
            'help' => 'Judul dan paragraf (Markdown: **tebal**, *miring*, [link](https://…), daftar).',
            'fields' => ['title' => null, 'body' => null, 'align' => 'left']],
        'faq' => ['label' => 'FAQ', 'icon' => 'circle-help', 'single' => false,
            'help' => 'Daftar tanya-jawab yang bisa dibuka-tutup.',
            'fields' => ['title' => 'Pertanyaan Umum', 'items' => []]],
    ];

    public function __construct(private Settings $settings) {}

    /** Built-in section types plus the ones add-ons registered. */
    public static function types(): array
    {
        return self::TYPES + Hooks::sections();
    }

    /** Blade view that renders a section type. */
    public static function view(string $type): string
    {
        return isset(self::TYPES[$type]) ? 'store.home.'.$type : (string) (Hooks::sections()[$type]['view'] ?? 'store.home.text');
    }

    /** The page as the store shows it: defaults until the owner saves a layout. @return list<array<string, mixed>> */
    public function all(): array
    {
        $saved = $this->settings->get(self::SETTING);

        if (! is_array($saved)) {
            return self::defaults();
        }

        return array_values(array_filter(array_map(self::clean(...), $saved)));
    }

    /** What a fresh install shows — the same page as before sections existed. @return list<array<string, mixed>> */
    public static function defaults(): array
    {
        return array_map(fn (string $type) => self::make($type), ['favourites', 'trending', 'games', 'posts']);
    }

    /** @return array<string, mixed> */
    public static function make(string $type, ?string $id = null): array
    {
        return ['id' => $id ?? self::newId(), 'type' => $type, 'enabled' => true] + self::types()[$type]['fields'];
    }

    public static function newId(): string
    {
        return 's'.Str::lower(Str::random(8));
    }

    /**
     * Turn the submitted form into the stored list: validate every field,
     * store new banner images, delete the ones no longer used.
     *
     * @return list<array<string, mixed>>
     *
     * @throws ValidationException
     */
    public function fromRequest(Request $request): array
    {
        $input = $request->input('sections', []);
        if (! is_array($input) || count($input) > self::MAX_SECTIONS) {
            throw ValidationException::withMessages(['sections' => 'Maksimal '.self::MAX_SECTIONS.' section.']);
        }

        $request->validate([
            'sections.*.type' => ['required', 'string', 'in:'.implode(',', array_keys(self::types()))],
            'sections.*.title' => ['nullable', 'string', 'max:120'],
            'sections.*.subtitle' => ['nullable', 'string', 'max:300'],
            'sections.*.limit' => ['nullable', 'integer', 'min:1', 'max:48'],
            'sections.*.per_page' => ['nullable', 'integer', 'min:4', 'max:48'],
            'sections.*.game_type' => ['nullable', 'string', 'in:'.implode(',', array_keys(Game::TYPES))],
            'sections.*.url' => ['nullable', 'string', 'max:300', 'regex:#^(https?://|/)#'],
            'sections.*.alt' => ['nullable', 'string', 'max:150'],
            'sections.*.image_file' => ['nullable', 'image', 'max:4096'],
            'sections.*.body' => ['nullable', 'string', 'max:10000'],
            'sections.*.align' => ['nullable', 'in:left,center'],
            'sections.*.items' => ['nullable', 'array', 'max:'.self::MAX_FAQ],
            'sections.*.items.*.q' => ['nullable', 'string', 'max:200'],
            'sections.*.items.*.a' => ['nullable', 'string', 'max:2000'],
        ], [
            'sections.*.url.regex' => 'Link harus diawali http://, https://, atau /.',
            'sections.*.image_file.image' => 'Banner harus berupa gambar.',
            'sections.*.image_file.max' => 'Gambar banner maksimal 4 MB.',
        ]);

        $oldImages = $this->images($this->all());
        $sections = [];
        $seen = [];

        foreach ($input as $id => $row) {
            $type = $row['type'];
            if (self::types()[$type]['single'] && isset($seen[$type])) {
                continue; // a single-use section submitted twice keeps its first copy
            }
            $seen[$type] = true;

            $section = self::make($type, preg_match('/^s[a-z0-9]{8}$/', (string) $id) ? (string) $id : null);
            $section['enabled'] = ! empty($row['enabled']);

            foreach (array_keys(self::types()[$type]['fields']) as $field) {
                $section[$field] = match ($field) {
                    'limit', 'per_page' => (int) ($row[$field] ?? $section[$field]),
                    'filter' => ! empty($row['filter']),
                    'items' => $this->faqItems($row['items'] ?? []),
                    'image' => $request->hasFile("sections.{$id}.image_file")
                        ? $request->file("sections.{$id}.image_file")->store('home', 'uploads')
                        // An existing image is kept only by a path this page already uses.
                        : (in_array($row['image'] ?? null, $oldImages, true) ? $row['image'] : null),
                    default => isset($row[$field]) && trim((string) $row[$field]) !== '' ? trim((string) $row[$field]) : null,
                };
            }

            if ($type === 'banner' && $section['image'] === null) {
                throw ValidationException::withMessages(["sections.{$id}.image_file" => 'Banner belum punya gambar.']);
            }

            $sections[] = $section;
        }

        foreach (array_diff($oldImages, $this->images($sections)) as $unused) {
            Storage::disk('uploads')->delete($unused);
        }

        return $sections;
    }

    public function save(array $sections): void
    {
        $this->settings->set(self::SETTING, array_values($sections));
    }

    /** @return list<array{q: string, a: string}> */
    private function faqItems(mixed $items): array
    {
        return collect(is_array($items) ? $items : [])
            ->map(fn ($i) => ['q' => trim((string) ($i['q'] ?? '')), 'a' => trim((string) ($i['a'] ?? ''))])
            ->filter(fn ($i) => $i['q'] !== '')
            ->take(self::MAX_FAQ)->values()->all();
    }

    /** @return list<string> */
    private function images(array $sections): array
    {
        return array_values(array_filter(array_column($sections, 'image')));
    }

    /** A stored row with an unknown type is dropped; missing fields get their default. */
    private static function clean(mixed $row): ?array
    {
        if (! is_array($row) || ! isset(self::types()[$row['type'] ?? null])) {
            return null;
        }

        $base = self::make($row['type'], is_string($row['id'] ?? null) ? $row['id'] : null);

        return array_intersect_key($row + $base, $base);
    }
}
