<?php

namespace App\Http\Controllers;

use App\Models\Call;
use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\MovoiceCall;
use App\Models\Note;
use App\Models\User;
use App\Models\WhatsAppMessage;
use App\Services\CallSummary;
use App\Support\Desk;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;

class VoiceModeController extends Controller
{
    public function token(Request $request)
    {
        $sessionId = (string) $request->input('sessionId', '');
        $path = trim((string) $request->input('path', ''));
        $question = trim((string) $request->input('question', ''));
        $key = trim((string) env('XAI_API_KEY', ''));
        $started = microtime(true);
        if ($key === '') {
            $this->writeServer($sessionId, ['kind' => 'server.token', 'ok' => false, 'status' => 0, 'ms' => 0, 'upstream' => 'missing']);

            return response()->json(['error' => 'Set XAI_API_KEY in the desk environment.'], 503);
        }

        $request = Http::timeout(20)
            ->withToken($key)
            ->acceptJson();
        $bundle = storage_path('certs/cacert.pem');
        if (is_file($bundle)) {
            $request = $request->withOptions(['verify' => $bundle]);
        }
        $upstream = $request->post('https://api.x.ai/v1/realtime/client_secrets', [
            'expires_after' => ['seconds' => 300],
        ]);
        $ms = (int) round((microtime(true) - $started) * 1000);
        $this->writeServer($sessionId, [
            'kind' => 'server.token',
            'ok' => $upstream->ok(),
            'status' => $upstream->status(),
            'ms' => $ms,
            'upstream' => 'client_secrets',
        ]);
        if (! $upstream->ok()) {
            return response()->json(['error' => 'Voice sign-in failed.'], 502);
        }

        $body = $upstream->json();
        $secret = is_array($body) ? ($body['client_secret'] ?? null) : null;
        $token = is_array($body) ? ($body['value'] ?? null) : null;
        if (! is_string($token) && is_array($secret)) {
            $token = $secret['value'] ?? null;
        }
        if (! is_string($token) || $token === '') {
            return response()->json(['error' => 'Voice sign-in failed.'], 502);
        }

        return response()->json([
            'token' => $token,
            'expires_at' => is_array($body) ? ($body['expires_at'] ?? (is_array($secret) ? ($secret['expires_at'] ?? null) : null)) : null,
            'brief' => $this->salesBrief($path, $question),
        ]);
    }

    public function log(Request $request)
    {
        if (app()->environment('production') && env('VOICE_LOG') !== '1') {
            abort(404);
        }
        $sessionId = (string) $request->input('sessionId', '');
        $entries = $request->input('entries');
        if (! preg_match('/^[a-z0-9]{4,64}$/', $sessionId) || ! is_array($entries)) {
            return response()->json(['error' => 'bad log'], 400);
        }
        $this->append($sessionId, array_slice($entries, 0, 500));

        return response()->noContent();
    }

    private function salesBrief(string $path = '', string $question = ''): string
    {
        $staff = auth()->user();
        if (! $staff) {
            return 'Desk numbers are not available.';
        }
        $leads = $staff->scopeLeads();
        $target = Desk::target();
        $total = (clone $leads)->count();
        $enrolled = (clone $leads)->where('status', 'ENROLLED')->count();
        $today = Carbon::now('Asia/Kolkata');
        $start = $today->copy()->startOfDay()->utc();
        $end = $today->copy()->utc();
        $arrivals = (clone $leads)->whereBetween('createdAt', [$start, $end])->count();
        $warm = (clone $leads)->where('score', 'WARM')->count();
        $cold = (clone $leads)->where('score', 'COLD')->count();
        $hot = (clone $leads)->where('score', 'HOT')->whereNotIn('status', ['NOT_INTERESTED', 'CLOSED'])->count();
        $fresh = (clone $leads)->where('status', 'NEW')->count();
        $interested = (clone $leads)->where('status', 'INTERESTED')->count();
        $ids = (clone $leads)->pluck('id');
        $calls = $ids->isEmpty() ? 0 : Call::query()->whereIn('leadId', $ids)->whereBetween('startedAt', [$start, $end])->count();
        if (! $ids->isEmpty() && Schema::hasTable('movoice_calls')) {
            $calls += MovoiceCall::query()->whereIn('lead_id', $ids)->whereBetween('started_at', [$start, $end])->count();
        }
        $overdue = $ids->isEmpty() ? 0 : FollowUp::query()->whereIn('leadId', $ids)->where('status', 'PENDING')->where('dueAt', '<', now())->count();
        $queued = $ids->isEmpty() ? 0 : WhatsAppMessage::query()->whereIn('leadId', $ids)->where('status', 'QUEUED')->count();

        $scope = "Assigned leads only. Enrolled in this account: {$enrolled}. College-wide totals and vacancies are unavailable.";
        $progress = 'Deliver the admission count plainly, without judging performance.';
        if ($staff->isAdmin()) {
            $left = max(0, $target - $enrolled);
            $pct = (int) round(($enrolled / $target) * 100);
            $scope = "College totals: {$enrolled} enrolled against target {$target}, {$pct} percent, {$left} seats remaining.";
            if ($enrolled >= $target) {
                $progress = 'Celebrate reaching the target with a brief, genuine smile in your voice, then settle back down.';
            } elseif ($enrolled > 0) {
                $progress = 'Sound quietly pleased about the admissions. Slow down on remaining seats.';
            }
        }
        $priority = match (true) {
            $overdue > 0 => 'Soften and slow down before the overdue count. Sound supportive. Suggest checking the oldest first.',
            $hot > 0 => 'Sound interested and upbeat about hot leads. Suggest reviewing them first.',
            default => 'Sound calm and reassuring that nothing is overdue.',
        };

        $baseBrief = <<<BRIEF
        Xavier admission desk snapshot as of {$today->format('d M Y H:i')} IST. Unfiltered within this account.
        Today so far: {$arrivals} enquiries received, {$calls} desk calls started.
        Current totals, not today's additions: {$total} leads, {$fresh} with New status, {$interested} interested.
        Scores: {$hot} hot, {$warm} warm, {$cold} cold. Scores and statuses overlap.
        {$scope}
        Open work now: {$overdue} overdue follow-ups, {$queued} queued WhatsApp messages.
        Delivery cues for the relevant facts only: {$progress} {$priority}
        BRIEF;

        $context = $this->contextualBrief($staff, $ids, $path, $question);

        return $context === '' ? $baseBrief : $baseBrief."\n\n".$context;
    }

    private function contextualBrief(User $staff, $leadIds, string $path, string $question): string
    {
        $cleanPath = parse_url($path, PHP_URL_PATH) ?: $path;
        $lead = null;
        $focusCall = null;

        if (preg_match('#^/employee/leads/([a-zA-Z0-9_-]+)/?$#', $cleanPath, $matches)) {
            $lead = $staff->scopeLeads()->find($matches[1]);
        } elseif (preg_match('#^/employee/calls/([a-zA-Z0-9_-]+)/?$#', $cleanPath, $matches)) {
            $focusCall = Call::visibleTo($staff)
                ->with(['lead', 'turns' => fn ($q) => $q->orderBy('createdAt')->orderBy('id')])
                ->find($matches[1]);
            $lead = $focusCall?->lead;
        } elseif ($question !== '') {
            $lead = $this->matchLeadFromQuestion($staff, $question);
        }

        if ($lead instanceof Lead) {
            return $this->formatLeadContext($lead, $focusCall, $question);
        }

        if ($question !== '' && preg_match('/transcript|call|recording|baat|conversation|movoice|bolo|\b\d{1,2}\s+[a-z]{3}\b|\b\d{1,2}:\d{2}\b/i', $question)) {
            return $this->formatRecentCallsFallback($leadIds, $question);
        }

        return '';
    }

    private function matchLeadFromQuestion(User $staff, string $question): ?Lead
    {
        $digits = preg_replace('/\D+/', '', $question);
        if (strlen($digits) >= 7) {
            $tail = substr($digits, -10);
            $byPhone = $staff->scopeLeads()->where('phone', 'like', "%{$tail}%")->first();
            if ($byPhone) {
                return $byPhone;
            }
        }

        $tokens = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($question)) ?: [];
        $stop = [
            'transcript', 'call', 'calls', 'movoice', 'bolo', 'batao', 'sunao', 'kya', 'baat',
            'hui', 'hua', 'thi', 'tha', 'ist', 'completed', 'busy', 'student', 'lead', 'file',
            'summary', 'note', 'notes', 'latest', 'last', 'ka', 'ki', 'ke', 'se', 'ko', 'me',
            'mein', 'details', 'detail', 'jan', 'feb', 'mar', 'apr', 'may', 'jun', 'jul', 'aug',
            'sep', 'oct', 'nov', 'dec',
        ];
        foreach ($tokens as $token) {
            if (mb_strlen($token) < 3 || in_array($token, $stop, true) || ctype_digit($token)) {
                continue;
            }
            $match = $staff->scopeLeads()->where('name', 'like', "%{$token}%")->first();
            if ($match) {
                return $match;
            }
        }

        return null;
    }

    private function formatLeadContext(Lead $lead, ?Call $focusCall, string $question): string
    {
        $lines = [];
        $city = Desk::englishCity($lead->city);
        $meta = array_values(array_filter([
            $lead->phone,
            $city,
            $lead->courseInterest,
            $lead->source ? Desk::sourceLabel($lead->source) : null,
            $lead->status ? 'Status: '.$lead->status : null,
            $lead->score ? 'Score: '.$lead->score : null,
            $lead->preferredLanguage ? 'Language: '.$lead->preferredLanguage : null,
        ]));
        $lines[] = "OPEN STUDENT FILE: {$lead->name}".($meta ? ' ('.implode(' · ', $meta).')' : '');

        if (Schema::hasTable('Note')) {
            $notes = Note::query()->where('leadId', $lead->id)->orderByDesc('createdAt')->limit(3)->get();
            foreach ($notes as $note) {
                $body = trim((string) $note->body);
                if ($body !== '') {
                    $lines[] = '- Staff Note: '.mb_substr($body, 0, 220);
                }
            }
        }

        $entries = [];
        if (Schema::hasTable('movoice_calls')) {
            $mvCalls = MovoiceCall::query()
                ->where('lead_id', $lead->id)
                ->orderByRaw('COALESCE(started_at, ended_at, created_at) DESC')
                ->limit(8)
                ->get();
            foreach ($mvCalls as $call) {
                $when = ($call->started_at ?? $call->ended_at ?? $call->created_at);
                $istLabel = $when ? $when->timezone('Asia/Kolkata')->format('d M Y, g:i A').' IST' : 'Unknown time';
                $dur = $call->duration_seconds !== null
                    ? intdiv($call->duration_seconds, 60).'m '.($call->duration_seconds % 60).'s'
                    : '';
                $summary = CallSummary::forMovoiceCall($call);
                $turns = is_array($call->transcript) ? $call->transcript : [];
                $entries[] = [
                    'ts' => $when?->timestamp ?? 0,
                    'header' => "{$istLabel} · ".($call->agent_name ?: 'Movoice AI').' · '.ucfirst((string) $call->status).($dur !== '' ? " · {$dur}" : ''),
                    'summary' => $summary,
                    'turns' => $turns,
                    'match' => $this->matchesQuestionTime($istLabel, $question),
                ];
            }
        }

        $deskCallsQuery = Call::query()->where('leadId', $lead->id);
        if (Schema::hasTable('TranscriptTurn')) {
            $deskCallsQuery->with(['turns' => fn ($q) => $q->orderBy('createdAt')->orderBy('id')]);
        }
        $deskCalls = $deskCallsQuery->orderByDesc('startedAt')->limit(6)->get();
        if ($focusCall && ! $deskCalls->contains('id', $focusCall->id)) {
            $deskCalls->prepend($focusCall);
        }
        foreach ($deskCalls as $call) {
            $when = $call->startedAt ?? $call->createdAt;
            $istLabel = $when ? $when->timezone('Asia/Kolkata')->format('d M Y, g:i A').' IST' : 'Unknown time';
            $dur = $call->durationSec !== null
                ? intdiv($call->durationSec, 60).'m '.($call->durationSec % 60).'s'
                : '';
            $rawTurns = Schema::hasTable('TranscriptTurn') && $call->relationLoaded('turns')
                ? $call->turns->map(fn ($t) => [
                    'speaker' => strtolower((string) $t->speaker) === 'agent' ? 'agent' : 'user',
                    'text' => (string) $t->text,
                ])->all()
                : [];
            $entries[] = [
                'ts' => $when?->timestamp ?? 0,
                'header' => "{$istLabel} · Desk Call ({$call->direction}) · {$call->status}".($dur !== '' ? " · {$dur}" : ''),
                'summary' => CallSummary::forVoiceCall($call),
                'turns' => $rawTurns,
                'match' => $this->matchesQuestionTime($istLabel, $question),
            ];
        }

        if ($entries === []) {
            $lines[] = 'No AI or desk calls recorded for this student yet.';

            return implode("\n", $lines);
        }

        usort($entries, fn ($a, $b) => ($b['match'] <=> $a['match']) ?: ($b['ts'] <=> $a['ts']));

        $lines[] = 'CALL HISTORY & TRANSCRIPTS FOR THIS STUDENT:';
        $charBudget = 5500;
        $includedCalls = 0;
        foreach ($entries as $entry) {
            $block = "CALL: {$entry['header']}";
            if ($entry['summary'] !== '') {
                $block .= "\nCall Note: {$entry['summary']}";
            }
            $formattedTurns = $this->formatTranscriptTurns($entry['turns'], $entry['match'] ? 30 : 18, 2200);
            if ($formattedTurns !== []) {
                $block .= "\nTranscript:\n".implode("\n", $formattedTurns);
            } elseif ($charBudget > 0) {
                $block .= "\nTranscript: No speech transcript turns stored for this call.";
            }
            if (mb_strlen($block) > $charBudget) {
                if ($includedCalls === 0) {
                    $block = mb_substr($block, 0, max(300, $charBudget));
                } else {
                    $shortHeader = "CALL: {$entry['header']} | Note: {$entry['summary']}";
                    if (mb_strlen($shortHeader) <= $charBudget) {
                        $block = $shortHeader;
                    } else {
                        break;
                    }
                }
            }
            $lines[] = $block;
            $includedCalls++;
            $charBudget -= mb_strlen($block);
            if ($charBudget <= 0) {
                break;
            }
        }

        return implode("\n", $lines);
    }

    private function formatRecentCallsFallback($leadIds, string $question): string
    {
        if ($leadIds->isEmpty() || ! Schema::hasTable('movoice_calls')) {
            return '';
        }
        $calls = MovoiceCall::query()
            ->with('lead')
            ->whereIn('lead_id', $leadIds)
            ->orderByRaw('COALESCE(started_at, ended_at, created_at) DESC')
            ->limit(8)
            ->get();
        if ($calls->isEmpty()) {
            return '';
        }
        $lines = ['RECENT MOVOICE AI CALL TRANSCRIPTS:'];
        $budget = 4500;
        foreach ($calls as $call) {
            $when = ($call->started_at ?? $call->ended_at ?? $call->created_at);
            $istLabel = $when ? $when->timezone('Asia/Kolkata')->format('d M Y, g:i A').' IST' : 'Unknown time';
            $studentName = $call->lead->name ?? ($call->customer_phone ?: 'Student');
            $matched = $this->matchesQuestionTime($istLabel, $question);
            if (! $matched && ! str_contains(mb_strtolower($question), mb_strtolower($studentName)) && count($lines) > 4) {
                continue;
            }
            $turns = is_array($call->transcript) ? $call->transcript : [];
            $formatted = $this->formatTranscriptTurns($turns, $matched ? 24 : 10, 1400);
            if ($formatted === [] && ! $matched) {
                continue;
            }
            $block = "CALL ({$studentName}): {$istLabel} · ".ucfirst((string) $call->status).' · Note: '.CallSummary::forMovoiceCall($call);
            if ($formatted !== []) {
                $block .= "\n".implode("\n", $formatted);
            }
            if (mb_strlen($block) > $budget) {
                break;
            }
            $lines[] = $block;
            $budget -= mb_strlen($block);
        }

        return count($lines) > 1 ? implode("\n", $lines) : '';
    }

    private function formatTranscriptTurns(array $turns, int $maxTurns = 24, int $maxChars = 2200): array
    {
        $out = [];
        $used = 0;
        foreach ($turns as $turn) {
            if (! is_array($turn)) {
                continue;
            }
            $text = trim(preg_replace('/\s+/u', ' ', (string) ($turn['text'] ?? $turn['message'] ?? $turn['content'] ?? '')) ?? '');
            if ($text === '') {
                continue;
            }
            $rawRole = strtolower(trim((string) ($turn['speaker'] ?? $turn['role'] ?? '')));
            $role = in_array($rawRole, ['agent', 'assistant', 'ai', 'bot', 'counsellor'], true) ? 'AI Counsellor' : 'Student';
            $line = "  - {$role}: {$text}";
            if ($used + mb_strlen($line) > $maxChars) {
                break;
            }
            $out[] = $line;
            $used += mb_strlen($line);
            if (count($out) >= $maxTurns) {
                break;
            }
        }

        return $out;
    }

    private function matchesQuestionTime(string $istLabel, string $question): bool
    {
        if ($question === '') {
            return false;
        }
        $q = mb_strtolower($question);
        if (preg_match('/\b(\d{1,2}:\d{2})\b/', $q, $timeMatch) && str_contains(mb_strtolower($istLabel), $timeMatch[1])) {
            return true;
        }
        if (preg_match('/\b(\d{1,2}\s+[a-z]{3})\b/i', $q, $dateMatch) && str_contains(mb_strtolower($istLabel), mb_strtolower($dateMatch[1]))) {
            return true;
        }

        return false;
    }

    private function writeServer(string $sessionId, array $entry): void
    {
        if (! preg_match('/^[a-z0-9]{4,64}$/', $sessionId)) {
            return;
        }
        $entry['src'] = 'server';
        $entry['ts'] = (int) round(microtime(true) * 1000);
        $this->append($sessionId, [$entry]);
    }

    private function append(string $sessionId, array $entries): void
    {
        $dir = dirname(base_path()).DIRECTORY_SEPARATOR.'.voice-logs';
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        $path = $dir.DIRECTORY_SEPARATOR.$sessionId.'.ndjson';
        $lines = '';
        foreach ($entries as $entry) {
            if (! is_array($entry)) {
                continue;
            }
            $line = json_encode($entry, JSON_UNESCAPED_UNICODE);
            if (! is_string($line) || strlen($line) > 16000) {
                continue;
            }
            $lines .= $line."\n";
        }
        if ($lines !== '') {
            file_put_contents($path, $lines, FILE_APPEND);
        }
    }
}
