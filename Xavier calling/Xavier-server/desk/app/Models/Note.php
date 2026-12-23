<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Note extends Model
{
    public $incrementing = false;

    public $timestamps = false;

    protected $table = 'Note';

    protected $keyType = 'string';

    protected $guarded = [];

    const CREATED_AT = 'createdAt';

    const UPDATED_AT = null;

    public function author()
    {
        return $this->belongsTo(User::class, 'authorId');
    }
}
