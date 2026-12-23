<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class KnowledgeArticle extends Model
{
    public $incrementing = false;

    public $timestamps = false;

    protected $table = 'KnowledgeArticle';

    protected $keyType = 'string';

    protected $guarded = [];

    const UPDATED_AT = 'updatedAt';

    const CREATED_AT = null;
}
