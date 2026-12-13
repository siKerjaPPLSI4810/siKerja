<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WorkerComplaintHistory extends Model
{
    public const ACTION_STATUS_CHANGED = 'status_changed';
    public const ACTION_NOTE_ADDED = 'note_added';

    public $timestamps = false;

    protected $guarded = ['*'];

    protected $hidden = ['handling_note'];

    protected function casts(): array
    {
        return [
            'resulting_version' => 'integer',
            'occurred_at' => 'immutable_datetime',
        ];
    }

    public function complaint(): BelongsTo
    {
        return $this->belongsTo(WorkerComplaint::class, 'worker_complaint_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
