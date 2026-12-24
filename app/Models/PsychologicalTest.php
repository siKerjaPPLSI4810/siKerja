<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PsychologicalTest extends Model
{
    protected $fillable = ['title', 'description', 'duration_minutes', 'is_active', 'created_by', 'scoring_version', 'scoring_config'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'scoring_config' => 'array',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function questions(): HasMany
    {
        return $this->hasMany(PsychologicalQuestion::class)->orderBy('question_order')->orderBy('id');
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(PsychologicalTestAttempt::class);
    }

    public function results(): HasMany
    {
        return $this->hasMany(PsychologicalTestResult::class);
    }
}
