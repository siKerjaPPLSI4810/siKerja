<?php

namespace App\Services;

class SalaryComplianceLocationProvider
{
    /**
     * Batch lookup of internally attested employment locations. Keys must match
     * the requested worker:year:month tuples. Multiple entries signify a conflict.
     * No historical employment location source is available in production.
     *
     * @param  array<string, object>  $groups
     * @return array<string, list<array<string, mixed>>>
     */
    public function forGroups(array $groups): array
    {
        return [];
    }
}
