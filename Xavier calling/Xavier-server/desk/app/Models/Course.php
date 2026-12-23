<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Course extends Model
{
    public $incrementing = false;

    public $timestamps = false;

    protected $table = 'Course';

    protected $keyType = 'string';

    protected $guarded = [];

    const UPDATED_AT = 'updatedAt';

    const CREATED_AT = null;
}
