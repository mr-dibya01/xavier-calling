<?php

namespace App\Http\Middleware;

use App\Services\FollowUpSchedule;
use Closure;
use Illuminate\Http\Request;

class CounsellorOnly
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        abort_unless($user->role === 'COUNSELLOR' && $user->approved && $user->counsellorId
            && $user->canAccess('desk.leads') && ! $request->session()->has('staff_view')
            && $user->counsellor()->exists(), 403);

        if ($request->routeIs('connect.ai')) {
            $lead = $user->scopeLeads()->findOrFail($request->route('id'));
            abort_unless(FollowUpSchedule::eligible($lead), 403);
        }
        if ($request->is('counsellor/reminders')) {
            // Personal tasks never opt into automated outreach.
            $request->merge(['autoCall' => false]);
        }
        $response = $next($request);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }
}
