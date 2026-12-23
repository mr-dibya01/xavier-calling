<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\LoginThrottle;
use App\Models\User;
use App\Support\Desk;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    public function login(Request $request)
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);
        $email = strtolower($data['email']);
        $now = Carbon::now();
        $emailKey = 'email:'.$email;
        if ($this->locked($emailKey, $now)) {
            return response()->json(['error' => 'Too many sign-in attempts. Wait 15 minutes.'], 429);
        }
        $user = User::query()->where('email', $email)->first();
        if (! $user || ! Auth::attempt(['email' => $email, 'password' => $data['password']])) {
            $this->fail($emailKey, $now);

            return response()->json(['error' => 'Those credentials do not match a staff account.'], 401);
        }
        if (! $user->approved) {
            Auth::logout();

            return response()->json(['error' => 'Your account is waiting for an admin to approve it.'], 403);
        }
        $token = filled($user->apiToken) ? $user->apiToken : Str::random(48);
        if ($user->apiToken !== $token) {
            $user->update(['apiToken' => $token]);
        }

        return response()->json([
            'token' => $token,
            'user' => $this->userPayload($user),
        ]);
    }

    public function me(Request $request)
    {
        return response()->json($this->userPayload($request->user()));
    }

    private function userPayload(User $user): array
    {
        $user->loadMissing('counsellor');
        $counsellor = $user->counsellor;

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'avatarUrl' => $user->avatarUrl,
            'role' => $user->isAdmin() ? 'admin' : 'employee',
            'roleLabel' => $user->isAdmin() ? 'Administrator' : 'Admissions Counsellor',
            'approved' => (bool) $user->approved,
            'counsellorId' => $user->counsellorId,
            'phone' => $counsellor?->phone,
            'available' => $counsellor ? (bool) $counsellor->available : null,
            'joinedAt' => Desk::ist($user->createdAt),
            'college' => Desk::collegeName(),
            'campus' => Desk::collegeCity(),
            'intake' => Desk::yearLabel(),
            'callingWindow' => Desk::callingWindow(),
        ];
    }

    public function logout(Request $request)
    {
        $request->user()->update(['apiToken' => null]);

        return response()->json(['ok' => true]);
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

        return $row->failures >= 5 && $row->windowStart && $row->windowStart->gte($now->copy()->subMinutes(15));
    }

    private function fail(string $key, Carbon $now): void
    {
        $row = LoginThrottle::query()->find($key);
        $fresh = ! $row || ($row->windowStart && $row->windowStart->lt($now->copy()->subMinutes(15)));
        $failures = $fresh ? 1 : $row->failures + 1;
        LoginThrottle::query()->updateOrCreate(
            ['key' => $key],
            [
                'failures' => $failures,
                'windowStart' => $fresh ? $now : $row->windowStart,
                'lockedUntil' => $failures >= 5 ? $now->copy()->addMinutes(15) : null,
            ]
        );
    }
}
