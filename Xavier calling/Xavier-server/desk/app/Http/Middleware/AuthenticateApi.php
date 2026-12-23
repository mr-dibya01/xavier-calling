<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;

class AuthenticateApi
{
    public function handle(Request $request, Closure $next)
    {
        $token = $request->bearerToken();
        if (! $token) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }
        $user = User::query()->where('apiToken', $token)->first();
        if (! $user || ! $user->approved) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }
        $request->setUserResolver(fn () => $user);

        return $next($request);
    }
}
