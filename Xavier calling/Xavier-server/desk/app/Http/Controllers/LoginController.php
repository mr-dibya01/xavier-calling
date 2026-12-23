<?php

namespace App\Http\Controllers;

use App\Models\LoginThrottle;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;

class LoginController extends Controller
{
    public function show()
    {
        if (Auth::check()) {
            return redirect('/');
        }

        return view('auth.login', ['title' => 'Staff sign in']);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);
        $email = strtolower($data['email']);
        $now = Carbon::now();
        $emailKey = 'email:'.$email;
        $ipKey = 'ip:'.($request->ip() ?: 'local');

        if ($this->locked($emailKey, $now, 5) || $this->locked($ipKey, $now, 20)) {
            return back()->withErrors(['email' => 'Too many sign-in attempts. Wait 15 minutes and try again.'])->onlyInput('email');
        }

        $user = User::query()->where('email', $email)->first();
        if (! $user || ! Auth::attempt(['email' => $email, 'password' => $data['password']])) {
            $this->fail($emailKey, $now, 5);
            $this->fail($ipKey, $now, 20);

            return back()->withErrors(['email' => 'Those credentials do not match a staff account.'])->onlyInput('email');
        }

        if (! $user->approved) {
            Auth::logout();
            $request->session()->regenerate();

            return back()->withErrors(['email' => 'Your account is waiting for an admin to approve it.'])->onlyInput('email');
        }
        $this->clear($emailKey, $now);
        $request->session()->regenerate();

        return redirect()->intended('/');
    }

    public function destroy(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/login');
    }

    private function row(string $key): ?LoginThrottle
    {
        return LoginThrottle::query()->find($key);
    }

    private function locked(string $key, Carbon $now, int $limit): bool
    {
        $row = $this->row($key);
        if (! $row) {
            return false;
        }
        if ($row->lockedUntil && $row->lockedUntil->greaterThan($now)) {
            return true;
        }
        if ($row->windowStart && $row->windowStart->lt($now->copy()->subMinutes(15))) {
            return false;
        }

        return $row->failures >= $limit;
    }

    private function fail(string $key, Carbon $now, int $limit): void
    {
        $row = $this->row($key);
        $freshWindow = ! $row || ($row->windowStart && $row->windowStart->lt($now->copy()->subMinutes(15)) && (! $row->lockedUntil || $row->lockedUntil->lte($now)));
        $failures = $freshWindow ? 1 : ($row->failures + 1);
        $windowStart = $freshWindow ? $now : $row->windowStart;
        LoginThrottle::query()->updateOrCreate(
            ['key' => $key],
            [
                'failures' => $failures,
                'windowStart' => $windowStart,
                'lockedUntil' => $failures >= $limit ? $now->copy()->addMinutes(15) : null,
            ]
        );
    }

    private function clear(string $key, Carbon $now): void
    {
        LoginThrottle::query()->updateOrCreate(
            ['key' => $key],
            ['failures' => 0, 'windowStart' => $now, 'lockedUntil' => null]
        );
    }
}
