<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DialJob extends Model
{
    public $incrementing = false;

    protected $table = 'DialJob';

    protected $keyType = 'string';

    protected $guarded = [];

    const CREATED_AT = 'createdAt';

    const UPDATED_AT = 'updatedAt';

    protected function casts(): array
    {
        return ['nextAttemptAt' => 'datetime'];
    }

    public function lead()
    {
        return $this->belongsTo(Lead::class, 'leadId');
    }

    public function campaign()
    {
        return $this->belongsTo(Campaign::class, 'campaignId');
    }
}
