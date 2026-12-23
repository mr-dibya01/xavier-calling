<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class UseStaffAccount
{
    public function handle(Request $request, Closure $next): Response
    {
        $context = $request->session()->get('staff_view');
        if (! $context) {
            return $next($request);
        }

        $admin = $request->user();
        if (! $admin->isAdmin() || ! $admin->approved || $context['admin'] !== $admin->id) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect('/login');
        }

        $staff = User::query()->where('role', 'COUNSELLOR')->where('approved', true)->find($context['staff']);
        if (! $staff) {
            $request->session()->forget('staff_view');
            $request->session()->regenerate(true);

            return redirect('/')->withErrors(['account' => 'Staff access changed. Returned to your admin account.']);
        }

        // Keep the authenticated session owned by the admin. Scope only this request to staff.
        $request->attributes->set('deskAdmin', $admin);
        Auth::setUser($staff);
        try {
            $response = $next($request);
            if (! $request->isMethodSafe()) {
                Log::info('Admin action in staff account', $context + [
                    'action' => $request->route()->getActionName(),
                    'status' => $response->getStatusCode(),
                ]);
            }

            return $response;
        } finally {
            Auth::setUser($admin);
        }
    }
}
