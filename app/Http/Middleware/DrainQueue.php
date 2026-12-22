<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Runs queued jobs right after the response is sent, so a paid order goes to
 * the distributor immediately instead of waiting for the next cron minute.
 * Jobs stay in the database queue, so anything this misses is still picked up
 * by the scheduler.
 */
class DrainQueue
{
    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        if (config('queue.default') !== 'database') {
            return;
        }

        try {
            if (DB::table(config('queue.connections.database.table', 'jobs'))->exists()) {
                Artisan::call('queue:work', ['--stop-when-empty' => true, '--max-time' => 20, '--tries' => 1]);
            }
        } catch (Throwable) {
            // the scheduler will take it
        }
    }
}
