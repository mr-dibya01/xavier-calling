<?php

namespace App\Http\Controllers;

use App\Models\DialJob;
use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\Note;
use App\Models\WhatsAppMessage;
use App\Services\Copy;
use App\Services\Flow;
use App\Services\Intake;
use App\Services\WhatsApp;
use App\Support\Desk;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class WebhookController extends Controller
{
    private const STATE_PREFIX = "Call enquiry whatsapp-state\n";

    private const SUMMARY_PREFIX = "WhatsApp counselling\n";

    private const PROTECTED_PHONES = [
        '+919800000005',
        '+919000011111',
        '+919348148310',
    ];

    private const PROTECTED_IDS = [
        'lead_priyanka',
        'c586cc22945ff4b8762256c96',
        'cmvc3gcw60004fvyol1g1bryz',
    ];

    public function facebook(Request $request)
    {
        if ($request->isMethod('get')) {
            return $this->challenge($request, (string) env('FACEBOOK_WEBHOOK_TOKEN', ''));
        }
        if (! $this->tokenOk($request, (string) env('FACEBOOK_WEBHOOK_TOKEN', ''))) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        return $this->ingest($request, 'facebook');
    }

    public function google(Request $request)
    {
        if ($request->isMethod('get')) {
            return $this->challenge($request, (string) env('GOOGLE_WEBHOOK_TOKEN', ''));
        }
        if (! $this->tokenOk($request, (string) env('GOOGLE_WEBHOOK_TOKEN', ''))) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        return $this->ingest($request, 'google');
    }

    public function whatsapp(Request $request)
    {
        if ($request->isMethod('get')) {
            return $this->challenge($request, (string) env('WHATSAPP_WEBHOOK_VERIFY_TOKEN', ''));
        }
        if (! $this->tokenOk($request, (string) env('WHATSAPP_WEBHOOK_VERIFY_TOKEN', ''))) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        // Ignore delivery/read status callbacks that carry no inbound student message
        $hasStatuses = is_array($request->input('entry.0.changes.0.value.statuses')) && $request->input('entry.0.changes.0.value.statuses') !== [];
        $hasMessages = is_array($request->input('entry.0.changes.0.value.messages')) && $request->input('entry.0.changes.0.value.messages') !== [];
        if ($hasStatuses && ! $hasMessages && ! $request->filled('text') && ! $request->filled('message') && ! $request->filled('body')) {
            return response()->json(['ok' => true, 'ignored' => 'status']);
        }

        $phone = Intake::phone($request->input('phone') ?: $this->metaPhone($request));
        $businessPhone = Intake::phone((string) $request->input('entry.0.changes.0.value.metadata.display_phone_number', ''));
        if (! $phone || ($businessPhone && $businessPhone === $phone)) {
            return response()->json(['ok' => true, 'ignored' => true]);
        }

        if (in_array($phone, self::PROTECTED_PHONES, true)) {
            Log::info('WhatsApp inbound skipped: protected number');
            return response()->json(['ok' => true, 'protected' => true]);
        }

        $text = $this->inboundText($request);
        $button = trim((string) ($request->input('button') ?: ''));
        if ($button === '' && ! $request->boolean('reply') && $text === '') {
            return response()->json(['ok' => true, 'ignored' => 'empty']);
        }

        $wamid = $this->messageId($request);
        $profileName = $this->cleanProfileName((string) $request->input('entry.0.changes.0.value.contacts.0.profile.name', ''));

        return $this->withPhoneLock($phone, function () use ($request, $phone, $text, $button, $wamid, $profileName) {
            $lead = Lead::query()->where('phone', $phone)->first();
            if ($lead && $this->isProtectedLead($lead)) {
                Log::info('WhatsApp inbound skipped: protected lead');
                return response()->json(['ok' => true, 'protected' => true]);
            }

            if (! $lead) {
                $created = Intake::receive([
                    'name' => 'WhatsApp student',
                    'phone' => $phone,
                    'consent' => true,
                    'source' => 'whatsapp',
                    'language' => 'AUTO',
                ]);
                if (! $created['ok']) {
                    return response()->json(['ok' => true, 'ignored' => true]);
                }
                $lead = $created['lead'];
            } elseif (str_starts_with(trim((string) $lead->getRawOriginal('name')), '~')) {
                $lead->update(['name' => 'WhatsApp student', 'updatedAt' => Carbon::now()]);
                $lead->refresh();
            }

            [$stateNote, $state] = $this->loadWhatsAppState($lead);
            $effectiveText = $text !== '' ? $text : $button;
            $dedupKey = $wamid !== ''
                ? 'id:'.$wamid
                : 'fp:'.sha1(strtolower(trim($effectiveText)).'|'.(string) floor(time() / 15));

            $processed = array_values(array_filter((array) ($state['processedIds'] ?? []), 'is_string'));
            if (in_array($dedupKey, $processed, true)) {
                return response()->json(['ok' => true, 'duplicate' => true]);
            }

            if ($this->isOptOut($text) || $this->isOptOut($button)) {
                $lead->update(['consent' => false, 'updatedAt' => Carbon::now()]);
                DialJob::query()->where('leadId', $lead->id)->where('status', 'PENDING')->update([
                    'status' => 'CANCELLED',
                    'lastError' => 'Student opted out',
                ]);
                $state['processedIds'] = array_slice([...$processed, $dedupKey], -50);
                $this->saveWhatsAppState($lead, $stateNote, $state);

                return response()->json(['ok' => true, 'optOut' => true]);
            }

            // Synchronize staff takeover / resume tags from counsellor notes
            $state = $this->syncStaffHandoverState($lead, $state);

            // Show "typing…" in the student's chat until Priya's reply goes out.
            $wamid !== '' && WhatsApp::showTyping($wamid);

            $turn = $this->runAgentTurn($effectiveText, $button, $profileName, $lead, $state);
            $nextState = is_array($turn['nextState'] ?? null) ? $turn['nextState'] : $state;
            $nextState['processedIds'] = array_slice([...$processed, $dedupKey], -50);
            $nextState['lastInboundAt'] = Carbon::now()->toIso8601String();

            if (! empty($turn['paused'])) {
                $this->saveWhatsAppState($lead, $stateNote, $nextState);
                if (! empty($turn['summaryNote']) && is_string($turn['summaryNote'])) {
                    $this->upsertSummaryNote($lead, $turn['summaryNote']);
                }

                return response()->json(['ok' => true, 'paused' => true]);
            }

            // A profile handle or generated guess is not a confirmed identity.
            $pendingName = Copy::isPlaceholderName($lead->name);
            $answer = \App\Services\ContactName::answer($text, ! empty($state['awaitingFullName']));
            $nextState['awaitingFullName'] = false;
            $nextState['askedFullName'] = ! empty($state['askedFullName']);
            unset($turn['leadPatch']['name']);
            if ($answer && ($pendingName || preg_match('/^(my (full )?name is|mera (pura )?na+m|मेरा (पूरा )?नाम|ମୋ ନା|mo naa)/iu', trim($text)))) {
                $turn['leadPatch']['name'] = $answer;
            } elseif ($pendingName && ! $nextState['askedFullName'] && ! empty($turn['reply'])
                && empty($turn['markNotInterested']) && empty($turn['handover']['requested'])
                && in_array($turn['intent'] ?? '', ['greeting', 'casual', 'admission_interest'], true)
                && ! preg_match('/skip|not share|nahi|नहीं|ନାହିଁ/iu', $text)) {
                $question = match ($nextState['langMode'] ?? 'hinglish') {
                    'hi' => 'आपका पूरा नाम क्या है?',
                    'en' => 'May I have your full name?',
                    'or' => 'ଆପଣଙ୍କ ପୂରା ନାମ କଣ?',
                    'roman_or' => 'Aapananka pura naa kana?',
                    default => 'Aapka poora naam kya hai?',
                };
                $intro = trim(preg_replace('/[^.!।?\n]*\?\s*$/u', '', $turn['reply']));
                if ($intro === '' && empty($state['greeted'])) {
                    $intro = "Namaste! Main Muskan hoon, ".Desk::collegeName()." ki admission assistant.";
                }
                $turn['reply'] = trim($intro.' '.$question);
                $nextState['askedFullName'] = $nextState['awaitingFullName'] = true;
                $last = array_key_last($nextState['history'] ?? []);
                if ($last !== null && $nextState['history'][$last]['role'] === 'assistant') {
                    $nextState['history'][$last]['content'] = $turn['reply'];
                }
            }

            $wasScore = (string) $lead->score;

            if (! empty($turn['markNotInterested'])) {
                Flow::markNotInterested($lead);
            } else {
                $this->applyLeadPatch($lead, (array) ($turn['leadPatch'] ?? []));
            }
            $lead->refresh();

            // Book campus visit & manual counsellor follow-up (autoCall always false)
            if (! empty($turn['requestVisit']['requested'])) {
                Flow::ensureVisit($lead);
                $whenNote = trim((string) ($turn['requestVisit']['when'] ?? ''));
                $this->ensureCounsellorFollowUp(
                    $lead,
                    'WhatsApp campus visit enquiry'.($whenNote !== '' ? ": {$whenNote}" : ''),
                );
            }

            // Human counsellor handover request (autoCall always false)
            if (! empty($turn['handover']['requested'])) {
                $reason = trim((string) ($turn['handover']['reason'] ?? 'Student requested a human counsellor on WhatsApp.'));
                $this->ensureCounsellorFollowUp($lead, $reason);
            }

            // Fee / scholarship counsellor callback consent (autoCall always false)
            if (! empty($turn['requestCallback']['requested'])) {
                $whenNote = trim((string) ($turn['requestCallback']['when'] ?? ''));
                $reason = trim((string) ($turn['requestCallback']['reason'] ?? 'WhatsApp fee/scholarship counsellor callback'));
                $this->ensureCounsellorFollowUp(
                    $lead,
                    $whenNote !== '' && ! str_contains($reason, $whenNote) ? "{$reason} ({$whenNote})" : $reason,
                );
            }

            // High-intent HOT lead follow-up without triggering outbound dialling or flushing queue
            if ((string) $lead->score === 'HOT' && $wasScore !== 'HOT') {
                Flow::cancelNurture($lead->id);
                $this->ensureCounsellorFollowUp($lead, 'Hot WhatsApp admission lead — counsellor follow-up.');
            }

            $reply = trim((string) ($turn['reply'] ?? ''));
            if ($reply !== '' && $this->within24HourWindow($nextState)) {
                $this->sendSingleReply($lead, 'whatsapp-reply', $reply);
            }

            $kitItems = array_values(array_filter((array) ($turn['kitToSend'] ?? []), 'is_string'));
            $kitResult = ['sent' => [], 'missing' => []];
            if ($kitItems !== [] && $this->within24HourWindow($nextState)) {
                $kitResult = WhatsApp::sendKit($lead, $kitItems);
                if (! empty($kitResult['sent'])) {
                    $existingSent = array_values(array_filter((array) ($nextState['kitSent'] ?? []), 'is_string'));
                    $nextState['kitSent'] = array_values(array_unique([...$existingSent, ...$kitResult['sent']]));
                }
            }

            $this->saveWhatsAppState($lead, $stateNote, $nextState);
            if (! empty($turn['summaryNote']) && is_string($turn['summaryNote'])) {
                $this->upsertSummaryNote($lead, $turn['summaryNote']);
            }

            return response()->json([
                'ok' => true,
                'intent' => $turn['intent'] ?? 'casual',
                'kit' => $kitResult['sent'] !== [] ? $kitResult : null,
            ]);
        });
    }

    private function withPhoneLock(string $phone, callable $callback)
    {
        $lockPath = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.'xavier_wa_'.md5($phone).'.lock';
        $handle = @fopen($lockPath, 'c');
        if (! is_resource($handle)) {
            return $callback();
        }
        try {
            @flock($handle, LOCK_EX);

            return $callback();
        } finally {
            @flock($handle, LOCK_UN);
            @fclose($handle);
        }
    }

    private function isProtectedLead(Lead $lead): bool
    {
        if (in_array((string) $lead->id, self::PROTECTED_IDS, true)) {
            return true;
        }
        if (in_array((string) $lead->phone, self::PROTECTED_PHONES, true)) {
            return true;
        }
        $name = strtolower(trim((string) $lead->name));

        return (bool) preg_match('/\b(priyanka|ritesh)\b/', $name);
    }

    private function cleanProfileName(?string $raw): ?string
    {
        $value = trim((string) $raw);
        if ($value === '' || str_starts_with($value, '~')) {
            $value = ltrim($value, "~._-*#@!+ \t\n\r");
        }
        $value = trim((string) preg_replace('/[^\p{L}\p{M}\s\'.-]+/u', ' ', $value));
        $value = trim((string) preg_replace('/\s+/', ' ', $value));
        if ($value === '' || Copy::isPlaceholderName($value)) {
            return null;
        }
        $english = Desk::englishName($value);
        if ($english === '' || Copy::isPlaceholderName($english) || ! preg_match('/[aeiouAEIOU]/', $english)) {
            return null;
        }

        return substr($english, 0, 48);
    }

    /** @return array{0: ?Note, 1: array<string, mixed>} */
    private function loadWhatsAppState(Lead $lead): array
    {
        $note = Note::query()
            ->where('leadId', $lead->id)
            ->where('body', 'like', self::STATE_PREFIX.'%')
            ->orderByDesc('createdAt')
            ->first();

        $default = [
            'history' => [],
            'greeted' => false,
            'kitOffered' => false,
            'kitAnswered' => false,
            'kitSent' => [],
            'kitDeclined' => false,
            'humanHandover' => $lead->status === 'TRANSFERRED',
            'handoverAt' => null,
            'lastInboundAt' => Carbon::now()->toIso8601String(),
            'processedIds' => [],
            'questionsAsked' => [],
            'counsellingTurns' => 0,
        ];

        if ($note) {
            $json = substr((string) $note->body, strlen(self::STATE_PREFIX));
            $decoded = json_decode($json, true);
            if (is_array($decoded)) {
                return [$note, array_merge($default, $decoded)];
            }
        }

        // Backfill already-delivered kit items and recent replies if state note doesn't exist yet
        $sentTemplates = WhatsAppMessage::query()
            ->where('leadId', $lead->id)
            ->where('status', 'SENT')
            ->where('createdAt', '>=', Carbon::now()->subHours(24))
            ->pluck('template')
            ->all();

        $kitSent = array_values(array_intersect(['brochure', 'catalog', 'events'], $sentTemplates));
        $default['kitSent'] = $kitSent;
        $default['greeted'] = in_array('whatsapp-reply', $sentTemplates, true);

        return [null, $default];
    }

    /** @param array<string, mixed> $state */
    private function saveWhatsAppState(Lead $lead, ?Note $existing, array $state): void
    {
        $body = self::STATE_PREFIX.json_encode($state, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($existing) {
            $existing->update(['body' => $body]);

            return;
        }
        Note::query()->create([
            'id' => Desk::id(),
            'leadId' => $lead->id,
            'authorId' => null,
            'body' => $body,
            'createdAt' => Carbon::now(),
        ]);
    }

    private function upsertSummaryNote(Lead $lead, string $summary): void
    {
        $clean = trim($summary);
        if ($clean === '') {
            return;
        }
        if (! str_starts_with($clean, 'WhatsApp counselling')) {
            $clean = self::SUMMARY_PREFIX.$clean;
        }
        $existing = Note::query()
            ->where('leadId', $lead->id)
            ->where('body', 'like', 'WhatsApp counselling%')
            ->orderByDesc('createdAt')
            ->first();
        if ($existing) {
            $existing->update(['body' => $clean]);

            return;
        }
        Note::query()->create([
            'id' => Desk::id(),
            'leadId' => $lead->id,
            'authorId' => null,
            'body' => $clean,
            'createdAt' => Carbon::now(),
        ]);
    }

    /** @param array<string, mixed> $state @return array<string, mixed> */
    private function syncStaffHandoverState(Lead $lead, array $state): array
    {
        $staffNote = Note::query()
            ->where('leadId', $lead->id)
            ->whereNotNull('authorId')
            ->orderByDesc('createdAt')
            ->first();

        if ($staffNote) {
            $body = strtolower((string) $staffNote->body);
            if (str_contains($body, '#resume-ai') || str_contains($body, '#ai-on')) {
                $state['humanHandover'] = false;
                if ($lead->status === 'TRANSFERRED') {
                    $lead->update(['status' => 'INTERESTED', 'updatedAt' => Carbon::now()]);
                    $lead->refresh();
                }

                return $state;
            }
            if (str_contains($body, '#takeover') || str_contains($body, '#pause-ai')) {
                $state['humanHandover'] = true;
                $state['handoverAt'] = $staffNote->createdAt?->toIso8601String() ?? Carbon::now()->toIso8601String();

                return $state;
            }
        }

        if ($lead->status !== 'TRANSFERRED' && ! empty($state['humanHandover'])) {
            // If staff manually moved status out of TRANSFERRED on Desk, resume AI
            $handoverAt = ! empty($state['handoverAt']) ? Carbon::parse((string) $state['handoverAt']) : null;
            if ($handoverAt && $lead->updatedAt && $lead->updatedAt->gt($handoverAt->copy()->addSeconds(5))) {
                $state['humanHandover'] = false;
            }
        }

        return $state;
    }

    /** @param array<string, mixed> $state */
    private function within24HourWindow(array $state): bool
    {
        if (empty($state['lastInboundAt'])) {
            return true;
        }
        try {
            return Carbon::parse((string) $state['lastInboundAt'])->greaterThan(Carbon::now()->subHours(24));
        } catch (\Throwable) {
            return true;
        }
    }

    /** @param array<string, mixed> $patch */
    private function applyLeadPatch(Lead $lead, array $patch): void
    {
        if ($patch === []) {
            return;
        }
        $allowed = [
            'name', 'city', 'courseInterest', 'studyLevel', 'stream', 'percentage',
            'appearing', 'interested', 'intakeYear', 'parentDecision', 'budgetComfort',
            'bestTime', 'callbackOk', 'language', 'status', 'score',
        ];
        $update = [];
        foreach ($allowed as $field) {
            if (! array_key_exists($field, $patch) || $patch[$field] === null || $patch[$field] === '') {
                continue;
            }
            if ($field === 'name' && Copy::isPlaceholderName(Desk::englishName((string) $patch[$field]))) {
                continue;
            }
            $update[$field] = $patch[$field];
        }
        if ($update !== []) {
            $update['updatedAt'] = Carbon::now();
            $lead->update($update);
        }
    }

    private function ensureCounsellorFollowUp(Lead $lead, string $reason): void
    {
        $recent = FollowUp::query()
            ->where('leadId', $lead->id)
            ->where('status', 'PENDING')
            ->where('createdAt', '>=', Carbon::now()->subHours(4))
            ->exists();
        if ($recent) {
            return;
        }
        FollowUp::query()->create([
            'id' => Desk::id(),
            'leadId' => $lead->id,
            'dueAt' => Flow::hotDue(),
            'reason' => substr($reason, 0, 240),
            'status' => 'PENDING',
            'autoCall' => false,
            'counsellorId' => $lead->ownerId ?: Intake::ownerId(),
            'createdAt' => Carbon::now(),
        ]);
    }

    private function sendSingleReply(Lead $lead, string $template, string $body): void
    {
        $text = trim($body);
        if ($text === '') {
            return;
        }
        $row = WhatsApp::queue($lead, $template, null, null, $text);
        WhatsApp::sendRow($row);
        if ($row->status !== 'SENT') {
            Log::warning('WhatsApp reply not accepted', ['status' => $row->status, 'row' => $row->id]);
        }
    }

    /** @param array<string, mixed> $state @return array<string, mixed> */
    private function runAgentTurn(string $text, string $button, ?string $profileName, Lead $lead, array $state): array
    {
        if (empty($state['humanHandover']) && $lead->status !== 'TRANSFERRED') {
            $quote = \App\Services\CourseFees::whatsapp($text, $lead->courseInterest, $state['langMode'] ?? 'hinglish');
            if ($quote !== null) {
                $state['awaitingCallbackConsent'] = false;
                $state['pendingCallbackTopic'] = null;
                $state['greeted'] = true;
                $state['history'] = array_slice([
                    ...($state['history'] ?? []),
                    ['role' => 'user', 'content' => $text, 'at' => now()->toIso8601String()],
                    ['role' => 'assistant', 'content' => $quote, 'at' => now()->toIso8601String()],
                ], -16);
                return ['intent' => 'fee_enquiry', 'reply' => $quote, 'nextState' => $state, 'leadPatch' => []];
            }
        }
        $token = (string) env('WHATSAPP_WEBHOOK_VERIFY_TOKEN', '');
        if ($token !== '' && $text !== '') {
            try {
                $response = Http::timeout(10)
                    ->withHeaders(['X-Hook-Token' => $token])
                    ->post('http://127.0.0.1:'.((int) env('VOICE_PORT', 4001)).'/internal/whatsapp-turn', [
                        'text' => $text,
                        'button' => $button,
                        'profileName' => $profileName,
                        'lead' => [
                            'id' => $lead->id,
                            'name' => $lead->getRawOriginal('name') ?: $lead->name,
                            'phone' => $lead->phone,
                            'city' => $lead->city,
                            'stream' => $lead->stream,
                            'percentage' => $lead->percentage,
                            'appearing' => (bool) $lead->appearing,
                            'courseInterest' => $lead->courseInterest,
                            'studyLevel' => $lead->studyLevel,
                            'interested' => $lead->interested,
                            'intakeYear' => $lead->intakeYear,
                            'parentDecision' => $lead->parentDecision,
                            'budgetComfort' => $lead->budgetComfort,
                            'bestTime' => $lead->bestTime,
                            'language' => $lead->language,
                            'status' => $lead->status,
                            'score' => $lead->score,
                            'isTest' => (bool) $lead->isTest,
                        ],
                        'state' => $state,
                    ]);
                if ($response->ok() && is_array($response->json())) {
                    $turn = $response->json();
                    $greeting = preg_match('/^(hi+|hey+|hello+|namaste|नमस्ते|ନମସ୍କାର)[\s.!?👋]*$/iu', trim($text));
                    if (! $greeting || ! empty($turn['paused']) || ! empty($turn['handover']['requested'])
                        || ! empty($turn['markNotInterested']) || ! empty($turn['kitToSend'])
                        || (is_string($turn['reply'] ?? null) && trim($turn['reply']) !== '')) {
                        return $turn;
                    }
                    Log::warning('WhatsApp greeting was empty, using local reply');
                }
            } catch (\Throwable) {
                // Fall through to safe local fallback if Voice service is restarting
            }
        }

        if (! empty($state['humanHandover']) || $lead->status === 'TRANSFERRED') {
            return ['paused' => true, 'nextState' => $state];
        }
        $alreadyGreeted = ! empty($state['greeted']);
        $college = Desk::collegeName();
        $fallbackReply = $alreadyGreeted
            ? "Message karne ke liye shukriya! Main {$college} ke BHM (3 yrs), MHM (2 yrs), Diploma, aur PG in Hotel Management (1.5 yrs) courses, eligibility, fees, hostel ya free campus visit ke baare mein help kar sakti hoon — kya janna chahenge?"
            : "Namaste! 👋 {$college} mein aapka swagat hai. Main Muskan, 2026-27 session ke liye aapki admission assistant hoon — courses, fees ya admission ke baare mein main aapki kya help kar sakti hoon?";

        $history = array_slice([
            ...((array) ($state['history'] ?? [])),
            ['role' => 'user', 'content' => $text, 'at' => Carbon::now()->toIso8601String()],
            ['role' => 'assistant', 'content' => $fallbackReply, 'at' => Carbon::now()->toIso8601String()],
        ], -16);

        return [
            'reply' => $fallbackReply,
            'intent' => $alreadyGreeted ? 'casual' : 'greeting',
            'paused' => false,
            'markNotInterested' => false,
            'kitToSend' => [],
            'requestVisit' => ['requested' => false, 'when' => null],
            'handover' => ['requested' => false, 'reason' => null],
            'leadPatch' => $lead->status === 'NEW' ? ['status' => 'CONTACTED'] : [],
            'nextState' => array_merge($state, ['greeted' => true, 'langMode' => $state['langMode'] ?? 'hinglish', 'history' => $history]),
            'summaryNote' => "WhatsApp counselling\nRecent message: {$text}",
        ];
    }

    private function messageId(Request $request): string
    {
        $id = $request->input('entry.0.changes.0.value.messages.0.id')
            ?: $request->input('message_id')
            ?: $request->input('id')
            ?: '';

        return is_string($id) ? trim($id) : '';
    }

    private function challenge(Request $request, string $expected)
    {
        $q = $this->queryMap($request);
        $mode = (string) ($q['hub_mode'] ?? $q['hub.mode'] ?? $request->query('hub_mode', $request->query('hub.mode', '')));
        $token = (string) ($q['hub_verify_token'] ?? $q['hub.verify_token'] ?? $request->query('hub_verify_token', $request->query('hub.verify_token', '')));
        $challenge = (string) ($q['hub_challenge'] ?? $q['hub.challenge'] ?? $q['challenge'] ?? $q['challange'] ?? $request->query('hub_challenge', $request->query('hub.challenge', $request->query('challenge', $request->query('challange', '')))));
        $metaOk = $mode === 'subscribe' && $expected !== '' && hash_equals($expected, $token);
        if ($metaOk || $this->tokenOk($request, $expected)) {
            return response($challenge, 200)->header('Content-Type', 'text/plain');
        }

        return response('Forbidden', 403);
    }

    private function tokenOk(Request $request, string $expected): bool
    {
        if ($expected === '') {
            return false;
        }
        $q = $this->queryMap($request);
        $given = (string) ($request->header('X-Hook-Token') ?: ($q['token'] ?? '') ?: $request->input('token') ?: '');
        if ($given !== '' && hash_equals($expected, $given)) {
            return true;
        }
        $signature = (string) $request->header('X-Hub-Signature-256', '');
        if ($signature !== '' && str_starts_with($signature, 'sha256=')) {
            $calc = 'sha256='.hash_hmac('sha256', $request->getContent(), $expected);

            return hash_equals($calc, $signature);
        }

        return false;
    }

    /** @return array<string, string> */
    private function queryMap(Request $request): array
    {
        $raw = str_replace('?', '&', (string) $request->server('QUERY_STRING', ''));
        $parsed = [];
        parse_str($raw, $parsed);
        $out = [];
        foreach ($parsed as $key => $value) {
            if (is_scalar($value)) {
                $out[(string) $key] = (string) $value;
            }
        }

        return $out;
    }

    private function ingest(Request $request, string $source)
    {
        $saved = 0;
        foreach ($this->people($request, $source) as $person) {
            $result = Intake::receive($person);
            if ($result['ok'] && $result['created']) {
                $saved++;
            }
        }

        return response()->json(['ok' => true, 'saved' => $saved]);
    }

    private function people(Request $request, string $source): array
    {
        $rows = [];
        $entries = $request->input('entry', []);
        if (is_array($entries)) {
            foreach ($entries as $entry) {
                foreach ($entry['changes'] ?? [] as $change) {
                    $fields = [];
                    foreach ($change['value']['field_data'] ?? [] as $field) {
                        $fields[strtolower((string) ($field['name'] ?? ''))] = $field['values'][0] ?? null;
                    }
                    if ($fields) {
                        $rows[] = $this->person($fields, $source);
                    }
                }
            }
        }
        $leads = $request->input('leads', []);
        if (is_array($leads) && isset($leads[0]) && is_array($leads[0])) {
            foreach ($leads as $lead) {
                $rows[] = $this->person($lead, $source);
            }
        }
        if ($request->filled('phone') || $request->filled('user_column_data')) {
            $columns = [];
            foreach ($request->input('user_column_data', []) as $column) {
                $columns[strtolower((string) ($column['column_id'] ?? $column['column_name'] ?? ''))] = $column['string_value'] ?? null;
            }
            $rows[] = $this->person($columns ?: $request->all(), $source);
        }

        return $rows;
    }

    private function person(array $fields, string $source): array
    {
        $get = function (array $keys) use ($fields) {
            foreach ($fields as $key => $value) {
                foreach ($keys as $wanted) {
                    if (str_contains(strtolower((string) $key), $wanted) && $value) {
                        return is_array($value) ? ($value[0] ?? null) : $value;
                    }
                }
            }

            return null;
        };

        return [
            'name' => $get(['full_name', 'name']) ?: 'New student',
            'phone' => $get(['phone', 'mobile']),
            'email' => $get(['email']),
            'city' => $get(['city']),
            'course' => $get(['course', 'programme', 'program']),
            'consent' => true,
            'source' => $source,
            'intake' => '2026-27',
        ];
    }

    private function metaPhone(Request $request): ?string
    {
        $value = $request->input('entry.0.changes.0.value.messages.0.from')
            ?: $request->input('entry.0.changes.0.value.contacts.0.wa_id');

        return is_string($value) ? $value : null;
    }

    private function metaButton(Request $request): string
    {
        $message = $request->input('entry.0.changes.0.value.messages.0', []);
        if (! is_array($message)) {
            return '';
        }
        $button = $message['button']['payload']
            ?? $message['button']['text']
            ?? $message['interactive']['button_reply']['title']
            ?? $message['interactive']['button_reply']['id']
            ?? $message['interactive']['list_reply']['title']
            ?? $message['text']['body']
            ?? '';

        return is_string($button) ? $button : '';
    }

    private function inboundText(Request $request): string
    {
        $direct = $request->input('text') ?: $request->input('message') ?: $request->input('body');
        if (is_string($direct) && trim($direct) !== '') {
            return trim($direct);
        }

        return trim($this->metaButton($request));
    }

    private function isOptOut(string $text): bool
    {
        $value = strtolower(trim($text));
        $value = rtrim($value, '.!');
        $value = trim($value);

        return in_array($value, ['stop', 'unsubscribe', 'stop all', 'opt out', 'opt-out', 'optout'], true);
    }
}

