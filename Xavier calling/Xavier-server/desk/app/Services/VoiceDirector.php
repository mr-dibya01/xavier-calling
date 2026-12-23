<?php

namespace App\Services;

/**
 * Turns a counsellor's written line into an emotion-aware performance while
 * keeping the original words untouched.
 *
 * The "expressive" variant is meant for neural voices that understand speech
 * direction tags (xAI Grok TTS): [pause], [long-pause], [breath], [chuckle],
 * <soft>, <emphasis>. The "plain" variant is the same sentence without tags
 * for engines that only read text.
 */
final class VoiceDirector
{
    /** Situations where the counsellor should sound gentle and reassuring. */
    private const RE_CARE = '/फीस|फ़ीस|माफ़|माफ|क्षमा|परेशान|परेशानी|चिंता|चिन्ता|घबरा|डर|दिक्कत|मुश्किल|तकलीफ|महंग|बजट|लोन|किश्त|EMI|रुपये|रुपए|पैसे|खर्च|समझ (?:नहीं )?(?:सकता|सकती|रही|रहा)|सहानुभूति|आराम से|ଟଙ୍କା|ଚିନ୍ତା|ମାଫ|ଅସୁବିଧା|ଟଣା|\b(?:fees?|fee structure|sorry|apolog\w*|cost|expensive|afford|budget|loan|emi|worry|worried|problem|trouble|hard time|understand)\b/iu';

    /** Warm, welcoming, appreciative lines. */
    private const RE_WARM = '/नमस्ते|नमस्कार|प्रणाम|राम राम|जय जगन्नाथ|हैलो|हेलो|शुभ|धन्यवाद|आभार|बहुत अच्छा|बहुत बढ़िया|स्वागत|खुशी|ज़रूर|जरूर|बिल्कुल|सही कहा|ଆଚ୍ଛା|ନମସ୍କାର|ଧନ୍ୟବାଦ|ଭଲ|\b(?:hello|hi|namaste|thank(?:s| you)?|welcome|congrat\w*|great|wonderful|excellent|awesome|glad|happy|of course|absolutely|certainly|sure)\b/iu';

    /** Sentences that calm the student down. */
    private const RE_REASSURE = '/चिंता (?:मत|न करें)|घबरा(?:इए|एं|या) (?:मत|न करें|न)|बिल्कुल (?:न )?चिंता|मैं (?:देख|संभाल|मदद)|हम (?:मदद|देख)|आपकी (?:पूरी )?मदद|सब (?:ठीक|अच्छा) (?:हो जाएगा|होगा)|कोई (?:बात|दिक्कत) नहीं|don\'?t worry|do not worry|no worries|i(?:\'ll| will) (?:help|take care|check|guide)|rest assured|we(?:\'ll| will) help/iu';

    /** Good news and celebration. */
    private const RE_EXCITED = '/बधाई|खुशखबरी|शानदार|जबरदस्त|कमाल|अद्भुत|क्या बात|वाह|खुशी हुई|congratulat\w*|amazing|fantastic|awesome|excellent|wonderful|exciting|can\'?t wait|so happy/iu';

    /** Written laughter that should become a real chuckle instead of being read out. */
    private const RE_LAUGH = '/हा(?:हा)+|ही(?:ही)+|hehe+|haha+|[\x{1F600}-\x{1F606}\x{1F60A}\x{1F923}]/iu';

    /** Facts worth stressing: money, percentages, scholarships, hostels, placement. */
    private const RE_EMPHASIS = '/₹\s?[\d,]+(?:\s?(?:रुपये|रुपए|हज़ार|हजार|लाख|करोड़))?|\d[\d,.]*\s?(?:रुपये|रुपए|हज़ार|हजार|लाख|प्रतिशत|%)|स्कॉलरशिप|छात्रवृत्ति|हॉस्टल|प्लेसमेंट|इंटर्नशिप|डिस्काउंट|scholarship|hostel|placement|internship|discount/iu';

    /** Connectors that open a new thought and deserve a longer breath. */
    private const RE_TOPIC_SHIFT = '/^(?:लेकिन|पर\s|अब\s|और हाँ|दूसरी बात|एक बात|साथ ही|also\b|but\b|now\b|one more thing|and\b)/iu';

    public static function language(string $text): string
    {
        // Explicit block ranges: \p{Oriya} also matches the shared danda (।, U+0964).
        if (preg_match('/[\x{0B00}-\x{0B7F}]/u', $text)) {
            return 'od';
        }
        if (preg_match('/[\x{0900}-\x{097F}]/u', $text)) {
            return 'hi';
        }
        if (preg_match('/[\x{0980}-\x{09FF}]/u', $text)) {
            return 'bn';
        }

        return 'en';
    }

    /** BCP-47 code for the expressive engine, or null when it cannot voice the language. */
    public static function expressiveLanguage(string $language): ?string
    {
        return match ($language) {
            'hi' => 'hi',
            'bn' => 'bn',
            'en' => 'auto',
            default => null,
        };
    }

    /** Clean readable text with markup, emojis and dashes normalised away. */
    public static function plain(string $text): string
    {
        $clean = preg_replace('/[*_`#]+/u', '', $text) ?? $text;
        $clean = preg_replace('/\s*[\x{2014}\x{2013}]\s*/u', ', ', $clean) ?? $clean;
        $clean = preg_replace('/[\x{1F000}-\x{1FAFF}\x{2600}-\x{27BF}\x{FE0F}\x{200D}]+/u', '', $clean) ?? $clean;
        $clean = str_replace(';', ',', $clean);
        $clean = preg_replace('/\s+/u', ' ', $clean) ?? $clean;
        $clean = preg_replace('/\s+([,।.!?])/u', '$1', $clean) ?? $clean;

        return trim(trim($clean), ',');
    }

    /**
     * @return array{plain:string,expressive:string,language:string,expressiveLanguage:?string,pace:float,pitch:float,temperature:float,emotion:string,careful:bool,warm:bool,question:bool,excited:bool}
     */
    public static function plan(string $text, bool $customer = false): array
    {
        $plain = self::plain($text);
        $language = self::language($plain);

        $flags = [
            'care' => (bool) preg_match(self::RE_CARE, $plain),
            'reassure' => (bool) preg_match(self::RE_REASSURE, $plain),
            'warm' => (bool) preg_match(self::RE_WARM, $plain),
            'excited' => (bool) preg_match(self::RE_EXCITED, $plain),
            'laugh' => (bool) preg_match(self::RE_LAUGH, $plain),
            'question' => (bool) preg_match('/[?？](?=\s|$)/u', $plain),
        ];
        $flags['soft'] = $flags['care'] || $flags['reassure'];

        [$pace, $pitch, $temperature] = self::prosody($flags, $customer);
        $expressiveLanguage = self::expressiveLanguage($language);

        return [
            'plain' => $plain,
            'expressive' => $plain === '' || $expressiveLanguage === null ? $plain : self::direct($plain, $flags),
            'language' => $language,
            'expressiveLanguage' => $expressiveLanguage,
            'pace' => $pace,
            'pitch' => $pitch,
            'temperature' => $temperature,
            'emotion' => self::emotion($flags, $customer),
            'careful' => $flags['soft'],
            'warm' => $flags['warm'],
            'question' => $flags['question'],
            'excited' => $flags['excited'],
        ];
    }

    private static function prosody(array $flags, bool $customer): array
    {
        if ($customer) {
            return $flags['question'] ? [1.02, 0.045, 0.76] : [1.04, 0.0, 0.69];
        }
        if ($flags['soft']) {
            return [0.94, -0.015, 0.62];
        }
        if ($flags['excited']) {
            return [1.0, 0.05, 0.84];
        }
        if ($flags['warm']) {
            return [0.99, 0.035, 0.82];
        }
        if ($flags['question']) {
            return [0.98, 0.03, 0.78];
        }

        return [0.98, 0.0, 0.74];
    }

    private static function emotion(array $flags, bool $customer): string
    {
        if ($customer) {
            return $flags['question'] ? 'curious' : 'neutral';
        }
        if ($flags['reassure']) {
            return 'reassuring';
        }
        if ($flags['care']) {
            return 'empathetic';
        }
        if ($flags['excited']) {
            return 'delighted';
        }
        if ($flags['warm']) {
            return 'warm';
        }
        if ($flags['question']) {
            return 'curious';
        }

        return 'calm';
    }

    private static function direct(string $plain, array $flags): string
    {
        $sentences = preg_split('/(?<=[।.!?])\s+/u', $plain, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $sentences = array_values(array_filter(array_map('trim', $sentences), fn ($s) => $s !== ''));
        if ($sentences === []) {
            return $plain;
        }

        $breathAt = self::breathIndex($sentences);
        $pieces = [];
        foreach ($sentences as $i => $sentence) {
            $tagged = self::directSentence($sentence, $i, $flags);
            if ($i === 0) {
                $pieces[] = $tagged;

                continue;
            }
            $previous = $sentences[$i - 1];
            $afterQuestion = (bool) preg_match('/[?？]$/u', $previous);
            $shift = (bool) preg_match(self::RE_TOPIC_SHIFT, $sentence);
            $separator = $afterQuestion || $shift ? ' [long-pause] ' : ' [pause] ';
            if ($breathAt === $i) {
                $separator = ' [breath] ';
            }
            $pieces[] = $separator.$tagged;
        }

        return implode('', $pieces);
    }

    /** Where to place one natural breath so long answers do not sound rushed. */
    private static function breathIndex(array $sentences): ?int
    {
        $count = count($sentences);
        if ($count < 2) {
            return null;
        }
        foreach ($sentences as $i => $sentence) {
            if ($i > 0 && mb_strlen($sentence) >= 85) {
                return $i;
            }
        }

        return $count >= 3 ? intdiv($count + 1, 2) : null;
    }

    private static function directSentence(string $sentence, int $index, array $flags): string
    {
        $sentence = trim($sentence);

        if ($flags['laugh'] && preg_match('/^(?:हा(?:हा)+|ही(?:ही)+|hehe+|haha+)[!.,।]*$/iu', $sentence)) {
            return '[chuckle]';
        }
        if ($flags['laugh']) {
            $sentence = preg_replace('/\s*(?:हा(?:हा)+|ही(?:ही)+|hehe+|haha+)[!.,।]*/iu', ' [chuckle]', $sentence) ?? $sentence;
        }

        $soft = preg_match(self::RE_CARE, $sentence) || preg_match(self::RE_REASSURE, $sentence);
        if ($soft && mb_strlen($sentence) <= 170) {
            return '<soft>'.$sentence.'</soft>';
        }

        $excited = (bool) preg_match(self::RE_EXCITED, $sentence);
        if ($excited && mb_strlen($sentence) <= 120) {
            return '<emphasis>'.$sentence.'</emphasis>';
        }

        if ($index === 0 && $flags['warm'] && mb_strlen($sentence) <= 32) {
            return '<emphasis>'.$sentence.'</emphasis>';
        }

        $stressed = preg_replace(self::RE_EMPHASIS, '<emphasis>$0</emphasis>', $sentence, 1, $hits);

        return $hits > 0 ? $stressed : $sentence;
    }
}
