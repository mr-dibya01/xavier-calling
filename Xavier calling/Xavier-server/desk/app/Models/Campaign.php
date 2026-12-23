<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Campaign extends Model
{
    public $incrementing = false;

    protected $table = 'Campaign';

    protected $keyType = 'string';

    protected $guarded = [];

    const CREATED_AT = 'createdAt';

    const UPDATED_AT = 'updatedAt';
}
