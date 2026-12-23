<?php

namespace App\Http\Controllers;

use App\Models\Lead;
use App\Support\Desk;
use App\Support\VoiceGrant;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class LabController extends Controller
{
    public function index(Request $request)
    {
        $leads = $request->user()->scopeLeads()
            ->orderByDesc('updatedAt')
            ->limit(40)
            ->get(['id', 'name', 'phone', 'language', 'isTest']);

        $configured = rtrim((string) env('VOICE_PUBLIC_WSS', 'ws://127.0.0.1:4001'), '/');
        $host = strtolower((string) $request->getHost());
        if (in_array($host, ['127.0.0.1', 'localhost', '::1'], true)) {
            $internal = rtrim((string) env('VOICE_INTERNAL_HTTP', 'http://127.0.0.1:4001'), '/');
            $wsBase = preg_replace('/^http/i', 'ws', $internal) ?: 'ws://127.0.0.1:4001';
        } else {
            $wsBase = $configured;
        }

        return view('admin.lab', [
            'leads' => $leads,
            'wsBase' => $wsBase,
            'initialLeadId' => $request->query('leadId', $leads->first()?->id),
        ]);
    }

    public function token(Request $request)
    {
        $data = $request->validate(['leadId' => ['required', 'string']]);
        $lead = $request->user()->scopeLeads()->find($data['leadId']);
        if (! $lead) {
            return response()->json(['error' => 'Lead not found.'], 404);
        }
        try {
            $token = VoiceGrant::sign('lab', $request->user()->id, $lead->id, 600);
        } catch (\Throwable) {
            return response()->json(['error' => 'Voice lab is not configured.'], 500);
        }

        return response()->json(['token' => $token]);
    }

    public function storeLead(Request $request)
    {
        $data = $request->validate([
            'language' => ['required', 'in:OR,HI,EN,AUTO'],
        ]);
        $phone = null;
        for ($i = 0; $i < 8; $i++) {
            $candidate = '+918'.random_int(100000000, 999999999);
            if (! Lead::query()->where('phone', $candidate)->exists()) {
                $phone = $candidate;
                break;
            }
        }
        if (! $phone) {
            return response()->json(['error' => 'Could not create a lab lead.'], 500);
        }
        $lead = Lead::query()->create([
            'id' => Desk::id(),
            'name' => 'New student',
            'phone' => $phone,
            'language' => $data['language'],
            'source' => 'browser-lab',
            'consent' => false,
            'callbackOk' => false,
            'isTest' => true,
            'status' => 'NEW',
            'score' => 'UNQUALIFIED',
            'ownerId' => $request->user()->isAdmin() ? null : $request->user()->counsellorId,
            'createdAt' => Carbon::now(),
            'updatedAt' => Carbon::now(),
        ]);

        return response()->json(['id' => $lead->id, 'phone' => $lead->phone]);
    }
}
