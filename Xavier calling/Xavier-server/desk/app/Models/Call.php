<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Call extends Model
{
    public $incrementing = false;

    public $timestamps = false;

    protected $table = 'Call';

    protected $keyType = 'string';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'startedAt' => 'datetime',
            'answeredAt' => 'datetime',
            'endedAt' => 'datetime',
            'createdAt' => 'datetime',
            'durationSec' => 'integer',
            'attemptNumber' => 'integer',
            'transferRequested' => 'boolean',
        ];
    }

    public function lead()
    {
        return $this->belongsTo(Lead::class, 'leadId');
    }

    public function counsellor()
    {
        return $this->belongsTo(Counsellor::class, 'counsellorId');
    }

    public function turns()
    {
        return $this->hasMany(TranscriptTurn::class, 'callId');
    }

    public function scopeVisibleTo($query, User $user)
    {
        $query->with('lead');
        if ($user->isAdmin()) {
            return $query;
        }

        $leadIds = $user->scopeLeads()->pluck('id');

        return $query->where(function ($inner) use ($user, $leadIds) {
            $inner->whereIn('leadId', $leadIds)
                ->orWhere('counsellorId', $user->counsellorId)
                ->orWhereNull('leadId')
                ->orWhereHas('lead', fn ($lead) => $lead->whereNull('ownerId'));
        });
    }
}
