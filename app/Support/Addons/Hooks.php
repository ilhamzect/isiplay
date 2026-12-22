<?php

namespace App\Support\Addons;

use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\HtmlString;
use Throwable;

/**
 * The places an add-on can plug into, called from its service provider's
 * boot(). Kept deliberately small; see docs/ADDONS.md.
 *
 *   Hooks::adminMenu('Kupon', 'kupon.index', 'ticket');
 *   Hooks::homeSection('countdown', ['label' => 'Countdown', 'fields' => ['title' => 'PROMO'], 'view' => 'kupon::countdown']);
 *   Hooks::slot('store.head', fn () => '<meta name="x" content="y">');
 */
class Hooks
{
    /** Slots rendered by the core layouts. */
    public const SLOTS = ['store.head', 'store.body_end', 'admin.dashboard'];

    /** Fields an add-on section may use (the Beranda editor knows how to edit them). */
    public const SECTION_FIELDS = ['title', 'subtitle', 'limit', 'per_page', 'game_type', 'filter', 'image', 'url', 'alt', 'body', 'align', 'items'];

    /** @var list<array{label: string, route: string, icon: string, roles: list<string>}> */
    private static array $menu = [];

    /** @var array<string, array<string, mixed>> */
    private static array $sections = [];

    /** @var array<string, list<callable>> */
    private static array $slots = [];

    /** @param  list<string>  $roles */
    public static function adminMenu(string $label, string $route, string $icon = 'puzzle', array $roles = ['owner', 'admin']): void
    {
        self::$menu[] = compact('label', 'route', 'icon', 'roles');
    }

    /** @param  array{label: string, view: string, icon?: string, help?: string, single?: bool, fields?: array<string, mixed>}  $definition */
    public static function homeSection(string $type, array $definition): void
    {
        $fields = array_intersect_key((array) ($definition['fields'] ?? []), array_flip(self::SECTION_FIELDS));
        if (! preg_match('/^[a-z][a-z0-9_]{1,30}$/', $type) || empty($definition['label']) || empty($definition['view'])) {
            return;
        }

        self::$sections[$type] = [
            'label' => (string) $definition['label'],
            'icon' => (string) ($definition['icon'] ?? 'puzzle'),
            'single' => (bool) ($definition['single'] ?? false),
            'help' => (string) ($definition['help'] ?? ''),
            'fields' => $fields,
            'view' => (string) $definition['view'],
        ];
    }

    /** @param  callable(): (string|Htmlable|null)  $render */
    public static function slot(string $name, callable $render): void
    {
        self::$slots[$name][] = $render;
    }

    /** @return list<array{label: string, route: string, icon: string, roles: list<string>}> */
    public static function menu(?string $role = null): array
    {
        return array_values(array_filter(self::$menu, fn ($item) => $role === null || in_array($role, $item['roles'], true)));
    }

    /** @return array<string, array<string, mixed>> */
    public static function sections(): array
    {
        return self::$sections;
    }

    /** HTML of everything add-ons put into a slot. A broken add-on is skipped, not fatal. */
    public static function render(string $name): HtmlString
    {
        $html = '';
        foreach (self::$slots[$name] ?? [] as $render) {
            try {
                $out = $render();
                $html .= $out instanceof Htmlable ? $out->toHtml() : (string) $out;
            } catch (Throwable $e) {
                report($e);
            }
        }

        return new HtmlString($html);
    }

    /** Tests only. */
    public static function reset(): void
    {
        self::$menu = self::$sections = self::$slots = [];
    }
}
