<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class AccountSwitchController extends Controller
{
    public function enter(Request $request, string $id): RedirectResponse
    {
        $admin = $request->user();
        abort_unless($admin->isAdmin() && $admin->approved, 403);
        $staff = User::query()->where('role', 'COUNSELLOR')->where('approved', true)->findOrFail($id);
        $context = ['admin' => $admin->id, 'staff' => $staff->id];
        $request->session()->put('staff_view', $context);
        $request->session()->regenerate(true);
        Log::info('Admin switched to staff account', $context);

        return redirect('/');
    }

    public function leave(Request $request): RedirectResponse
    {
        $context = $request->session()->pull('staff_view');
        abort_unless($request->user()->approved && ($context['admin'] ?? null) === $request->user()->id, 403);
        $request->session()->regenerate(true);
        Log::info('Admin returned from staff account', $context);

        return redirect('/');
    }
}
