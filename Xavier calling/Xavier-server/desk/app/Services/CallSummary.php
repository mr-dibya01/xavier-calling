<?php

namespace App\Services;

use App\Models\Call;
use App\Models\Lead;
use App\Models\MovoiceCall;
use Illuminate\Support\Collection;

class CallSummary
{
    /**
     * Build a short, note-style summary of what the student actually wants
     * from a Movoice AI call (uses stored summary if present, otherwise derives from transcript).
     */
    public static function forMovoiceCall(MovoiceCall $call): string
    {
        $stored = trim((string) $call->summary);
        if ($stored !== '') {
            return $stored;
        }

        $turns = is_array($call->transcript) ? $call->transcript : [];

        return self::fromTranscript($turns, (string) $call->status, $call->duration_seconds);
    }

    /**
     * Build a short, note-style summary for a regular Call record.
     */
    public static function forVoiceCall(Call $call): string
    {
        $turns = $call->relationLoaded('turns')
            ? $call->turns->map(fn ($t) => [
                'speaker' => strtolower((string) $t->speaker) === 'agent' ? 'agent' : 'user',
                'text' => (string) $t->text,
            ])->all()
            : [];

        $fromTurns = $turns !== [] ? self::fromTranscript($turns, (string) $call->status, $call->durationSec) : '';
        $stored = trim((string) $call->summary);

        if ($fromTurns !== '' && ! str_starts_with($fromTurns, 'No speech')) {
            return $fromTurns;
        }

        return $stored !== '' ? $stored : ($fromTurns !== '' ? $fromTurns : 'No call summary yet.');
    }

    /**
     * Build a short, note-style summary for the whole Lead (what the student wants overall).
     */
    public static function forLead(Lead $lead, ?iterable $movoiceCalls = null, ?Collection $messages = null): string
    {
        $parts = [];

        // 1. Primary goal / course interest
        if ($lead->interested === false || $lead->status === 'NOT_INTERESTED') {
            $parts[] = 'Not interested in admission right now';
        } elseif ($lead->status === 'ENROLLED') {
            $parts[] = 'Enrolled'.($lead->courseInterest ? ' in '.$lead->courseInterest : '');
        } elseif ($lead->courseInterest) {
            $parts[] = ($lead->interested ? 'Wants admission in ' : 'Enquiring about ').$lead->courseInterest;
        } elseif ($lead->interested) {
            $parts[] = 'Interested in hotel management admission';
        } else {
            $parts[] = 'Admission enquiry (course not confirmed yet)';
        }

        // 2. Latest call insight (Movoice AI call or regular voice call)
        $movoiceItems = $movoiceCalls instanceof \Illuminate\Contracts\Pagination\Paginator
            ? $movoiceCalls->items()
            : ($movoiceCalls ?? []);
        $latestMovoice = collect($movoiceItems)->first(fn ($c) => $c instanceof MovoiceCall && $c->status === 'completed');
        $latestVoice = $lead->relationLoaded('calls') ? $lead->calls->first() : null;

        if ($latestMovoice) {
            $callNote = self::forMovoiceCall($latestMovoice);
            if ($callNote !== '' && ! str_starts_with($callNote, 'Call connected') && ! str_starts_with($callNote, 'No speech')) {
                $parts[] = 'Latest AI call: '.rtrim($callNote, '.');
            }
        } elseif ($latestVoice) {
            $callNote = self::forVoiceCall($latestVoice);
            if ($callNote !== '' && ! str_starts_with($callNote, 'No call summary')) {
                $parts[] = 'Latest call: '.rtrim($callNote, '.');
            }
        }

        // 3. Key practical details (city / visit / next step)
        $extras = [];
        if ($lead->visitRequested) {
            $extras[] = 'wants campus visit'.($lead->visitWhen ? ' ('.$lead->visitWhen.')' : '');
        }
        if ($lead->budgetComfort && strtolower((string) $lead->budgetComfort) !== 'comfortable') {
            $extras[] = 'fee concern: '.$lead->budgetComfort;
        }
        if ($lead->parentDecision === 'no') {
            $extras[] = 'parents not convinced yet';
        }
        if ($extras !== []) {
            $parts[] = ucfirst(implode(', ', $extras));
        }

        return implode('. ', $parts).'.';
    }

    /**
     * Derive a concise, human-readable summary from raw transcript turns.
     *
     * @param  array<int, array<string, mixed>>  $turns
     */
    public static function fromTranscript(array $turns, string $status = 'completed', ?int $durationSeconds = null): string
    {
        $userTexts = [];
        foreach ($turns as $turn) {
            $speaker = strtolower(trim((string) ($turn['speaker'] ?? '')));
            $text = trim((string) ($turn['text'] ?? ''));
            if ($text === '' || str_starts_with($text, '__FLOW_STATE__:')) {
                continue;
            }
            if (in_array($speaker, ['user', 'customer', 'student'], true)) {
                $userTexts[] = $text;
            }
        }

        if ($userTexts === []) {
            if ($durationSeconds !== null && $durationSeconds <= 10) {
                return "Call connected ({$durationSeconds}s) — student did not speak / hung up early.";
            }

            return 'No speech captured from the student on this call.';
        }

        $joined = implode(' ', $userTexts);
        $lower = mb_strtolower($joined, 'UTF-8');

        // Detect course
        $course = null;
        if (preg_match('/\bp\.?\s*g\.?\s*(?:diploma|in\s+hotel|hotel)?|post[\s-]*graduate|पी\s*जी|ପି\s*ଜି/iu', $joined)) {
            $course = 'PG in Hotel Management';
        } elseif (preg_match('/master|\bm\.?\s*h\.?\s*m\b|मास्टर|ମାଷ୍ଟର/iu', $joined)) {
            $course = 'Master of Hotel Management';
        } elseif (preg_match('/bachelor|bhm|बैचलर|ବ୍ୟାଚେଲର/iu', $joined)) {
            $course = 'Bachelor of Hotel Management';
        } elseif (preg_match('/diploma|डिप्लोमा|ଡିପ୍ଲୋମା/iu', $joined)) {
            $course = 'Diploma in Hotel Management';
        } elseif (preg_match('/hotel management|होटल मैनेजमेंट|ହୋଟେଲ/iu', $joined)) {
            $course = 'Hotel Management';
        }

        // Detect intent
        $intent = null;
        if (preg_match('/not interested|nahi chahiye|don\'t call|mat karo|ନାହିଁ|ନାଇଁ/iu', $joined) && ! preg_match('/admission|एडमिशन|ଆଡମିଶନ/iu', $joined)) {
            $intent = 'Not interested right now';
        } elseif (preg_match('/admission|admit|join|enroll|एडमिशन|दाखिला|ଆଡମିଶନ/iu', $joined)) {
            $intent = 'Wants admission';
        } elseif (preg_match('/visit|campus|आना|कैंपस|କ୍ୟାମ୍ପସ/iu', $joined)) {
            $intent = 'Wants to visit campus';
        } elseif (preg_match('/call later|baad mein|busy|बाद में|ପରେ/iu', $joined)) {
            $intent = 'Asked to call back later';
        }

        // Detect topics asked
        $topics = [];
        if (preg_match('/fee|fees|cost|paisa|kitna|फीस|पैसा|ଫି/iu', $joined)) {
            $topics[] = 'fees';
        }
        if (preg_match('/hostel|room|stay|हॉस्टल|ହୋଷ୍ଟେଲ/iu', $joined)) {
            $topics[] = 'hostel';
        }
        if (preg_match('/duration|kitne saal|year|साल|ବର୍ଷ/iu', $joined)) {
            $topics[] = 'duration';
        }
        if (preg_match('/eligibility|12th|marks|percent|योग्यता|ଯୋଗ୍ୟତା/iu', $joined)) {
            $topics[] = 'eligibility';
        }
        if (preg_match('/placement|job|salary|नौकरी|ପ୍ଲେସମେଣ୍ଟ/iu', $joined)) {
            $topics[] = 'placements';
        }
        if (preg_match('/brochure|pdf|whatsapp|details|ब्रोशर|ବିବରଣୀ/iu', $joined)) {
            $topics[] = 'brochure/details';
        }

        $chunks = [];
        if ($intent !== null) {
            $chunks[] = $course ? "{$intent} in {$course}" : $intent;
        } elseif ($course !== null) {
            $chunks[] = "Enquired about {$course}";
        } else {
            $chunks[] = 'Spoke with AI assistant';
        }

        if ($topics !== []) {
            $chunks[] = 'asked about '.implode(', ', $topics);
        }

        // If we only have generic fallback and short user lines, include a concise snippet of what they said
        if ($intent === null && $course === null && $topics === []) {
            $snippet = mb_substr($joined, 0, 90, 'UTF-8');
            if (mb_strlen($joined, 'UTF-8') > 90) {
                $snippet .= '…';
            }

            return "Student said: \"{$snippet}\"";
        }

        return ucfirst(implode(' — ', $chunks)).'.';
    }
}
