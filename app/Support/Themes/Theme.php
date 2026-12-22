<?php

namespace App\Support\Themes;

/** One storefront theme, read from its theme.json. */
final class Theme
{
    /**
     * @param  list<string>  $styles  paths inside assets/
     * @param  list<string>  $scripts  paths inside assets/
     * @param  array<string, string>  $colors  StoreTheme colour variables
     */
    public function __construct(
        public readonly string $slug,
        public readonly string $name,
        public readonly string $version,
        public readonly string $author = '',
        public readonly string $description = '',
        public readonly string $requires = '',
        public readonly ?string $screenshot = null,
        public readonly array $styles = [],
        public readonly array $scripts = [],
        public readonly array $colors = [],
        public readonly string $url = '',
        public readonly ?string $dir = null,
        public readonly bool $builtIn = false,
        public readonly bool $bundled = false,
    ) {}

    /** Ships with Isiplay (Legacy or a theme in resources/themes): can't be deleted. */
    public function shipped(): bool
    {
        return $this->builtIn || $this->bundled;
    }

    public static function builtIn(): self
    {
        return new self(
            slug: ThemeManager::DEFAULT, name: 'Legacy', version: (string) config('isiplay.version'), author: 'Isiplay',
            description: 'Tema bawaan Isiplay. Warna, slider, dan susunan beranda bisa diatur tanpa mengubah kode.',
            builtIn: true,
        );
    }

    /** @param  array<string, mixed>  $m */
    public static function fromManifest(string $slug, string $dir, array $m, bool $bundled = false): self
    {
        $assets = fn ($list) => array_values(array_filter(array_map(
            fn ($p) => is_string($p) ? preg_replace('#^assets/#', '', ltrim($p, '/')) : null,
            (array) $list,
        )));
        $colors = array_filter((array) ($m['colors'] ?? []), fn ($v, $k) => is_string($k) && is_string($v) && preg_match('/^#[0-9a-fA-F]{6}$/', $v), ARRAY_FILTER_USE_BOTH);

        return new self(
            slug: $slug,
            name: mb_substr((string) ($m['name'] ?? $slug), 0, 60),
            version: mb_substr((string) ($m['version'] ?? '1.0.0'), 0, 20),
            author: mb_substr((string) ($m['author'] ?? ''), 0, 80),
            description: mb_substr((string) ($m['description'] ?? ''), 0, 300),
            requires: mb_substr((string) ($m['requires'] ?? ''), 0, 20),
            screenshot: isset($m['screenshot']) && is_string($m['screenshot']) ? preg_replace('#^assets/#', '', $m['screenshot']) : null,
            styles: $assets($m['styles'] ?? []),
            scripts: $assets($m['scripts'] ?? []),
            colors: $colors,
            url: is_string($m['url'] ?? null) && preg_match('#^https?://#', $m['url']) ? $m['url'] : '',
            dir: $dir,
            bundled: $bundled,
        );
    }

    public function compatible(): bool
    {
        return $this->requires === '' || version_compare((string) config('isiplay.version'), $this->requires, '>=');
    }

    public function overrides(): int
    {
        if ($this->builtIn || ! is_dir($this->dir.'/views')) {
            return 0;
        }

        return count(array_filter(
            iterator_to_array(new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->dir.'/views', \FilesystemIterator::SKIP_DOTS))),
            fn ($f) => str_ends_with($f->getFilename(), '.blade.php'),
        ));
    }
}
