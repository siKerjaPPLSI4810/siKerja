<?php

namespace App\Http\Controllers\Government;

use App\Http\Controllers\Controller;
use App\Http\Requests\Government\ListSalaryComplianceMonitoringWebRequest;
use App\Http\Resources\SalaryComplianceMonitoringResource;
use App\Services\SalaryComplianceComparisonContextPolicy;
use App\Services\SalaryComplianceMonitoringQuery;
use Illuminate\Http\Response;

class SalaryComplianceMonitoringController extends Controller
{
    public function index(
        ListSalaryComplianceMonitoringWebRequest $request,
        SalaryComplianceMonitoringQuery $query,
        SalaryComplianceComparisonContextPolicy $comparisonPolicy,
    ): Response {
        $filters = array_filter($request->validated(), static fn ($value) => $value !== null);
        $groups = $query->paginate($request->grant(), $filters, $comparisonPolicy->approval($request->user()));
        $groups->through(fn (array $row): array => (new SalaryComplianceMonitoringResource($row))->toArray($request));
        $groups->withPath(route('government.salary-compliance-monitoring.index'))->appends($filters);

        $hasFilters = isset($filters['q']) || isset($filters['period_month']) || isset($filters['period_year']);
        $hasUnavailable = $groups->getCollection()->contains('comparison_status', 'unavailable');
        $hasComparison = $groups->getCollection()->contains(fn (array $row) => $row['comparison_status'] !== 'unavailable');
        $state = match (true) {
            $groups->currentPage() > $groups->lastPage() => 'page_out_of_range',
            $groups->total() === 0 => $hasFilters ? 'no_results' : 'empty',
            ! $hasComparison => 'all_unavailable',
            $hasUnavailable => 'mixed',
            default => 'comparable',
        };

        return response()->view('government.salary-compliance-monitoring.index', [
            'dataState' => $state,
            'groups' => $groups,
            'filters' => $filters,
            'firstPageUrl' => $groups->url(1),
        ])->header('Cache-Control', 'private, no-store');
    }
}
