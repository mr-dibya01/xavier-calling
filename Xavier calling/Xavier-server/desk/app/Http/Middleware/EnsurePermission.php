<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePermission
{
    public function handle(Request $request, Closure $next, string $key): Response
    {
        $user = $request->user();
        if (! $user || ! $user->canAccess($key)) {
            return redirect('/');
        }

        return $next($request);
    }
}
