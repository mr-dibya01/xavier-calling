<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WhatsAppMessage extends Model
{
    public $incrementing = false;

    public $timestamps = false;

    protected $table = 'WhatsAppMessage';

    protected $keyType = 'string';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'sendAt' => 'datetime',
            'createdAt' => 'datetime',
        ];
    }

    public function lead()
    {
        return $this->belongsTo(Lead::class, 'leadId');
    }

    public function followUp()
    {
        return $this->belongsTo(FollowUp::class, 'followUpId');
    }
}
