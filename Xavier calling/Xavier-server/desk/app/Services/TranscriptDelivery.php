<?php

namespace App\Services;

final class TranscriptDelivery
{
    // Change delivery only. Keep the speaker's words and the stored text intact.
    public static function plan(string $text, bool $customer): array
    {
        $plan = VoiceDirector::plan($text, $customer);

        return [
            'plain' => self::punctuate($plan['plain']),
            'expressive' => $plan['expressive'],
            'pace' => $plan['pace'],
            'pitch' => $plan['pitch'],
            'temperature' => $plan['temperature'],
            'language' => $plan['expressiveLanguage'],
        ];
    }

    public static function pause(array $previous, array $current): int
    {
        if ($previous['speaker'] === $current['speaker']) return 120;
        return preg_match('/[?？]$/u', trim($previous['text'])) ? 355 : 245;
    }

    /**
     * Give the reader sensible punctuation: the stored transcript uses a plain
     * danda everywhere, so greetings get an exclamation and questions a
     * question mark. Words are never changed.
     */
    private static function punctuate(string $text): string
    {
        $sentences = preg_split('/(?<=[।.!?])\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $out = [];
        foreach ($sentences as $index => $sentence) {
            $sentence = trim($sentence);
            if (! str_ends_with($sentence, '।')) {
                $out[] = $sentence;

                continue;
            }
            $stem = mb_substr($sentence, 0, -1);
            $greeting = $index === 0
                && preg_match('/^(?:नमस्ते|नमस्कार|प्रणाम|हैलो|हेलो|नमस्कार|hello|hi|namaste|good\s(?:morning|afternoon|evening))(?=\s|$)/iu', $stem);
            $question = preg_match('/^(?:क्या|कैसे|कैसी|कैसा|कहाँ|कहां|कब|कौन|कितना|कितनी|कितने|क्यों|किस|किसे|किसका|किसकी|किसके)(?=\s|$)/u', $stem)
                || preg_match('/^(?:what|where|when|who|whom|whose|which|why|how|is|are|am|was|were|do|does|did|can|could|will|would|shall|should|may|might)(?=\s|$)/iu', $stem);
            $out[] = $stem.($greeting ? '!' : ($question ? '?' : '।'));
        }

        return implode(' ', $out);
    }
}
