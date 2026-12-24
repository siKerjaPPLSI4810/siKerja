<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PsychologicalTest extends Model
{
    protected $fillable = [
        'title',
        'description',
        'duration_minutes',
        'is_active',
        'created_by',
        'scoring_version',
        'scoring_config',
        'max_attempts',
        'cooldown_days',
        'recognized_score_policy',
        'min_questions_per_package',
        'max_questions_per_package',
        'min_questions_per_category',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'scoring_config' => 'array',
            'max_attempts' => 'integer',
            'cooldown_days' => 'integer',
            'min_questions_per_package' => 'integer',
            'max_questions_per_package' => 'integer',
            'min_questions_per_category' => 'integer',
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
