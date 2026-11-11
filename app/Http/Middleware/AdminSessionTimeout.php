<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class AdminSessionTimeout
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! Auth::guard('admin')->check()) {
            return $next($request);
        }

        $timeout = (int) config('mira.admin_session_timeout', 60);
        $last = (int) $request->session()->get('admin_last_activity', now()->timestamp);

        if ($timeout > 0 && (now()->timestamp - $last) > ($timeout * 60)) {
            Auth::guard('admin')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('admin.login')->withErrors([
                'email' => 'Your admin session expired. Please sign in again.',
            ]);
        }

        $request->session()->put('admin_last_activity', now()->timestamp);

        return $next($request);
    }
}
