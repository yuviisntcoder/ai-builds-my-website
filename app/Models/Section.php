<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Section extends Model
{
    protected $fillable = ['project_id', 'section_key', 'content', 'position'];

    // content is JSON in MySQL, but we read and write it as a PHP array
    protected $casts = ['content' => 'array'];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }
}