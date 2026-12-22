<?php

namespace App\Http\Middleware;

use App\Support\Install\Installer;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Until the wizard finishes, every page leads to /install; afterwards /install is gone. */
class EnsureInstalled
{
    public function handle(Request $request, Closure $next): Response
    {
        $installing = $request->is('install', 'install/*');

        if (Installer::installed()) {
            abort_if($installing, 404);

            return $next($request);
        }

        // The later wizard steps need the owner signed in. Once an admin
        // exists, the admin login must stay reachable, or /install and
        // /admin/login send the visitor back and forth until throttled (429).
        if ($installing || ($request->is('admin/login') && Installer::hasOwner())) {
            return $next($request);
        }

        return redirect('/install');
    }
}
