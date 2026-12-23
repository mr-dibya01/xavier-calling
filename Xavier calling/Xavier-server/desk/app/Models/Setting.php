<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Setting extends Model
{
    public $incrementing = false;

    public $timestamps = false;

    protected $table = 'Setting';

    protected $primaryKey = 'key';

    protected $keyType = 'string';

    protected $guarded = [];

    public static function value(string $key, string $fallback = ''): string
    {
        return static::query()->where('key', $key)->value('value') ?? $fallback;
    }
}
