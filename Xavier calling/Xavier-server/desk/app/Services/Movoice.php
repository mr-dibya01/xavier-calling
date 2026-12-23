<?php

namespace App\Services;

use App\Models\Lead;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use RuntimeException;

class Movoice
{
    public static function ready(): bool
    {
        return filled(config('services.movoice.key')) && filled(config('services.movoice.agent'))
            && str_starts_with((string) config('services.movoice.base'), 'https://');
    }

    public static function signed(string $timestamp, string $signature, string $raw): bool
    {
        $secret = config('services.movoice.secret');
        if (blank($secret) || ! ctype_digit($timestamp) || abs(now()->timestamp - (int) $timestamp) > 300) {
            return false;
        }

        return hash_equals('sha256='.hash_hmac('sha256', $timestamp.'.'.$raw, $secret), $signature);
    }

    public function startCall(Lead $lead, ?string $dispatchKey = null): array
    {
        $number = preg_replace('/[\s().-]/', '', (string) $lead->phone);
        if (preg_match('/^0?(\d{10})$/D', $number, $matches)) {
            $number = '+91'.$matches[1];
        } elseif (preg_match('/^91\d{10}$/D', $number)) {
            $number = '+'.$number;
        }
        if (! preg_match('/^\+[1-9]\d{1,14}$/D', $number)) {
            throw new RuntimeException('Enter a valid phone number with country code.');
        }

        $data = $this->request('/calls', [
            'agentId' => config('services.movoice.agent'),
            'phoneNumber' => $number,
            'contextData' => ['crmLeadId' => (string) $lead->id,
                'conversationStyle' => trim(file_get_contents(resource_path('admissions/romi-voice.txt'))),
                'feeInstructions' => CourseFees::callInstructions(),
                'courseInterest' => (string) $lead->courseInterest,
                ...($dispatchKey ? ['callPurpose' => 'Scheduled admissions follow-up. Introduce yourself and check whether now is convenient.'] : []),
                ...(Copy::isPlaceholderName($lead->name)
                ? ['name' => '', 'nameInstruction' => 'Ask for the caller’s full name and confirm the spelling. Respect a refusal.']
                : ['name' => $lead->name])],
        ], $dispatchKey ?? (string) Str::uuid())['data'];

        return array_merge($data, [
            'phoneNumber' => $number,
            'contextData' => ['crmLeadId' => (string) $lead->id],
            'agentId' => config('services.movoice.agent'),
        ]);
    }

    public function listCalls(?string $cursor = null): array
    {
        $params = ['status' => 'completed', 'per_page' => 50, 'agent_id' => config('services.movoice.agent')];
        if ($cursor !== null) {
            $params['cursor'] = $cursor;
        }

        return $this->request('/calls', $params);
    }

    public function getCall(string $id): array
    {
        return $this->request('/calls/'.rawurlencode($id), ['include_transcript' => 'true'])['data'];
    }

    public function listAgents(): array
    {
        return $this->request('/agents')['data'];
    }

    private function request(string $path, array $params = [], ?string $key = null): array
    {
        if (! self::ready()) {
            throw new RuntimeException('Movoice is not configured.');
        }
        $url = rtrim(config('services.movoice.base'), '/').$path;
        for ($attempt = 0; ; $attempt++) {
            $http = Http::withToken(config('services.movoice.key'))->acceptJson()
                ->withoutRedirecting()->connectTimeout(4)->timeout(12);
            try {
                $response = $key
                    ? $http->withHeaders(['Idempotency-Key' => $key])->post($url, $params)
                    : $http->get($url, $params);
            } catch (ConnectionException) {
                if ($attempt >= 2) {
                    throw new RuntimeException('Movoice did not respond. Check call history before trying again.');
                }
                Sleep::sleep(2 ** $attempt);

                continue;
            }
            if ($response->successful() && $response->json('success') === true && is_array($response->json('data'))) {
                return $response->json();
            }
            if ($attempt >= 2 || ! in_array($response->status(), [429, 500, 503], true)) {
                \Illuminate\Support\Facades\Log::warning('Movoice API error', [
                    'path' => $path,
                    'status' => $response->status(),
                    'body' => $response->json() ?? $response->body(),
                ]);
                throw new RuntimeException($response->json('error.message') ?: 'Movoice request failed ('.$response->status().').');
            }
            $delay = $response->header('Retry-After');
            Sleep::sleep($response->status() === 429 ? (ctype_digit($delay) ? (int) $delay : 60) : 2 ** $attempt);
        }
    }
}


