<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps the marketing site, dashboard and public API off the admin host so the
 * admin origin only answers to admin routes.
 */
class EnsurePublicHost
{
    public function handle(Request $request, Closure $next): Response
    {
        $adminHost = strtolower((string) config('mira.admin_host'));

        if ($adminHost !== '' && strtolower($request->getHost()) === $adminHost) {
            abort(404);
        }

        return $next($request);
    }
}
