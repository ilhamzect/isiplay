<?php

namespace App\Support;

use App\Support\Install\Installer;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Scheduled work for stores whose hosting has no cron set up.
 * Every real `schedule:run` leaves a heartbeat; while there is none,
 * web visits run the jobs after the response has been sent: order polling
 * every minute, catalog sync every hour. Once cron is installed this stays idle.
 *
 * Hosting without a cron panel can use the cron URL instead: any free
 * "URL cron" service (cron-job.org, EasyCron, UptimeRobot, …) calls
 * /cron/{token} every minute. That counts as a real cron (heartbeat included).
 */
class WebCron
{
    /** Cron counts as working when it ran within this many seconds. */
    public const CRON_GRACE = 300;

    private const MINUTE_KEY = 'isiplay:web-cron:minute';

    private const HOURLY_KEY = 'isiplay:web-cron:hourly';

    private const DAILY_KEY = 'isiplay:web-cron:daily';

    /** Setting holding the secret part of the cron URL. */
    public const TOKEN_SETTING = 'cron.token';

    /** The line to paste into the hosting panel's cron jobs. */
    public static function cronCommand(): string
    {
        return '* * * * * cd '.base_path().' && php artisan schedule:run >> /dev/null 2>&1';
    }

    /** Secret in the cron URL; created the first time it is asked for. */
    public static function token(): string
    {
        $token = (string) setting(self::TOKEN_SETTING, '');
        if ($token === '') {
            $token = self::regenerateToken();
        }

        return $token;
    }

    /** New secret: the old cron URL stops working. */
    public static function regenerateToken(): string
    {
        $token = Str::random(40);
        app(Settings::class)->set(self::TOKEN_SETTING, $token);

        return $token;
    }

    public static function url(): string
    {
        return route('cron.run', self::token());
    }

    public static function validToken(string $token): bool
    {
        $known = (string) setting(self::TOKEN_SETTING, '');

        return $known !== '' && hash_equals($known, $token);
    }

    public static function heartbeatPath(): string
    {
        return (config('isiplay.state_dir') ?: storage_path()).'/cron-heartbeat';
    }

    /** Called by the real scheduler every minute. */
    public static function beat(): void
    {
        @touch(self::heartbeatPath());
    }

    public static function lastCronRun(): ?int
    {
        clearstatcache(true, self::heartbeatPath());

        return is_file(self::heartbeatPath()) ? filemtime(self::heartbeatPath()) : null;
    }

    public static function cronActive(): bool
    {
        $last = self::lastCronRun();

        return $last !== null && time() - $last < self::CRON_GRACE;
    }

    public static function shouldRun(): bool
    {
        return config('isiplay.web_cron') && Installer::installed() && ! self::cronActive();
    }

    /** Runs whatever is due; at most once a minute across all visitors. */
    public static function run(): void
    {
        if (self::shouldRun()) {
            self::work();
        }
    }

    /** Called by the cron URL: counts as a real cron, so web visits stand down. */
    public static function runFromUrl(): bool
    {
        self::beat();

        return self::work();
    }

    /** The scheduled work, at most once a minute however it is triggered. */
    private static function work(): bool
    {
        if (! Cache::add(self::MINUTE_KEY, time(), 60)) {
            return false;
        }

        @ignore_user_abort(true);
        @set_time_limit(120);

        self::call('isiplay:orders-tick');
        if (self::hasQueuedJobs()) {
            self::call('queue:work', ['--stop-when-empty' => true, '--max-time' => 40, '--tries' => 1]);
        }

        if (Cache::add(self::HOURLY_KEY, time(), 3600)) {
            @set_time_limit(300);
            self::call('isiplay:catalog-sync');
        }

        if (Cache::add(self::DAILY_KEY, time(), 86400)) {
            self::call('isiplay:logs-prune');
        }

        return true;
    }

    private static function hasQueuedJobs(): bool
    {
        try {
            return config('queue.default') === 'database'
                && DB::table(config('queue.connections.database.table', 'jobs'))->exists();
        } catch (Throwable) {
            return false;
        }
    }

    private static function call(string $command, array $args = []): void
    {
        try {
            Artisan::call($command, $args);
        } catch (Throwable $e) {
            report($e);
        }
    }
}
