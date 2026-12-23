<?php

namespace App\Support;

class VoiceGrant
{
    public static function sign(string $purpose, string $sub, string $leadId, int $ttlSec): string
    {
        $secret = self::secret();
        $payload = json_encode([
            'purpose' => $purpose,
            'sub' => $sub,
            'leadId' => $leadId,
            'exp' => time() + $ttlSec,
        ], JSON_UNESCAPED_SLASHES);
        if (! is_string($payload)) {
            throw new \RuntimeException('Could not sign the voice grant.');
        }
        $body = self::b64($payload);
        $sig = self::b64(hash_hmac('sha256', $body, $secret, true));

        return $body.'.'.$sig;
    }

    private static function secret(): string
    {
        $value = (string) env('VOICE_INTERNAL_SECRET', '');
        if (strlen($value) < 16 || in_array($value, ['replace-with-another-long-random-string', 'dev-only-change-me'], true)) {
            throw new \RuntimeException('VOICE_INTERNAL_SECRET must be set on the server before issuing voice grants.');
        }

        return $value;
    }

    private static function b64(string $raw): string
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }
}
