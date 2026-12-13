<?php

namespace App\Services;

use App\Models\User;

class SalaryComplianceComparisonContextPolicy
{
    /**
     * Resolve approval from a trusted authority independently of salary access.
     * Period bounds are inclusive calendar months.
     *
     * @return array{mode: string, report_basis: string, benchmark_basis: string, currency: string,
     *     wage_types: list<string>, company_ids: list<int>, period_from: string, period_until: string,
     *     can_view_derived: bool}|null
     */
    public function approval(User $actor): ?array
    {
        return null;
    }
}
