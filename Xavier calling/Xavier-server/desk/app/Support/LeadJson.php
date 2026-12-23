<?php

namespace App\Support;

use App\Models\Call;
use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\Note;
use App\Models\User;

class LeadJson
{
    public static function card(Lead $lead, ?User $user = null): array
    {
        return [
            'id' => $lead->id,
            'name' => $lead->name,
            'phone' => $lead->phone,
            'city' => $lead->city,
            'course' => $lead->courseInterest,
            'score' => $lead->score,
            'status' => $lead->status,
            'source' => $lead->source,
            'consent' => (bool) $lead->consent,
            'hot' => $lead->score === 'HOT',
            'history' => $lead->isHistory(),
            'owner' => $lead->owner->name ?? null,
            'yours' => $user !== null && $lead->ownerId && $lead->ownerId === $user->counsellorId,
            'createdAt' => Desk::ist($lead->createdAt),
            'updatedAt' => Desk::ist($lead->updatedAt),
        ];
    }

    public static function full(Lead $lead, ?User $user = null): array
    {
        return [
            ...self::card($lead, $user),
            'email' => $lead->email,
            'parentPhone' => $lead->parentPhone,
            'studyLevel' => $lead->studyLevel,
            'stream' => $lead->stream,
            'percentage' => $lead->percentage,
            'appearing' => (bool) $lead->appearing,
            'intakeYear' => $lead->intakeYear,
            'bestTime' => $lead->bestTime,
            'language' => $lead->language,
            'interested' => $lead->interested,
            'parentDecision' => $lead->parentDecision,
            'budgetComfort' => $lead->budgetComfort,
            'referralCode' => $lead->referralCode,
            'followUps' => $lead->followUps->map(fn (FollowUp $item) => [
                'id' => $item->id,
                'reason' => $item->reason,
                'note' => $item->note ?? null,
                'previousContext' => $item->previousContext ?? null,
                'resolutionNote' => $item->resolutionNote ?? null,
                'status' => $item->status,
                'effectiveStatus' => $item->effectiveStatus(),
                'dueAt' => Desk::ist($item->dueAt),
                'parentFollowUpId' => $item->parentFollowUpId ?? null,
                'rescheduledToId' => $item->rescheduledToId ?? null,
                'completedAt' => $item->completedAt ? Desk::ist($item->completedAt) : null,
                'rescheduledAt' => ($item->rescheduledAt ?? null) ? Desk::ist($item->rescheduledAt) : null,
                'cancelledAt' => ($item->cancelledAt ?? null) ? Desk::ist($item->cancelledAt) : null,
                'counsellor' => $item->counsellor->name ?? null,
                'autoCall' => (bool) $item->autoCall,
            ])->values(),
            'calls' => $lead->calls->map(fn (Call $call) => [
                'id' => $call->id,
                'direction' => $call->direction,
                'status' => $call->status,
                'outcome' => $call->outcome,
                'when' => Desk::ist($call->startedAt),
            ])->values(),
            'notes' => $lead->notes
                ->reject(fn (Note $note) => str_starts_with((string) $note->body, 'Call enquiry'))
                ->map(fn (Note $note) => [
                    'id' => $note->id,
                    'body' => $note->body,
                    'when' => Desk::ist($note->createdAt),
                ])->values(),
        ];
    }
}
