<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PsychologicalTestResult extends Model
{
    protected $fillable = [
        'psychological_test_id',
        'jobseeker_profile_id',
        'total_score',
        'category_scores',
        'assessment_summary',
        'passed_standard',
        'completed_at',
        'scoring_version',
    ];

    protected function casts(): array
    {
        return [
            'category_scores' => 'array',
            'passed_standard' => 'boolean',
            'completed_at' => 'datetime',
        ];
    }

    public function attempt(): BelongsTo
    {
        return $this->belongsTo(PsychologicalTestAttempt::class, 'psychological_test_attempt_id');
    }
}
