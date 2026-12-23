<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Counsellor extends Model
{
    public $incrementing = false;

    public $timestamps = false;

    protected $table = 'Counsellor';

    protected $keyType = 'string';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['available' => 'boolean'];
    }

    public function user()
    {
        return $this->hasOne(User::class, 'counsellorId');
    }

    public function leads()
    {
        return $this->hasMany(Lead::class, 'ownerId');
    }

    public function calls()
    {
        return $this->hasMany(Call::class, 'counsellorId');
    }
}
