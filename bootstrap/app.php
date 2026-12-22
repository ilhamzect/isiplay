<?php

use App\Http\Middleware\EnsureInstalled;
use App\Http\Middleware\RunWebCron;
use App\Support\Install\Installer;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

// Fresh upload: APP_KEY and the wizard's saved settings (storage/install.json)
// before anything reads them.
require_once __DIR__.'/../app/Support/Install/EnvFile.php';
require_once __DIR__.'/../app/Support/Install/SiteConfig.php';
require_once __DIR__.'/../app/Support/Install/Installer.php';
Installer::bootEnvironment(dirname(__DIR__));

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->redirectGuestsTo(fn (Request $request) => $request->is('admin', 'admin/*', 'bo', 'bo/*') ? route('admin.login') : route('store.login'));
        $middleware->redirectUsersTo(fn (Request $request) => $request->is('admin', 'admin/*') ? route('admin.dashboard') : route('store.account'));
        $middleware->validateCsrfTokens(except: ['webhooks/*']);
        // The updater finishes (migrate) and rolls back while the store is in maintenance.
        $middleware->preventRequestsDuringMaintenance(except: ['admin/update', 'admin/update/*']);
        $middleware->web(prepend: [EnsureInstalled::class]);
        $middleware->web(append: [RunWebCron::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
