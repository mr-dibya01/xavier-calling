<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LoginThrottle extends Model
{
    public $incrementing = false;

    public $timestamps = false;

    protected $table = 'LoginThrottle';

    protected $primaryKey = 'key';

    protected $keyType = 'string';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'windowStart' => 'datetime',
            'lockedUntil' => 'datetime',
        ];
    }
}
