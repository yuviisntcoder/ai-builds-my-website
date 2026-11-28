<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GenerationLog extends Model
{
    protected $fillable = ['project_id', 'section_key', 'status', 'error_message'];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }
}