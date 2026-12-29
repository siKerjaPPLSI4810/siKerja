<?php

namespace App\Services;

final readonly class WorkerComplaintAction
{
    public string $action;
    public int $expectedVersion;
    public string $handlingNote;
    public ?string $newStatus;

    /** @param array{action: string, expected_version: int|string, handling_note: string, new_status?: string} $validated */
    public function __construct(public int $complaintId, array $validated)
    {
        $this->action = $validated['action'];
        $this->expectedVersion = (int) $validated['expected_version'];
        $this->handlingNote = $validated['handling_note'];
        $this->newStatus = $validated['new_status'] ?? null;
    }

    public function historyEntry(string $previous, string $status, string $occurredAt): array
    {
        return [
            'worker_complaint_id' => $this->complaintId,
            'action_type' => $this->action,
            'previous_status' => $previous,
            'new_status' => $status,
            'handling_note' => $this->handlingNote,
            'resulting_version' => $this->expectedVersion + 1,
            'occurred_at' => $occurredAt,
        ];
    }
}
