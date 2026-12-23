<?php

namespace App\Http\Controllers;

use App\Models\Counsellor;
use App\Models\LoginThrottle;
use App\Models\User;
use App\Services\Intake;
use App\Support\Desk;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class RegisterController extends Controller
{
    public function show()
    {
        if (Auth::check()) {
            return redirect('/');
        }

        return view('auth.register', ['title' => 'Create a staff account']);
    }

    public function forgot()
    {
        if (Auth::check()) {
            return redirect('/');
        }

        return view('auth.forgot', ['title' => 'Reset a password']);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'email' => ['required', 'email', 'max:120'],
            'phone' => ['required', 'string', 'max:20'],
            'password' => ['required', 'string', 'min:12', 'confirmed'],
        ]);
        $email = strtolower($data['email']);
        $now = Carbon::now();
        $ipKey = 'register:'.($request->ip() ?: 'local');
        if ($this->locked($ipKey, $now)) {
            return back()->withErrors(['email' => 'Too many sign-in attempts. Wait 15 minutes and try again.'])->withInput();
        }
        $phone = Intake::phone($data['phone']);
        if (! $phone) {
            $this->fail($ipKey, $now);

            return back()->withErrors(['phone' => 'Enter a valid mobile number.'])->withInput();
        }
        if (User::query()->where('email', $email)->exists()) {
            $this->fail($ipKey, $now);

            return back()->withErrors(['email' => 'That email already has a login.'])->withInput();
        }

        DB::transaction(function () use ($data, $email, $phone, $now) {
            $counsellorId = Desk::id();
            Counsellor::query()->create([
                'id' => $counsellorId,
                'name' => $data['name'],
                'phone' => $phone,
                'available' => false,
                'createdAt' => $now,
            ]);
            User::query()->create([
                'id' => Desk::id(),
                'name' => $data['name'],
                'email' => $email,
                'passwordHash' => password_hash($data['password'], PASSWORD_BCRYPT),
                'role' => 'COUNSELLOR',
                'counsellorId' => $counsellorId,
                'approved' => false,
                'createdAt' => $now,
            ]);
        });

        return redirect('/login')->with('status', 'Your account is waiting for an admin to approve it.');
    }

    private function locked(string $key, Carbon $now): bool
    {
        $row = LoginThrottle::query()->find($key);
        if (! $row) {
            return false;
        }
        if ($row->lockedUntil && $row->lockedUntil->greaterThan($now)) {
            return true;
        }
        if ($row->windowStart && $row->windowStart->lt($now->copy()->subMinutes(15))) {
            return false;
        }

        return $row->failures >= 20;
    }

    private function fail(string $key, Carbon $now): void
    {
        $row = LoginThrottle::query()->find($key);
        $freshWindow = ! $row || ($row->windowStart && $row->windowStart->lt($now->copy()->subMinutes(15)) && (! $row->lockedUntil || $row->lockedUntil->lte($now)));
        $failures = $freshWindow ? 1 : ($row->failures + 1);
        LoginThrottle::query()->updateOrCreate(
            ['key' => $key],
            [
                'failures' => $failures,
                'windowStart' => $freshWindow ? $now : $row->windowStart,
                'lockedUntil' => $failures >= 20 ? $now->copy()->addMinutes(15) : null,
            ]
        );
    }
}
