<?php

namespace App\Services;

final class ContactName
{
    // Only accept a self-introduction or a direct answer to a name question.
    public static function answer(string $text, bool $asked = false): ?string
    {
        $text = trim($text);
        $explicit = preg_match('/^(?:my (?:full )?name is|mera (?:(?:pura|poora) )?na+m|मेरा (?:पूरा )?नाम|ମୋ ନାଁ|ମୋ ନାମ|mo naam?)\s+(.+)$/iu', $text, $m);
        if (! $explicit && ! $asked) {
            return null;
        }
        $candidate = trim(preg_replace('/\s+(?:hai|है|hoon|hu)$/iu', '', rtrim($m[1] ?? $text, '.।! ')));
        if (! preg_match("/^[\p{L}][\p{L}\p{M}'’-]*(?:\s+[\p{L}][\p{L}\p{M}'’-]*){0,3}$/uD", $candidate)
            || mb_strlen($candidate) > 60
            || preg_match('/\b(hi|hello|namaste|yes|no|nope|ok|okay|please|tell|me|i|am|my|is|name|naam|mera|hai|kya|haan|nahi|nahin|not|share|skip|thanks?|thank|you|what|want|interested|admission|details|course|fees?|hostel|call|brochure|diploma|bhm|from|and|send|later|student|sir|madam|stop|good|morning|evening|how|are|fine|bhai|batao|chahiye|help|contact|why|where|when|who|busy|sorry|wrong|number|price|location|college|scholarship|placement|eligibility)\b|नहीं|नही|नमस्ते|ନାହିଁ|ନମସ୍କାର/iu', $candidate)) {
            return null;
        }
        $english = \App\Support\Desk::englishName($candidate);
        return Copy::isPlaceholderName($english) ? null : $candidate;
    }

    public static function fromCall(array $turns): ?string
    {
        $asked = false;
        $names = [];
        foreach ($turns as $turn) {
            if (! is_array($turn)) continue;
            $text = (string) ($turn['text'] ?? '');
            if (($turn['speaker'] ?? '') === 'user') {
                $name = self::answer($text, $asked);
                if ($name) $names[mb_strtolower($name)] = $name;
            }
            $asked = ($turn['speaker'] ?? '') === 'agent'
                && preg_match('/your (?:full )?name|aapka (?:(?:pura|poora) )?naam|आपका (?:पूरा )?नाम|ଆପଣଙ୍କ (?:ପୂରା )?ନାମ/iu', $text);
        }
        return count($names) === 1 ? reset($names) : null;
    }
}

