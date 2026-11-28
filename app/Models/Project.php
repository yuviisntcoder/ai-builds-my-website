<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Project extends Model
{
    // only these columns can be set with Project::create([...])
    protected $fillable = [
        'token', 'business_name', 'city', 'status', 'slug', 'published_at',
    ];

    protected $casts = ['published_at' => 'datetime'];

    public function sources(): HasMany
    {
        return $this->hasMany(Source::class);
    }

    public function facts(): HasMany
    {
        return $this->hasMany(Fact::class);
    }

    public function sections(): HasMany
    {
        return $this->hasMany(Section::class)->orderBy('position');
    }

    public function logs(): HasMany
    {
        return $this->hasMany(GenerationLog::class);
    }
}