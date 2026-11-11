<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAdminHost
{
    public function handle(Request $request, Closure $next): Response
    {
        $expected = strtolower((string) config('mira.admin_host'));
        $actual = strtolower($request->getHost());

        if ($expected === '' || $actual !== $expected) {
            abort(404);
        }

        return $next($request);
    }
}
