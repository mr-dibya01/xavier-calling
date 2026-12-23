<?php

namespace App\Services;

final class CourseFees
{
    public static function sheet(): array
    {
        return json_decode(file_get_contents(resource_path('admissions/fees.json')), true, flags: JSON_THROW_ON_ERROR);
    }

    public static function money(int $amount): string
    {
        return '₹'.($amount >= 100000 ? intdiv($amount, 100000).',' : '').number_format($amount % 100000);
    }

    public static function summary(array $selected = [], string $language = 'en', bool $admissionOnly = false): string
    {
        $sheet = self::sheet();
        $lines = [];
        foreach ($sheet['programmes'] as $course) {
            if ($admissionOnly || ($selected && ! in_array($course['code'], $selected, true))) {
                continue;
            }
            $lines[] = $course['name'].(! empty($course['duration']) && $course['code'] === 'BHM' ? " ({$course['duration']})" : '').' — '.self::money($course['amount']);
        }
        $amount = self::money($sheet['admission']);
        $lines[] = match ($language) {
            'hi' => "हर कोर्स में एडमिशन के समय {$amount} देने हैं।",
            'hinglish' => "Har course mein admission ke time {$amount} dene hain.",
            'or' => "ସବୁ କୋର୍ସ ପାଇଁ ଆଡମିଶନ ସମୟରେ {$amount} ଦେବାକୁ ହେବ।",
            'roman_or' => "Sabu course pain admission samayare {$amount} debaku heba.",
            default => "Due at admission for any course — {$amount}",
        };

        return implode("\n", $lines);
    }

    public static function whatsapp(string $text, ?string $interest, string $mode): ?string
    {
        if (preg_match('/\b(stop|unsubscribe|refund|scholarship|upi|payment link|call me|callback|not interested|brochure|catalogue?|counsellor|human|salary)\b|कॉल करो|नहीं लेना|nahi lena|nehi lena/ui', $text)) {
            return null;
        }
        if (preg_match('/hostel|mess fee|हॉस्टल|ହଷ୍ଟେଲ/ui', $text) && ! preg_match('/course fee|tuition|fee.*(?:and|aur|&).*hostel/ui', $text)) {
            return null;
        }
        $admission = preg_match('/admission|एडमिशन|ଆଡମିଶନ/ui', $text);
        $courses = static function (string $input): array {
            $s = preg_replace('/\bp\.?\s*g\.?\s*(?:d\.?\s*h\.?\s*m|diploma|in\s+hotel(?:\s+management)?|hotel(?:\s+management)?)|post[\s-]*graduate(?:\s+(?:diploma|in\s+hotel(?:\s+management)?))?|पी\s*जी(?:\s*(?:डिप्लोमा|होटल(?:\s*मैनेजमेंट)?))?|ପି\s*ଜି(?:\s*(?:ଡିପ୍ଲୋମା|ହୋଟେଲ(?:\s*ମ୍ୟାନେଜମେଣ୍ଟ)?))?/ui', ' ', $input, -1, $pg);

            return array_keys(array_filter([
                'MHM' => preg_match('/\bm\.?\s*h\.?\s*m\b|\bmasters?\b|मास्टर|एम\s*एच\s*एम|ମାଷ୍ଟର|ଏମ୍?\s*ଏଚ୍?\s*ଏମ୍?/ui', $s),
                'BHM' => preg_match('/\bb\.?\s*h\.?\s*m\b|bachelor|बैचलर|बी\s*एच\s*एम|ବ୍ୟାଚେଲର|ବି\s*ଏଚ୍?\s*ଏମ୍?/ui', $s),
                'PG Diploma' => $pg,
                'Diploma' => preg_match('/\bd\.?\s*h\.?\s*m\b|\bdiploma\b|डिप्लोमा|ଡିପ୍ଲୋମା/ui', $s),
            ]));
        };
        $selected = $courses($text);
        if (! preg_match('/\b(fees?|fess|fis|feez|tuition|kharcha|paise?|paisa|cost|price|charges?|tanka)\b|फ़?ीस|शुल्क|खर्च|पैस|ଫି|ଟଙ୍କା|ଖର୍ଚ୍ଚ/ui', $text)
            && ! (($admission || $selected || preg_match('/course/ui', $text)) && preg_match('/how much|kitn|kete|amount|कितन|କେତେ|pay/ui', $text))) {
            return null;
        }
        $only = $admission && ! preg_match('/course fee|total|tuition|all courses|कोर्स की फीस/ui', $text)
            && (! $selected || preg_match('/admission (fee|time|ke time)|at admission|deposit/ui', $text));
        if (! $selected && ! preg_match('/\ball\b|sab|sare|saare|each|every|सभी|सब|ସବୁ/ui', $text)) {
            $selected = $courses((string) $interest);
        }
        $mode = match (true) {
            (bool) preg_match('/\p{Devanagari}/u', $text) => 'hi',
            (bool) preg_match('/[\x{0B00}-\x{0B7F}]/u', $text) => 'or',
            (bool) preg_match('/\b(kete|tanka|kana|achhi)\b/i', $text) => 'roman_or',
            (bool) preg_match('/\b(ka|ki|ke|kitna|kitni|hai|batao|sab|lagega|dena)\b/i', $text) => 'hinglish',
            default => $mode,
        };

        return self::summary($selected, $mode, $only);
    }

    public static function callInstructions(): string
    {
        return "When asked about course fees, answer directly in the caller's language. Give the requested course fee, or all four if unspecified. Always mention the amount payable at admission. These are course fees, not annual prices. Do not add or subtract the admission amount, invent instalments, or request payment. PG in Hotel Management is distinct from Diploma.\n".self::summary()."\n".self::scholarshipSummary();
    }

    public static function scholarshipSummary(): string
    {
        $parts = [];
        foreach (self::sheet()['programmes'] as $course) {
            $s = $course['scholarship'] ?? null;
            if (! is_array($s) || empty($s['amount'])) {
                continue;
            }
            $amt = self::money((int) $s['amount']);
            $parts[] = isset($s['threshold']) && $s['threshold'] !== null
                ? "{$course['name']}: {$s['threshold']}% or above → {$amt}"
                : "{$course['name']}: {$amt}";
        }

        return $parts ? 'Scholarships (confirmed by counsellor): '.implode('; ', $parts).'.' : '';
    }
}
