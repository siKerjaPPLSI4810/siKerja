<?php

namespace App\Http\Resources;

use App\Models\SalaryReport;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SalaryReportMonitoringResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $group = $this->resource;

        return [
            'company_profile_id' => $group['company_profile_id'],
            'company_name' => $group['company_name'],
            'period_month' => $group['period_month'],
            'period_year' => $group['period_year'],
            'period_label' => SalaryReport::MONTH_NAMES[$group['period_month']].' '.$group['period_year'],
            'report_existence_status' => $group['report_existence_status'],
            'recorded_report_count' => $group['recorded_report_count'],
            'distinct_reported_worker_count' => $group['distinct_reported_worker_count'],
            'expected_worker_count' => $group['expected_worker_count'],
            'covered_worker_count' => $group['covered_worker_count'],
            'missing_worker_count' => $group['missing_worker_count'],
            'reporting_completeness_status' => $group['reporting_completeness_status'],
            'completeness_percentage' => $group['completeness_percentage'],
            'data_quality_flags' => $group['data_quality_flags'],
        ];
    }
}
