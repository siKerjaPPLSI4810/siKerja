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
        'scoring_snapshot',
    ];

    protected function casts(): array
    {
        return [
            'category_scores' => 'array',
            'passed_standard' => 'boolean',
            'completed_at' => 'datetime',
            'scoring_snapshot' => 'array',
        ];
    }

    public function attempt(): BelongsTo
    {
        return $this->belongsTo(PsychologicalTestAttempt::class, 'psychological_test_attempt_id');
    }

    public function test(): BelongsTo
    {
        return $this->belongsTo(PsychologicalTest::class, 'psychological_test_id');
    }

    public function jobseekerProfile(): BelongsTo
    {
        return $this->belongsTo(JobseekerProfile::class, 'jobseeker_profile_id');
    }
}
