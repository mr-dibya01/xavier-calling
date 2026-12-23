<?php

namespace App\Http\Controllers;

use App\Models\Call;
use App\Models\MovoiceCall;
use App\Services\CallVoice;
use App\Services\TranscriptAudio;
use Illuminate\Http\Request;

class TranscriptController extends Controller
{
    public function movoice(Request $request, string $id, string $call, int $line)
    {
        $request->user()->scopeLeads()->findOrFail($id);
        $record = MovoiceCall::where('lead_id', $id)->findOrFail($call);

        return $this->read($record->transcript ?? [], $line, $request);
    }

    public function playback(Request $request, string $id, string $call)
    {
        $request->user()->scopeLeads()->findOrFail($id);
        $record = MovoiceCall::where('lead_id', $id)->findOrFail($call);
        $lines = CallVoice::readableLines($record->transcript ?? []);
        abort_unless(TranscriptAudio::prepared($record->getKey(), $lines), 404);

        return response()->file(TranscriptAudio::path($record->getKey(), $lines).'/audio.wav', [
            'Content-Type' => 'audio/wav',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function call(Request $request, string $id, int $line)
    {
        $record = Call::query()->visibleTo($request->user())->findOrFail($id);

        return $this->read($record->turns->sortBy('createdAt'), $line, $request);
    }

    private function read(iterable $turns, int $line, Request $request)
    {
        $lines = CallVoice::readableLines($turns);
        abort_unless(isset($lines[$line]), 404);
        $clip = app(CallVoice::class)->narrate($lines[$line]['text'], (string) $lines[$line]['speaker'], $request->boolean('preferLocalVoice'));
        if (! $clip && $request->boolean('preferLocalVoice')) {
            $clip = app(CallVoice::class)->narrate($lines[$line]['text'], (string) $lines[$line]['speaker']);
        }
        if (! $clip) {
            return response()->json(['error' => 'Voice unavailable. Please retry.'], 503);
        }

        return response($clip[0], 200, [
            'Content-Type' => $clip[1],
            'X-Reader-Voice' => $clip[2],
            'Cache-Control' => 'private, no-store',
        ]);
    }
}


