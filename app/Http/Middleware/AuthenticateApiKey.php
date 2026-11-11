<?php

namespace App\Http\Middleware;

use App\Support\Token;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateApiKey
{
    public function handle(Request $request, Closure $next, ?string $scope = null): Response
    {
        $header = (string) $request->header('Authorization', '');
        $plain = str_starts_with($header, 'Bearer ') ? substr($header, 7) : (string) $request->header('X-Api-Key');

        if ($plain === '') {
            return response()->json(['message' => 'Missing API key.'], 401);
        }

        $key = Token::findActive($plain);

        if (! $key) {
            return response()->json(['message' => 'Invalid or revoked API key.'], 401);
        }

        if ($scope && ! $key->hasScope($scope)) {
            return response()->json(['message' => 'This API key is missing the required scope: '.$scope], 403);
        }

        $key->forceFill(['last_used_at' => now()])->save();
        $request->attributes->set('api_key', $key);
        $request->attributes->set('project', $key->project);

        return $next($request);
    }
}
