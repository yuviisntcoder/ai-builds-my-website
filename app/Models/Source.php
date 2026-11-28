<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Source extends Model
{
    protected $fillable = [
        'project_id', 'type', 'label', 'location', 'status', 'raw_text',
    ];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }
}