<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Keeps an affiliate code from `?ref=` for the visit, so it survives until the visitor registers. */
class RememberReferral
{
    public function handle(Request $request, Closure $next): Response
    {
        $ref = $request->query('ref');

        if (is_string($ref) && $ref !== '' && strlen($ref) <= 20 && $request->isMethod('GET')) {
            $request->session()->put('referral_code', strtoupper($ref));
        }

        return $next($request);
    }
}
