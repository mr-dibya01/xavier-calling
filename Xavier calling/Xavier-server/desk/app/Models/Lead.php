<?php

namespace App\Models;

use App\Support\Desk;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;

class Lead extends Model
{
    public $incrementing = false;

    protected $table = 'Lead';

    protected $keyType = 'string';

    protected $guarded = [];

    const CREATED_AT = 'createdAt';

    const UPDATED_AT = 'updatedAt';

    protected function casts(): array
    {
        return [
            'consent' => 'boolean',
            'callbackOk' => 'boolean',
            'isTest' => 'boolean',
            'appearing' => 'boolean',
            'interested' => 'boolean',
            'percentage' => 'float',
        ];
    }

    public function owner()
    {
        return $this->belongsTo(Counsellor::class, 'ownerId');
    }

    public function followUps()
    {
        return $this->hasMany(FollowUp::class, 'leadId');
    }

    public function calls()
    {
        return $this->hasMany(Call::class, 'leadId');
    }

    public function visits()
    {
        return $this->hasMany(CampusVisit::class, 'leadId');
    }

    public function messages()
    {
        return $this->hasMany(WhatsAppMessage::class, 'leadId');
    }

    public function notes()
    {
        return $this->hasMany(Note::class, 'leadId');
    }

    public function scopeActive($query)
    {
        return $query->whereNotIn('status', ['NOT_INTERESTED', 'CLOSED']);
    }

    public function scopeHistory($query)
    {
        return $query->whereIn('status', ['NOT_INTERESTED', 'CLOSED']);
    }

    public function isHistory(): bool
    {
        return in_array($this->status, ['NOT_INTERESTED', 'CLOSED'], true);
    }

    protected function name(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value) => Desk::englishName($value) ?: (string) $value,
            set: fn (?string $value) => Desk::englishName($value) ?: (string) $value,
        );
    }

    protected function city(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value) => Desk::englishCity($value),
            set: fn (?string $value) => Desk::englishCity($value),
        );
    }

    protected function bestTime(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value) => Desk::englishBestTime($value),
            set: fn (?string $value) => Desk::englishBestTime($value),
        );
    }
}
