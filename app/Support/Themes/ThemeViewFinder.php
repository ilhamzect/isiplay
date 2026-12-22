<?php

namespace App\Support\Themes;

use Illuminate\Contracts\Container\Container;
use Illuminate\Filesystem\Filesystem;
use Illuminate\View\FileViewFinder;

/** Looks in the active theme first for storefront views (store.*), then the built-in ones. */
class ThemeViewFinder extends FileViewFinder
{
    public function __construct(Filesystem $files, array $paths, ?array $extensions, private Container $app)
    {
        parent::__construct($files, $paths, $extensions);
    }

    public function find($name)
    {
        if (str_starts_with($name, 'store.') && ($file = $this->app->make(ThemeManager::class)->viewFor($name))) {
            return $file;
        }

        return parent::find($name);
    }
}
