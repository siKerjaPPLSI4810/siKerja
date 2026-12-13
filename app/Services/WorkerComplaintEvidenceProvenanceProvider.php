<?php

namespace App\Services;

class WorkerComplaintEvidenceProvenanceProvider
{
    public function verifies(int $complaintId, string $storageKey): bool
    {
        // No approved authority verifies case/key ownership on the complaint_evidence disk yet.
        return false;
    }
}
