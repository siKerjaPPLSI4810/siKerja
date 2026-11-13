<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PsychologicalAttemptAnswer extends Model
{
    protected $fillable = ['selected_option'];

    public function question(): BelongsTo
    {
        return $this->belongsTo(PsychologicalAttemptQuestion::class, 'psychological_attempt_question_id');
    }
}
