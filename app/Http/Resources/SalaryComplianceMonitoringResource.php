<?php

namespace App\Http\Resources;

use App\Models\SalaryReport;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SalaryComplianceMonitoringResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $row = $this->resource;
        $standard = $row['standard'];
        $resolved = $standard['resolution_status'] === 'resolved';

        return [
            'company_name' => $row['company_name'],
            'period_month' => $row['period_month'],
            'period_year' => $row['period_year'],
            'period_label' => SalaryReport::MONTH_NAMES[$row['period_month']].' '.$row['period_year'],
            'reported_amount' => $row['reported_amount'],
            'currency' => $row['currency'],
            'report_data_status' => $row['report_data_status'],
            'recorded_report_count' => $row['recorded_report_count'],
            'comparison_location' => $row['comparison_location'],
            'location_source' => $row['location_source'],
            'location_resolution_status' => $row['location_resolution_status'],
            'wage_type' => $row['wage_type'],
            'minimum_wage_amount' => $standard['amount'],
            'standard_resolution_status' => $standard['resolution_status'],
            'standard_effective_period' => $resolved ? [
                'from' => $standard['effective_from'],
                'until' => $standard['effective_until'],
            ] : null,
            'standard_source_reference' => $resolved ? [
                'issuer' => $standard['source_issuer'],
                'document_number' => $standard['source_document_number'],
                'url' => $standard['source_url'],
                'locator' => $standard['source_locator'],
            ] : null,
            'comparison_status' => $row['comparison_status'],
            'difference_amount' => $row['difference_amount'],
            'reason_codes' => $row['reason_codes'],
        ];
    }
}
