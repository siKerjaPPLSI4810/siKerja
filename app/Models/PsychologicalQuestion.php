<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PsychologicalQuestion extends Model
{
    protected $fillable = [
        'question_text', 'category', 'question_order',
        'option_a', 'option_b', 'option_c', 'option_d',
        'score_a', 'score_b', 'score_c', 'score_d',
    ];

    protected $hidden = ['score_a', 'score_b', 'score_c', 'score_d'];

    public function test(): BelongsTo
    {
        return $this->belongsTo(PsychologicalTest::class, 'psychological_test_id');
    }
}
