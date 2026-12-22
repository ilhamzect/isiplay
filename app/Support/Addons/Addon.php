<?php

namespace App\Support\Addons;

/** One add-on, read from its addon.json. */
final class Addon
{
    /** @param  array<string, string>  $autoload  PSR-4 namespace => folder inside the add-on */
    public function __construct(
        public readonly string $slug,
        public readonly string $name,
        public readonly string $version,
        public readonly string $provider,
        public readonly array $autoload,
        public readonly string $dir,
        public readonly string $author = '',
        public readonly string $description = '',
        public readonly string $requires = '',
        public readonly string $url = '',
    ) {}

    /** @param  array<string, mixed>  $m */
    public static function fromManifest(string $slug, string $dir, array $m): self
    {
        $autoload = [];
        foreach ((array) ($m['autoload'] ?? []) as $namespace => $folder) {
            if (is_string($namespace) && is_string($folder) && preg_match('/^[A-Za-z_][A-Za-z0-9_\\\\]*\\\\$/', $namespace) && ! str_contains($folder, '..')) {
                $autoload[$namespace] = trim($folder, '/');
            }
        }

        return new self(
            slug: $slug,
            name: mb_substr((string) ($m['name'] ?? $slug), 0, 60),
            version: mb_substr((string) ($m['version'] ?? '1.0.0'), 0, 20),
            provider: ltrim((string) ($m['provider'] ?? ''), '\\'),
            autoload: $autoload,
            dir: $dir,
            author: mb_substr((string) ($m['author'] ?? ''), 0, 80),
            description: mb_substr((string) ($m['description'] ?? ''), 0, 300),
            requires: mb_substr((string) ($m['requires'] ?? ''), 0, 20),
            url: is_string($m['url'] ?? null) && preg_match('#^https?://#', $m['url']) ? $m['url'] : '',
        );
    }

    public function compatible(): bool
    {
        return $this->requires === '' || version_compare((string) config('isiplay.version'), $this->requires, '>=');
    }
}
