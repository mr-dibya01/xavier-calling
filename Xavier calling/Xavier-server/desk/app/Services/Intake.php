<?php

namespace App\Services;

use App\Models\Counsellor;
use App\Models\Lead;
use App\Support\Desk;
use Illuminate\Support\Carbon;

class Intake
{
    public static function phone(?string $value): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $value) ?? '';
        if (strlen($digits) === 10) {
            $digits = '91'.$digits;
        }
        if (strlen($digits) < 11 || strlen($digits) > 15) {
            return null;
        }

        return '+'.$digits;
    }

    public static function ownerId(): ?string
    {
        $row = Counsellor::query()->where('available', true)->withCount('leads')->orderBy('leads_count')->orderBy('name')->first();

        return $row?->id;
    }

    public static function code(): string
    {
        do {
            $code = strtoupper(substr(bin2hex(random_bytes(4)), 0, 6));
        } while (Lead::query()->where('referralCode', $code)->exists());

        return $code;
    }

    public static function receive(array $input): array
    {
        $phone = self::phone($input['phone'] ?? null);
        if (! $phone) {
            return ['ok' => false, 'error' => 'Enter a valid mobile number.'];
        }
        $existing = Lead::query()->where('phone', $phone)->first();
        if ($existing) {
            return ['ok' => true, 'lead' => $existing, 'created' => false];
        }
        $consent = (bool) ($input['consent'] ?? false);
        $lead = Lead::query()->create([
            'id' => Desk::id(),
            'name' => Desk::englishName(trim((string) ($input['name'] ?? ''))) ?: 'New student',
            'phone' => $phone,
            'email' => $input['email'] ?? null,
            'city' => $input['city'] ?? null,
            'stream' => $input['stream'] ?? null,
            'percentage' => isset($input['percentage']) && $input['percentage'] !== '' ? (float) $input['percentage'] : null,
            'appearing' => (bool) ($input['appearing'] ?? false),
            'courseInterest' => $input['course'] ?? null,
            'intakeYear' => $input['intake'] ?? '2026-27',
            'language' => $input['language'] ?? 'AUTO',
            'source' => $input['source'] ?? 'website',
            'consent' => $consent,
            'callbackOk' => false,
            'parentDecision' => $input['parentDecision'] ?? null,
            'referredByCode' => $input['referredByCode'] ?? null,
            'referralCode' => self::code(),
            'isTest' => false,
            'status' => 'NEW',
            'score' => 'UNQUALIFIED',
            'ownerId' => $input['ownerId'] ?? self::ownerId(),
            'createdAt' => Carbon::now(),
            'updatedAt' => Carbon::now(),
        ]);

        return ['ok' => true, 'lead' => $lead, 'created' => true];
    }

    public static function nextOpen(int $start, int $end): Carbon
    {
        $now = Carbon::now('Asia/Kolkata');
        $slot = $now->copy();
        if ($now->hour < $start) {
            $slot->setTime($start, 0);
        } elseif ($now->hour >= $end) {
            $slot->addDay()->setTime($start, 0);
        }

        return $slot->utc();
    }
}
