<?php

namespace App\Support;

/**
 * Colours of the storefront ("legacy" theme). Stored in the `theme.colors`
 * setting, served as CSS variables by Store\ThemeController.
 */
class StoreTheme
{
    /** variable => [label, default] — same names and defaults as the original Isiplay legacy theme. */
    public const COLORS = [
        'background-primary' => ['Background Primary Color', '#171b1c'],
        'background-secondary' => ['Background Secondary Color', '#2a3032'],
        'primary-color' => ['Primary Color', '#3e4548'],
        'secondary-color' => ['Secondary Color', '#3e4548'],
        'primary-color-text' => ['Text Color', '#ffffff'],
        'background-button' => ['Button Color', '#3e4548'],
        'background-button-hover' => ['Hover Button Color', '#23282a'],
        'button-color-text' => ['Button Text Color', '#ffffff'],
    ];

    public function __construct(private Settings $settings) {}

    /** @return array<string, string> */
    public function colors(): array
    {
        $saved = (array) $this->settings->get('theme.colors', []);
        $colors = [];

        foreach (self::COLORS as $key => [, $default]) {
            $value = (string) ($saved[$key] ?? '');
            $colors[$key] = self::isHex($value) ? $value : $default;
        }

        return $colors;
    }

    public function backgroundUrl(): string
    {
        $path = $this->settings->get('theme.background');

        return $path ? (string) upload_url($path) : asset('assets/store/legacy/img/bgs.png');
    }

    public function css(): string
    {
        $vars = '';
        foreach ($this->colors() as $key => $value) {
            $vars .= "  --{$key}: {$value};\n";
        }

        $background = str_replace(['"', '\\', "\n"], '', $this->backgroundUrl());

        return ":root {\n{$vars}  --bg-overlay-start: rgba(0, 0, 0, 0);\n  --bg-overlay-end: var(--background-primary);\n}\n"
            .".legacy-background {\n  background-image: linear-gradient(var(--bg-overlay-start), var(--background-primary)), url(\"{$background}\");\n}\n";
    }

    public static function isHex(string $value): bool
    {
        return (bool) preg_match('/^#[0-9a-fA-F]{6}$/', $value);
    }
}
