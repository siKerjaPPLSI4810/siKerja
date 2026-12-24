<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

class PsychologicalTestAttempt extends Model
{
    protected $fillable = ['jobseeker_profile_id', 'test_title', 'duration_minutes', 'started_at'];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'submitted_at' => 'datetime',
            'scoring_config' => 'array',
        ];
    }

    public function expiresAt(): Carbon
    {
        return $this->started_at->copy()->addMinutes($this->duration_minutes);
    }

    public function hasExpired(): bool
    {
        return now()->greaterThanOrEqualTo($this->expiresAt());
    }

    public function jobseekerProfile(): BelongsTo
    {
        return $this->belongsTo(JobseekerProfile::class);
    }

    public function test(): BelongsTo
    {
        return $this->belongsTo(PsychologicalTest::class, 'psychological_test_id');
    }

    public function questions(): HasMany
    {
        return $this->hasMany(PsychologicalAttemptQuestion::class)->orderBy('question_order')->orderBy('id');
    }

    public function answers(): HasManyThrough
    {
        return $this->hasManyThrough(PsychologicalAttemptAnswer::class, PsychologicalAttemptQuestion::class);
    }

    public function result(): HasOne
    {
        return $this->hasOne(PsychologicalTestResult::class);
    }
}
