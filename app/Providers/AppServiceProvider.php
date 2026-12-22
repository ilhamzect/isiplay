<?php

namespace App\Providers;

use App\Domain\Notification\OrderNotificationSubscriber;
use App\Domain\Rewards\RewardService;
use App\Events\OrderCompleted;
use App\Integrations\ProviderRegistry;
use App\Models\AdminActivity;
use App\Support\Addons\AddonManager;
use App\Support\Settings;
use App\Support\Themes\ThemeManager;
use App\Support\Themes\ThemeViewFinder;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(Settings::class);
        $this->app->singleton(ProviderRegistry::class);
        $this->app->singleton(ThemeManager::class);
        $this->app->singleton(AddonManager::class);

        // Storefront views come from the active theme when it has its own copy.
        $this->app->extend('view.finder', fn ($finder, $app) => tap(
            new ThemeViewFinder($app['files'], $finder->getPaths(), $finder->getExtensions(), $app),
            fn ($new) => collect($finder->getHints())->each(fn ($paths, $ns) => $new->replaceNamespace($ns, $paths)),
        ));

        // Enabled add-ons register their service providers here.
        $this->app->make(AddonManager::class)->boot($this->app);
    }

    public function boot(): void
    {
        Event::subscribe(OrderNotificationSubscriber::class);
        Event::listen(OrderCompleted::class, fn (OrderCompleted $event) => app(RewardService::class)->grant($event->order));

        // Admin logins (successful and failed) go to the activity log.
        Event::listen(Login::class, function (Login $event) {
            if ($event->guard === 'web') {
                AdminActivity::record('login', $event->user->getAuthIdentifier());
            }
        });
        Event::listen(Failed::class, function (Failed $event) {
            if ($event->guard === 'web') {
                AdminActivity::record('login_failed', $event->user?->getAuthIdentifier(), ['email' => mb_substr((string) ($event->credentials['email'] ?? ''), 0, 150)]);
            }
        });
    }
}
