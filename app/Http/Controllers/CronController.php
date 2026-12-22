<?php

namespace App\Http\Controllers;

use App\Support\Install\Installer;
use App\Support\WebCron;
use Illuminate\Http\Response;

/**
 * GET|POST /cron/{token} — for hosting without a cron panel: a URL cron
 * service calls this every minute. Answers at once, then does the work after
 * the response has gone out, so the caller's short timeout never cuts it off.
 */
class CronController extends Controller
{
    public function __invoke(string $token): Response
    {
        $headers = ['Content-Type' => 'text/plain', 'Cache-Control' => 'no-store', 'X-Robots-Tag' => 'noindex'];

        // Plain text, not the store's 404 page: this route runs without a session.
        if (! Installer::installed() || ! WebCron::validToken($token)) {
            return response('Not Found', 404, $headers);
        }

        app()->terminating(fn () => WebCron::runFromUrl());

        return response('OK', 200, $headers);
    }
}
