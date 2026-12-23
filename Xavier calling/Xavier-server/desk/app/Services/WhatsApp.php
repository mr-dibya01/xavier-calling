<?php

namespace App\Services;

use App\Models\Lead;
use App\Models\WhatsAppMessage;
use App\Support\Desk;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class WhatsApp
{
    public static function queue(?Lead $lead, string $template, ?string $toPhone = null, ?Carbon $sendAt = null, ?string $body = null): WhatsAppMessage
    {
        return WhatsAppMessage::query()->create([
            'id' => Desk::id(),
            'leadId' => $lead?->id,
            'toPhone' => $toPhone ?: $lead?->phone,
            'template' => $template,
            'body' => $body ?: Copy::forLead($template, $lead),
            'status' => 'QUEUED',
            'sendAt' => $sendAt ?: Carbon::now(),
            'createdAt' => Carbon::now(),
        ]);
    }

    /** Deliver one new row. Does not flush the rest of the queue. */
    public static function sendRow(WhatsAppMessage $row): void
    {
        $row->loadMissing('lead');
        $token = self::channelToken();
        $phoneId = self::phoneId();
        $to = self::rememberAddress($row);
        if (! $to) {
            $row->update(['status' => 'SKIPPED', 'lastError' => 'No number to use']);

            return;
        }
        if ($token === '' || $phoneId === '') {
            $row->update(['lastError' => 'Wauper Channels Access Token and Phone Number ID are not set']);

            return;
        }
        $result = self::deliver($phoneId, $token, $to, $row->template, (string) $row->body);
        $row->update([
            'status' => self::persistStatus($result),
            'lastError' => $result['ok'] ? null : ($result['error'] ?? 'Send failed'),
        ]);
    }


    public static function sendReminder(WhatsAppMessage $row, string $slot): void
    {
        $token = self::channelToken();
        $phoneId = self::phoneId();
        $template = trim((string) env('WHATSAPP_TEMPLATE_FOLLOW_UP_REMINDER', ''));
        if (! $token || ! $phoneId) {
            $row->update(['status' => 'FAILED', 'lastError' => 'Missing WhatsApp channel credentials']);
            return;
        }
        $payload = ['messaging_product' => 'whatsapp', 'to' => ltrim($row->toPhone, '+')];
        if ($template !== '') {
            $payload['type'] = 'template';
            $payload['template'] = [
                'name' => $template,
                'language' => ['code' => env('WHATSAPP_FOLLOW_UP_LANGUAGE', 'en')],
                'components' => [['type' => 'body', 'parameters' => [['type' => 'text', 'text' => $slot]]]],
            ];
        } else {
            $payload['type'] = 'text';
            $payload['text'] = ['body' => $row->body];
        }
        $result = self::postMessage($phoneId, $token, $payload);
        $error = $result['error'] ?? '';
        if (! $result['ok'] && self::is24hWindowError($error, $result['status'] ?? null)) {
            $error = 'An approved WhatsApp follow-up template is required outside the conversation window.';
        }
        $row->update(['status' => $result['ok'] ? 'SENT' : 'FAILED', 'lastError' => $result['ok'] ? null : $error]);
    }
    /** @param  list<string>  $items @return array{sent: list<string>, missing: list<string>} */
    public static function sendKit(Lead $lead, array $items): array
    {
        $sent = [];
        $missing = [];
        foreach ($items as $item) {
            if (! in_array($item, ['events', 'brochure', 'catalog'], true)) {
                continue;
            }
            $alreadySent = WhatsAppMessage::query()
                ->where('leadId', $lead->id)
                ->where('template', $item)
                ->where('status', 'SENT')
                ->where('createdAt', '>=', Carbon::now()->subHours(12))
                ->exists();
            if ($alreadySent) {
                $sent[] = $item;
                continue;
            }
            $body = Copy::kitBody($item, $lead);
            if ($body === null) {
                $missing[] = $item;
                continue;
            }
            $row = self::queue($lead, $item, null, null, $body);
            self::sendRow($row);
            if ($row->fresh()?->status === 'SENT') {
                $sent[] = $item;
            }
        }

        return ['sent' => $sent, 'missing' => $missing];
    }

    public static function flush(): int
    {
        $token = self::channelToken();
        $phoneId = self::phoneId();
        $limit = max(1, (int) env('WAUPER_FLUSH_LIMIT', 30));
        $onlyLead = trim((string) env('WAUPER_FLUSH_LEAD', ''));
        $allowLive = filter_var(env('WAUPER_ALLOW_LIVE_SEND', false), FILTER_VALIDATE_BOOLEAN);
        $rows = WhatsAppMessage::query()->with('lead')->where('status', 'QUEUED')->where('sendAt', '<=', Carbon::now())->orderBy('sendAt')->limit(50)->get();
        $sent = 0;
        $attempted = 0;
        foreach ($rows as $row) {
            if ($attempted >= $limit) {
                break;
            }
            $to = self::rememberAddress($row);
            if ($onlyLead !== '' && strcasecmp((string) ($row->lead?->name ?? ''), $onlyLead) !== 0) {
                continue;
            }
            if (! $allowLive && $onlyLead === '' && (! $row->lead || ! $row->lead->isTest)) {
                continue;
            }
            if (! $to) {
                $row->update(['status' => 'SKIPPED', 'lastError' => 'No number to use']);
                continue;
            }
            if ($token === '' || $phoneId === '') {
                $row->update(['lastError' => 'Wauper Channels Access Token and Phone Number ID are not set']);
                continue;
            }
            $attempted++;
            $result = self::deliver($phoneId, $token, $to, $row->template, (string) $row->body);
            $row->update([
                'status' => self::persistStatus($result),
                'lastError' => $result['ok'] ? null : ($result['error'] ?? 'Send failed'),
            ]);
            if ($result['ok']) {
                $sent++;
            }
        }

        return $sent;
    }

    /** Student messages follow the lead's current number. Parent and counsellor alerts stay on their own number. */
    public static function address(WhatsAppMessage $row): ?string
    {
        $lead = $row->lead;
        if (! $lead) {
            return $row->toPhone;
        }
        if ($row->template === 'hot-alert') {
            return $row->toPhone ?: $lead->phone;
        }
        if ($row->template === 'nurture-7' && $lead->parentPhone) {
            return $lead->parentPhone;
        }

        return $lead->phone ?: $row->toPhone;
    }

    public static function rememberAddress(WhatsAppMessage $row): ?string
    {
        $next = self::address($row);
        if ($next && $next !== $row->toPhone) {
            $row->update(['toPhone' => $next]);
        }

        return $next;
    }

    public static function syncLeadPhones(?string $leadId = null): void
    {
        $query = WhatsAppMessage::query()->with('lead')->whereNotNull('leadId');
        if ($leadId) {
            $query->where('leadId', $leadId);
        }
        foreach ($query->get() as $row) {
            self::rememberAddress($row);
        }
    }

    public static function channelToken(): string
    {
        return trim((string) env('WAUPER_CHANNEL_TOKEN', env('WHATSAPP_TOKEN', '')));
    }

    public static function phoneId(): string
    {
        return trim((string) env('WAUPER_PHONE_ID', env('WHATSAPP_PHONE_ID', '')));
    }

    /** @param array{ok: bool, skipped?: bool, retryable?: bool, error?: string} $result */
    public static function persistStatus(array $result): string
    {
        if (! empty($result['ok'])) {
            return 'SENT';
        }
        if (! empty($result['windowExpired'])) {
            return 'SKIPPED';
        }
        if (! empty($result['skipped']) || ! empty($result['retryable'])) {
            return 'QUEUED';
        }

        return 'FAILED';
    }

    public static function is24hWindowError(string $error, ?int $status = null): bool
    {
        return (bool) preg_match('/131047|more than 24 hours|outside the 24/i', $error) || $status === 131047;
    }

    public static function isRetryableError(string $error, ?int $status = null): bool
    {
        if (in_array($status, [401, 402, 408, 429], true) || ($status !== null && $status >= 500)) {
            return true;
        }

        return (bool) preg_match('/131042|130429|133016|unauthorized|payment method|business eligibility|wallet|credit line|insufficient (coin|wallet|balance)|number status|not registered|not connected|not active|channel not active|\bpending\b|graph 401|oauth/i', $error);
    }

    /**
     * @param  mixed  $payload
     */
    public static function graphError($payload, int $status): string
    {
        if (is_string(data_get($payload, 'error')) && trim((string) data_get($payload, 'error')) !== '') {
            return Str::limit(trim((string) data_get($payload, 'error')), 500);
        }
        $code = data_get($payload, 'error.code');
        $sub = data_get($payload, 'error.error_subcode');
        $message = (string) data_get($payload, 'error.message', data_get($payload, 'message', ''));
        $user = (string) data_get($payload, 'error.error_user_msg', '');
        $details = (string) data_get($payload, 'error.error_data.details', '');
        $parts = array_values(array_filter([
            $code !== null && $code !== '' ? (string) $code : null,
            $sub !== null && $sub !== '' ? (string) $sub : null,
            $message !== '' ? $message : null,
            $user !== '' && $user !== $message ? $user : null,
            $details !== '' ? $details : null,
        ]));
        if ($parts) {
            return Str::limit(implode(': ', $parts), 500);
        }
        if (is_array($payload) && $payload) {
            return Str::limit((string) json_encode($payload), 500);
        }

        return 'Graph '.$status;
    }

    /** @return array{ok: bool, error?: string, retryable?: bool, skipped?: bool, status?: int} */
    private static function deliver(string $phoneId, string $token, string $to, string $template, string $body): array
    {
        $envKey = 'WHATSAPP_TEMPLATE_'.strtoupper(str_replace('-', '_', $template));
        $templateName = trim((string) env($envKey, ''));
        $payload = [
            'messaging_product' => 'whatsapp',
            'to' => ltrim($to, '+'),
        ];
        $document = match ($template) {
            'brochure' => 'xchm-prospectus-2026-27.pdf',
            'catalog' => 'xchm-course-catalog-2026-27.pdf',
            default => null,
        };
        if ($templateName !== '') {
            $payload['type'] = 'template';
            $payload['template'] = ['name' => $templateName, 'language' => ['code' => 'en']];
        } elseif ($document && preg_match('~https?://(?:127\.0\.0\.1|localhost|\[::1\])(?::\d+)?/docs/'.preg_quote($document, '~').'$~i', trim($body))) {
            // Loopback URLs cannot be opened by students. Only upload these two
            // fixed assets, never a filesystem path derived from a message.
            $file = public_path('docs/'.$document);
            if (! is_readable($file)) {
                return ['ok' => false, 'error' => 'Admissions PDF missing'];
            }
            try {
                $upload = Http::withToken($token)->timeout(25)
                    ->attach('file', file_get_contents($file), $document, ['Content-Type' => 'application/pdf'])
                    ->post(dirname(self::messagesUrl($phoneId)).'/media', [
                        'messaging_product' => 'whatsapp',
                        'type' => 'application/pdf',
                    ]);
            } catch (\Illuminate\Http\Client\ConnectionException) {
                return ['ok' => false, 'retryable' => true, 'error' => 'WhatsApp PDF upload unavailable'];
            }
            $mediaId = $upload->json('id') ?? $upload->json('data.id');
            if (! $upload->successful() || ! is_scalar($mediaId) || ! ctype_digit((string) $mediaId)) {
                return [
                    'ok' => false, 'error' => 'WhatsApp PDF upload failed (HTTP '.$upload->status().')',
                    'retryable' => $upload->serverError() || $upload->status() === 429,
                ];
            }
            $payload['type'] = 'document';
            $payload['document'] = [
                'id' => (string) $mediaId,
                'filename' => $document,
                'caption' => $template === 'brochure'
                    ? 'Xavier College of Hotel Management | Campus & student life · 2026–27'
                    : 'Xavier course catalogue | Compare BHM and Diploma · 2026–27',
            ];
        } else {
            $payload['type'] = 'text';
            $payload['text'] = ['body' => $body];
        }
        $first = self::postMessage($phoneId, $token, $payload);
        if ($first['ok']) {
            return $first;
        }
        $isConversationalReply = in_array($template, ['whatsapp-reply', 'kit-offer', 'kit-answer', 'kit-close', 'brochure', 'catalog', 'events'], true);
        if (in_array($payload['type'], ['text', 'document'], true) && self::is24hWindowError((string) ($first['error'] ?? ''), $first['status'] ?? null)) {
            if ($isConversationalReply) {
                return [
                    'ok' => false,
                    'windowExpired' => true,
                    'retryable' => false,
                    'status' => $first['status'] ?? 400,
                    'error' => 'Outside 24-hour WhatsApp session window',
                ];
            }
            $fallback = self::postMessage($phoneId, $token, [
                'messaging_product' => 'whatsapp',
                'to' => ltrim($to, '+'),
                'type' => 'template',
                'template' => ['name' => 'hello_world', 'language' => ['code' => 'en']],
            ]);
            if ($fallback['ok']) {
                return $fallback;
            }
            $fallback['retryable'] = self::isRetryableError((string) ($fallback['error'] ?? ''), $fallback['status'] ?? null);

            return $fallback;
        }
        $first['retryable'] = self::isRetryableError((string) ($first['error'] ?? ''), $first['status'] ?? null);

        return $first;
    }

    /**
     * Mark the student's message as read and show "typing…" in their chat.
     * Meta keeps the indicator for about 25 seconds, or until the next
     * outbound message — whichever comes first.
     */
    public static function showTyping(string $messageId): bool
    {
        $messageId = trim($messageId);
        $token = self::channelToken();
        $phoneId = self::phoneId();
        if ($messageId === '' || $token === '' || $phoneId === '') {
            return false;
        }
        if (! filter_var(env('WAUPER_TYPING_INDICATOR', true), FILTER_VALIDATE_BOOLEAN)) {
            return false;
        }
        $payload = [
            'messaging_product' => 'whatsapp',
            'status' => 'read',
            'message_id' => $messageId,
            'typing_indicator' => ['type' => 'text'],
        ];
        // Typing indicators only exist on recent Graph versions. Try the
        // channel's configured version first, then a current one.
        $versions = array_values(array_unique(array_filter([
            self::graphVersion(),
            trim((string) env('WAUPER_TYPING_VERSION', 'v23.0')) ?: 'v23.0',
        ])));
        foreach ($versions as $version) {
            try {
                $response = Http::withToken($token)->timeout(6)->post(self::messagesUrl($phoneId, $version), $payload);
            } catch (\Throwable) {
                continue;
            }
            if ($response->successful()) {
                return true;
            }
        }

        return false;
    }

    private static function graphVersion(): string
    {
        return trim((string) env('WAUPER_GRAPH_VERSION', 'v19.0')) ?: 'v19.0';
    }

    private static function messagesUrl(string $phoneId, ?string $version = null): string
    {
        $base = rtrim((string) env('WAUPER_META_URL', 'https://crmapi.wauper.com/api/meta'), '/');
        $version = $version ?: self::graphVersion();

        return "{$base}/{$version}/{$phoneId}/messages";
    }

    /** @param array<string, mixed> $payload @return array{ok: bool, error?: string, status?: int} */
    private static function postMessage(string $phoneId, string $token, array $payload): array
    {
        try {
            $response = Http::withToken($token)->timeout(20)->post(self::messagesUrl($phoneId), $payload);
        } catch (\Throwable $error) {
            return ['ok' => false, 'retryable' => true, 'error' => Str::limit($error->getMessage(), 500)];
        }
        if ($response->successful()) {
            return ['ok' => true, 'status' => $response->status()];
        }
        $message = self::graphError($response->json(), $response->status());

        return ['ok' => false, 'status' => $response->status(), 'error' => $message];
    }
}

