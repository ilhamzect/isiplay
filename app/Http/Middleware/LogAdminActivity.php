<?php

namespace App\Http\Middleware;

use App\Models\AdminActivity;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Records every change an admin makes (any non-GET request in the panel):
 * who, what (route), when, from where, and the submitted fields with secrets
 * masked. Reading pages isn't logged.
 */
class LogAdminActivity
{
    private const SKIP = ['_token', '_method', 'password_confirmation'];

    /** Pieces of one upload; the step that uses them (update.prepare) is logged. */
    private const QUIET = ['admin.update.chunk'];

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! $request->isMethodSafe() && $request->user() && ! $request->routeIs(...self::QUIET)) {
            try {
                AdminActivity::record(
                    $request->route()?->getName() ?? 'admin',
                    $request->user()->getKey(),
                    $this->details($request),
                    $request->method(),
                    '/'.ltrim($request->path(), '/'),
                    $response->getStatusCode(),
                );
            } catch (Throwable $e) {
                report($e); // never break the admin's action because logging failed
            }
        }

        return $response;
    }

    /** @return array<string, mixed> */
    private function details(Request $request): array
    {
        $details = ['input' => $this->trim($request->except(self::SKIP))];

        foreach ((array) $request->route()?->parameters() as $name => $value) {
            $details['route'][$name] = is_object($value) && method_exists($value, 'getKey') ? $value->getKey() : (is_scalar($value) ? $value : null);
        }

        return array_filter($details);
    }

    private function trim(mixed $value, int $depth = 0): mixed
    {
        if ($value instanceof UploadedFile) {
            return '[file '.$value->getClientOriginalName().']';
        }
        if (is_array($value)) {
            if ($depth > 4) {
                return '[…]';
            }
            $out = [];
            foreach (array_slice($value, 0, 50, true) as $k => $v) {
                $out[$k] = $this->trim($v, $depth + 1);
            }

            return $out;
        }
        if (is_string($value) && mb_strlen($value) > 300) {
            return mb_substr($value, 0, 300).'…';
        }

        return $value;
    }
}
