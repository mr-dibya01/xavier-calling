<?php

namespace App\Services;

final class TranscriptAudio
{
    public static function path(string $callId, array $lines): string
    {
        $hash = hash('sha256', 'delivery-1|'.$callId.'|'.json_encode($lines, JSON_THROW_ON_ERROR));
        return storage_path('app/private/transcript-audio/'.$hash);
    }

    public static function prepared(string $callId, array $lines): ?array
    {
        $dir = self::path($callId, $lines);
        if (!is_file("$dir/audio.wav") || !is_file("$dir/timing.json")) return null;
        $times = json_decode(file_get_contents("$dir/timing.json"), true);
        return is_array($times) && count($times) === count($lines) ? $times : null;
    }
}
