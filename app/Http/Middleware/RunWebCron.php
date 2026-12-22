<?php

namespace App\Http\Middleware;

use App\Support\WebCron;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Gives WebCron a turn after the response has gone out to the visitor. */
class RunWebCron
{
    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        WebCron::run();
    }
}
