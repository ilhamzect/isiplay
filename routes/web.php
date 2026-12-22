<?php

use App\Http\Controllers\Admin;
use App\Http\Controllers\CronController;
use App\Http\Controllers\Install\InstallController;
use App\Http\Controllers\Store;
use App\Http\Controllers\Webhook;
use App\Http\Middleware\DrainQueue;
use App\Http\Middleware\LogAdminActivity;
use App\Http\Middleware\RememberReferral;
use App\Http\Middleware\RequireRole;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

// ── Storefront ──────────────────────────────────────────────────────────────
Route::get('/', Store\HomeController::class)->middleware(RememberReferral::class)->name('home');
Route::get('daftar-harga', Store\PricelistController::class)->name('store.pricelist');
Route::get('theme.css', Store\ThemeController::class)->name('store.theme_css');
Route::get('sitemap.xml', [Store\SeoController::class, 'sitemap'])->name('store.sitemap');
Route::get('robots.txt', [Store\SeoController::class, 'robots'])->name('store.robots');
Route::get('theme-assets/{theme}/{path}', Store\ThemeAssetController::class)->where('path', '.*')->name('theme.asset');
Route::get('cari-game', Store\SearchController::class)->middleware('throttle:60,1,search:')->name('store.search');
Route::get('game/{game:slug}', [Store\GameController::class, 'show'])->middleware(RememberReferral::class)->name('store.game');
Route::post('game/{game:slug}/checkout', [Store\GameController::class, 'checkout'])->middleware(['throttle:15,1,checkout:', DrainQueue::class])->name('store.checkout');
Route::post('game/{game:slug}/nickname', [Store\GameController::class, 'nickname'])->middleware('throttle:20,1,nickname:')->name('store.nickname');
Route::get('order/{invoice}', [Store\OrderController::class, 'show'])->middleware('throttle:60,1,order:')->name('store.order');
Route::get('order/{invoice}/status', [Store\OrderController::class, 'status'])->middleware('throttle:60,1,order-status:')->name('store.order.status');
Route::get('p/{slug}', Store\PageController::class)->name('store.page');
Route::get('artikel', [Store\PostController::class, 'index'])->name('store.posts.index');
Route::get('artikel/{slug}', [Store\PostController::class, 'show'])->name('store.posts.show');
Route::get('cek-transaksi', [Store\OrderController::class, 'track'])->middleware('throttle:20,1,track:')->name('store.track');

Route::middleware('guest:customer')->group(function () {
    Route::get('masuk', [Store\AccountController::class, 'showLogin'])->name('store.login');
    Route::post('masuk', [Store\AccountController::class, 'login'])->middleware('throttle:6,1,login:');
    Route::get('daftar', [Store\AccountController::class, 'showRegister'])->middleware(RememberReferral::class)->name('store.register');
    Route::post('daftar', [Store\AccountController::class, 'register'])->middleware('throttle:6,1,register:');
    Route::get('lupa-password', [Store\PasswordController::class, 'request'])->name('store.password.request');
    Route::post('lupa-password', [Store\PasswordController::class, 'send'])->middleware('throttle:4,1,forgot:');
    Route::get('reset-password/{token}', [Store\PasswordController::class, 'form'])->name('store.password.reset');
    Route::post('reset-password', [Store\PasswordController::class, 'reset'])->middleware('throttle:6,1,reset:')->name('store.password.update');
});
Route::middleware('auth:customer')->group(function () {
    Route::get('akun', [Store\AccountController::class, 'account'])->name('store.account');
    Route::get('akun/transaksi', [Store\AccountController::class, 'transactions'])->name('store.transactions');
    Route::get('akun/mutasi', [Store\AccountController::class, 'mutations'])->name('store.mutations');
    Route::get('akun/pengaturan', [Store\AccountController::class, 'settings'])->name('store.settings');
    Route::post('keluar', [Store\AccountController::class, 'logout'])->name('store.logout');
    Route::put('akun/profil', [Store\AccountController::class, 'updateProfile'])->name('store.profile');
    Route::get('akun/topup', [Store\WalletController::class, 'topupForm'])->name('store.topup');
    Route::post('akun/topup', [Store\WalletController::class, 'topup'])->middleware('throttle:10,1,topup:');
    Route::get('akun/membership', [Store\WalletController::class, 'membership'])->name('store.membership');
    Route::post('akun/membership/{level}', [Store\WalletController::class, 'upgrade'])->middleware(['throttle:10,1,membership:', DrainQueue::class])->name('store.membership.upgrade');
    Route::post('akun/koin', [Store\WalletController::class, 'redeemCoin'])->middleware('throttle:10,1,coin:')->name('store.coin.redeem');
    Route::get('akun/affiliate', [Store\WalletController::class, 'affiliate'])->name('store.affiliate');
});

Route::prefix('admin')->name('admin.')->group(function () {
    Route::middleware('guest:web')->group(function () {
        Route::get('login', [Admin\AuthController::class, 'showLogin'])->name('login');
        Route::post('login', [Admin\AuthController::class, 'login'])->middleware('throttle:6,1,admin-login:');
    });

    Route::middleware(['auth:web', LogAdminActivity::class, DrainQueue::class])->group(function () {
        Route::post('logout', [Admin\AuthController::class, 'logout'])->name('logout');
        Route::get('/', Admin\DashboardController::class)->name('dashboard');

        Route::get('orders', [Admin\OrderController::class, 'index'])->name('orders.index');
        Route::get('orders/{order}', [Admin\OrderController::class, 'show'])->name('orders.show');
        Route::post('orders/{order}/{action}', [Admin\OrderController::class, 'action'])->name('orders.action');

        Route::get('customers', [Admin\CustomerController::class, 'index'])->name('customers.index');
        Route::get('customers/{customer}', [Admin\CustomerController::class, 'show'])->name('customers.show');
        Route::put('customers/{customer}', [Admin\CustomerController::class, 'update'])->middleware(RequireRole::class.':owner,admin')->name('customers.update');
        Route::post('customers/{customer}/adjust', [Admin\CustomerController::class, 'adjust'])->middleware(RequireRole::class.':owner,admin')->name('customers.adjust');

        // Staff handle orders and customers only.
        Route::middleware(RequireRole::class.':owner,admin')->group(function () {
            Route::get('theme', [Admin\ThemeController::class, 'edit'])->name('theme.edit');
            Route::put('theme', [Admin\ThemeController::class, 'update'])->name('theme.update');
            Route::get('home', [Admin\HomeSectionController::class, 'edit'])->name('home.edit');
            Route::put('home', [Admin\HomeSectionController::class, 'update'])->name('home.update');
            Route::post('home/reset', [Admin\HomeSectionController::class, 'reset'])->name('home.reset');
            Route::get('themes', [Admin\StoreThemeController::class, 'index'])->name('themes.index');
            Route::post('onboarding/hide', [Admin\DashboardController::class, 'hideOnboarding'])->name('onboarding.hide');
            Route::post('themes/{slug}/activate', [Admin\StoreThemeController::class, 'activate'])->name('themes.activate');

            // Etalase
            Route::get('games/source', [Admin\GameController::class, 'source'])->name('games.source');
            Route::post('games/source', [Admin\GameController::class, 'pull'])->name('games.pull');
            Route::post('games/source/step', [Admin\GameController::class, 'pullStep'])->name('games.pull.step');
            Route::get('games/changes', [Admin\GameController::class, 'changes'])->name('games.changes');
            Route::resource('games', Admin\GameController::class)->except(['show']);
            Route::post('games/{game}/toggle', [Admin\GameController::class, 'toggle'])->name('games.toggle');
            Route::get('games/{game}/pos', [Admin\GameController::class, 'pos'])->name('games.pos');
            Route::post('games/{game}/pos', [Admin\GameController::class, 'sell'])->middleware(DrainQueue::class)->name('games.sell');
            Route::post('games/{game}/sync', [Admin\GameController::class, 'sync'])->name('games.sync');
            Route::post('games/{game}/sync/step', [Admin\GameController::class, 'syncStep'])->name('games.sync.step');
            Route::post('games/{game}/products', [Admin\GameController::class, 'storeProduct'])->name('games.products.store');
            Route::post('games/{game}/products/bulk', [Admin\GameController::class, 'bulk'])->name('games.products.bulk');
            Route::post('products/{product}', [Admin\GameController::class, 'updateProduct'])->name('products.update');
            Route::delete('products/{product}', [Admin\GameController::class, 'destroyProduct'])->name('products.destroy');

            Route::get('pricing', [Admin\PriceRuleController::class, 'index'])->name('pricing.index');
            Route::post('pricing', [Admin\PriceRuleController::class, 'store'])->name('pricing.store');
            Route::delete('pricing/{rule}', [Admin\PriceRuleController::class, 'destroy'])->name('pricing.destroy');

            Route::resource('pages', Admin\PageController::class)->except(['show']);
            Route::resource('posts', Admin\PostController::class)->except(['show']);

            Route::get('membership', [Admin\MembershipController::class, 'index'])->name('membership.index');
            Route::post('membership', [Admin\MembershipController::class, 'store'])->name('membership.store');
            Route::put('membership/{level}', [Admin\MembershipController::class, 'update'])->name('membership.update');
            Route::delete('membership/{level}', [Admin\MembershipController::class, 'destroy'])->name('membership.destroy');

            Route::get('notifications', [Admin\NotificationController::class, 'edit'])->name('notifications.edit');
            Route::put('notifications', [Admin\NotificationController::class, 'update'])->name('notifications.update');
            Route::post('notifications/test', [Admin\NotificationController::class, 'test'])->name('notifications.test');

            Route::get('settings', [Admin\SettingController::class, 'edit'])->name('settings.edit');
            Route::put('settings', [Admin\SettingController::class, 'update'])->name('settings.update');
            Route::post('settings/cron-token', [Admin\SettingController::class, 'regenerateCronToken'])->name('settings.cron-token');

            Route::get('integrations/distributor/{provider}/import', [Admin\IntegrationController::class, 'games'])->name('integrations.games');
            Route::post('integrations/distributor/{provider}/import', [Admin\IntegrationController::class, 'import'])->name('integrations.import');
            Route::get('integrations/{type}', [Admin\IntegrationController::class, 'index'])->name('integrations.index');
            Route::get('integrations/{type}/{provider}', [Admin\IntegrationController::class, 'edit'])->name('integrations.edit');
            Route::put('integrations/{type}/{provider}', [Admin\IntegrationController::class, 'update'])->name('integrations.update');
            Route::post('integrations/payment/{provider}/channels', [Admin\IntegrationController::class, 'setChannel'])->name('integrations.channel');
            Route::post('integrations/{type}/{provider}/active', [Admin\IntegrationController::class, 'setActive'])->name('integrations.active');
        });

        Route::middleware(RequireRole::class.':owner')->group(function () {
            Route::get('users', [Admin\UserController::class, 'index'])->name('users.index');
            Route::post('users', [Admin\UserController::class, 'store'])->name('users.store');
            Route::put('users/{user}', [Admin\UserController::class, 'update'])->name('users.update');
            Route::get('activity', Admin\ActivityController::class)->name('activity.index');

            // Installing code: owner only, password asked again.
            Route::post('themes', [Admin\StoreThemeController::class, 'store'])->middleware('throttle:10,1,pkg-upload:')->name('themes.store');
            Route::delete('themes/{slug}', [Admin\StoreThemeController::class, 'destroy'])->name('themes.destroy');
            Route::get('addons', [Admin\AddonController::class, 'index'])->name('addons.index');
            Route::post('addons', [Admin\AddonController::class, 'store'])->middleware('throttle:10,1,pkg-upload:')->name('addons.store');
            Route::post('addons/{slug}/enable', [Admin\AddonController::class, 'enable'])->name('addons.enable');
            Route::post('addons/{slug}/disable', [Admin\AddonController::class, 'disable'])->name('addons.disable');
            Route::delete('addons/{slug}', [Admin\AddonController::class, 'destroy'])->name('addons.destroy');

            // storage/logs, readable without SSH.
            Route::get('logs', [Admin\LogController::class, 'index'])->name('logs.index');
            Route::get('logs/download', [Admin\LogController::class, 'download'])->name('logs.download');
            Route::post('logs/clear', [Admin\LogController::class, 'clear'])->name('logs.clear');

            // Updating Isiplay from a release zip the owner uploads (no call to any server).
            Route::get('update', [Admin\UpdateController::class, 'index'])->name('update.index');
            Route::post('update/chunk', [Admin\UpdateController::class, 'chunk'])->middleware('throttle:600,1,update-chunk:')->name('update.chunk');
            Route::post('update/prepare', [Admin\UpdateController::class, 'prepare'])->middleware('throttle:10,1,pkg-upload:')->name('update.prepare');
            Route::post('update/cancel', [Admin\UpdateController::class, 'cancel'])->name('update.cancel');
            Route::post('update/apply', [Admin\UpdateController::class, 'apply'])->name('update.apply');
            Route::post('update/finish', [Admin\UpdateController::class, 'finish'])->name('update.finish');
            Route::post('update/rollback', [Admin\UpdateController::class, 'rollback'])->name('update.rollback');
        });
    });
});

// URL cron for hosting without a cron panel (see App\Support\WebCron).
Route::match(['get', 'post'], 'cron/{token}', CronController::class)->middleware('throttle:10,1,cron:')
    // Called every minute by a machine: no session file, cookie or CSRF token (cron services may POST).
    ->withoutMiddleware([
        StartSession::class, ShareErrorsFromSession::class,
        AddQueuedCookiesToResponse::class, ValidateCsrfToken::class,
    ])
    ->name('cron.run');
Route::post('webhooks/payment/{gateway}', Webhook\PaymentWebhookController::class)->middleware(['throttle:600,1,wh-pay:', DrainQueue::class])->name('webhooks.payment');
Route::post('webhooks/distributor/{distributor}', Webhook\DistributorWebhookController::class)->middleware(['throttle:600,1,wh-dist:', DrainQueue::class])->name('webhooks.distributor');

// ── Install wizard (404 once storage/installed.lock exists) ─────────────────
Route::prefix('install')->name('install.')->middleware('throttle:60,1,install:')->group(function () {
    Route::get('/', [InstallController::class, 'index'])->name('index');
    Route::post('requirements', [InstallController::class, 'requirements'])->name('requirements');
    Route::post('database', [InstallController::class, 'database'])->name('database');
    Route::post('account', [InstallController::class, 'account'])->name('account');
    Route::post('provider/{type}', [InstallController::class, 'provider'])->name('provider');
    // Opened from the address bar or a refresh: show the step, not a 405.
    Route::get('provider/{type}', fn () => redirect()->route('install.index'));
    Route::post('finish', [InstallController::class, 'finish'])->name('finish');
    Route::post('app-key', [InstallController::class, 'appKey'])->name('app_key');
    Route::post('forget-credentials', [InstallController::class, 'forgetCredentials'])->name('forget_credentials');
    Route::get('{step}', [InstallController::class, 'show'])->name('step');
});
