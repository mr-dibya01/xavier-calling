<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CampusVisit extends Model
{
    public $incrementing = false;

    public $timestamps = false;

    protected $table = 'CampusVisit';

    protected $keyType = 'string';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'scheduledAt' => 'datetime',
            'dayReminderSent' => 'boolean',
            'hourReminderSent' => 'boolean',
            'createdAt' => 'datetime',
        ];
    }

    public function lead()
    {
        return $this->belongsTo(Lead::class, 'leadId');
    }
}
