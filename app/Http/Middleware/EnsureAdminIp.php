<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAdminIp
{
    public function handle(Request $request, Closure $next): Response
    {
        $allowed = config('mira.admin_allowed_ips', []);

        if (empty($allowed)) {
            return $next($request);
        }

        $ip = $request->ip();

        foreach ($allowed as $entry) {
            if ($entry === $ip || $this->matchesCidr($ip, $entry)) {
                return $next($request);
            }
        }

        abort(403, 'Your IP address is not allowed to access the admin panel.');
    }

    protected function matchesCidr(string $ip, string $cidr): bool
    {
        if (! str_contains($cidr, '/')) {
            return false;
        }

        [$subnet, $bits] = explode('/', $cidr, 2);
        $ipLong = ip2long($ip);
        $subnetLong = ip2long($subnet);

        if ($ipLong === false || $subnetLong === false) {
            return false;
        }

        $mask = -1 << (32 - (int) $bits);

        return ($ipLong & $mask) === ($subnetLong & $mask);
    }
}
