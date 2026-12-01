<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class PsychologicalAttemptQuestion extends Model
{
    protected $fillable = ['source_question_id', 'question_text', 'category', 'question_order', 'options', 'scores'];

    protected $hidden = ['scores'];

    protected function casts(): array
    {
        return ['options' => 'array', 'scores' => 'array'];
    }

    public function attempt(): BelongsTo
    {
        return $this->belongsTo(PsychologicalTestAttempt::class, 'psychological_test_attempt_id');
    }

    public function answer(): HasOne
    {
        return $this->hasOne(PsychologicalAttemptAnswer::class);
    }
}
