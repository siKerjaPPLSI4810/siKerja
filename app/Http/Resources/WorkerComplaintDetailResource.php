<?php

namespace App\Http\Resources;

use App\Models\WorkerComplaint;
use App\Models\WorkerComplaintHistory;
use Illuminate\Http\Request;

class WorkerComplaintDetailResource extends WorkerComplaintListResource
{
    public function toArray(Request $request): array
    {
        $row = $this->resource['complaint'];
        $data = $this->metadata($row);
        if (property_exists($row, 'description')) {
            $data['title'] = $row->title;
            $data['description'] = $row->description;
        }
        if (property_exists($row, 'reporter_name')) {
            $data['reporter'] = ['display_name' => $row->reporter_name];
        }
        if (isset($this->resource['history'])) {
            $history = $this->resource['history'];
            $data['history'] = [
                'data' => $history['data']->map(fn (object $event): array => [
                    'action_type' => self::knownCode($event->action_type, [
                        WorkerComplaintHistory::ACTION_STATUS_CHANGED, WorkerComplaintHistory::ACTION_NOTE_ADDED,
                    ]),
                    'previous_status' => self::knownCode($event->previous_status, WorkerComplaint::STATUSES),
                    'new_status' => self::knownCode($event->new_status, WorkerComplaint::STATUSES),
                    'occurred_at' => self::date($event->occurred_at, 'UTC'),
                ] + (property_exists($event, 'handling_note') ? ['handling_note' => $event->handling_note] : []))->all(),
                'meta' => $history['meta'],
            ];
        }
        if (property_exists($row, 'evidence_present')) {
            $data['evidence'] = ['state' => (int) $row->evidence_present === 1 ? 'recorded_unverified' : 'absent'];
        }
        if (isset($this->resource['actions'])) {
            $data['actions'] = $this->resource['actions'];
        }

        return $data;
    }
}
