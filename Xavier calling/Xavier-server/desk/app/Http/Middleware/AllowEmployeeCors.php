<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class AllowEmployeeCors
{
    public function handle(Request $request, Closure $next)
    {
        if ($request->is('api/*') && $request->isMethod('OPTIONS')) {
            return response('', 204)
                ->header('Access-Control-Allow-Origin', '*')
                ->header('Access-Control-Allow-Headers', 'Authorization, Content-Type, Accept')
                ->header('Access-Control-Allow-Methods', 'GET, POST, OPTIONS');
        }
        $response = $next($request);
        if ($request->is('api/*')) {
            $response->headers->set('Access-Control-Allow-Origin', '*');
            $response->headers->set('Access-Control-Allow-Headers', 'Authorization, Content-Type, Accept');
            $response->headers->set('Access-Control-Allow-Methods', 'GET, POST, OPTIONS');
        }

        return $response;
    }
}
