<?php

namespace App\Services;

use App\Models\User;

class SalaryComplianceAccessPolicy
{
    /**
     * Return a trusted grant with explicit company scope, or null to deny.
     * There is no production authority source yet. Bindings must derive the
     * grant from the authenticated actor, independently of HTTP filters.
     *
     * @return array{company_ids: list<int>, wage_type: string, report_currency: string}|null
     */
    public function grant(User $actor): ?array
    {
        return null;
    }
}
