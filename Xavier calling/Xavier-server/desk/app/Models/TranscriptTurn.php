<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TranscriptTurn extends Model
{
    public $incrementing = false;

    public $timestamps = false;

    protected $table = 'TranscriptTurn';

    protected $keyType = 'string';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'createdAt' => 'datetime',
        ];
    }

    public function call()
    {
        return $this->belongsTo(Call::class, 'callId');
    }
}
