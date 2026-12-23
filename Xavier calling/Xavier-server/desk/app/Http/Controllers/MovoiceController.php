<?php

namespace App\Http\Controllers;

use App\Models\MovoiceCall;
use App\Services\Movoice;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

class MovoiceController extends Controller
{
    public function start(Request $request, string $id, Movoice $client)
    {
        $lead = $request->user()->scopeLeads()->findOrFail($id);
        if (! $lead->consent) {
            return back()->withErrors(['movoice' => 'Call consent is required.']);
        }
        if (! Movoice::ready() || ! Schema::hasTable('movoice_calls')) {
            return back()->withErrors(['movoice' => 'Complete Movoice setup before calling.']);
        }
        $lock = Cache::lock('movoice-dial:'.$id, 300);
        if (! $lock->get()) {
            return back()->withErrors(['movoice' => 'A call request is already in progress.']);
        }
        try {
            if (MovoiceCall::where('lead_id', $id)->where('status', 'initiated')->where('created_at', '>', now()->subMinutes(2))->exists()) {
                return back()->withErrors(['movoice' => 'Call already initiated. Refresh the call history shortly.']);
            }
            try {
                $data = $client->startCall($lead);
            } catch (RuntimeException $e) {
                return back()->withErrors(['movoice' => $e->getMessage()]);
            }
            try {
                MovoiceCall::record($data, initiated: true);
            } catch (\Throwable) {
                return back()->withErrors(['movoice' => 'Call may have started. Check Movoice before dialing again.']);
            }

            if ($request->routeIs('connect.ai')) {
                return back()->with('status', 'Movoice call initiated. Refresh history for updates.');
            }
            return redirect('/employee/leads/'.$id.'#ai-calls')->with('status', 'Movoice call initiated.');
        } finally {
            $lock->release();
        }
    }

    public function status(Request $request, string $id, Movoice $client)
    {
        $request->user()->scopeLeads()->findOrFail($id);
        $active = MovoiceCall::syncActive($client, leadId: $id);
        $current = $active->first();

        return response()->json([
            'active' => $current !== null,
            'callId' => $current?->movoice_call_id,
            'callStatus' => $current?->status ?? 'completed',
            'orbState' => MovoiceCall::orbStateForStatus($current?->status),
        ]);
    }

    public function webhook(Request $request)
    {
        $raw = $request->getContent();
        if (! Movoice::signed((string) $request->header('X-Movoice-Timestamp'), (string) $request->header('X-Movoice-Signature'), $raw)) {
            return response('Invalid signature', 401);
        }
        $event = json_decode($raw, true);
        if (! is_array($event)) {
            return response('Invalid JSON', 400);
        }
        if (($event['event'] ?? null) === 'call.completed') {
            if (! is_string($event['id'] ?? null) || blank($event['id']) || strlen($event['id']) > 191) {
                return response('Invalid call ID', 400);
            }
            MovoiceCall::record($event);
        }

        return response('OK', 200);
    }
}
