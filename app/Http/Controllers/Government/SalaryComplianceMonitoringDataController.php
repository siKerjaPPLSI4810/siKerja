<?php

namespace App\Http\Controllers\Government;

use App\Http\Controllers\Controller;
use App\Http\Requests\Government\ListSalaryComplianceMonitoringRequest;
use App\Http\Resources\SalaryComplianceMonitoringResource;
use App\Services\SalaryComplianceComparisonContextPolicy;
use App\Services\SalaryComplianceMonitoringQuery;
use Illuminate\Http\JsonResponse;

class SalaryComplianceMonitoringDataController extends Controller
{
    public function index(
        ListSalaryComplianceMonitoringRequest $request,
        SalaryComplianceMonitoringQuery $query,
        SalaryComplianceComparisonContextPolicy $comparisonPolicy,
    ): JsonResponse {
        $filters = $request->validated();
        $page = $query->paginate($request->grant(), $filters, $comparisonPolicy->approval($request->user()));
        $page->appends(array_filter($filters, static fn ($value) => $value !== null));

        return SalaryComplianceMonitoringResource::collection($page)->additional([
            'meta' => [
                'filters' => $filters,
                'population_basis' => 'attributable_recorded_worker_periods',
                'benchmark_scope' => 'general_numeric',
                'supported_wage_types' => ['UMP', 'UMK'],
                'comparison_available' => false,
                'comparison_evaluator_supported' => true,
                'limitations' => ['verified_employment_location_required', 'production_comparison_approval_pending'],
            ],
        ])->response()->header('Cache-Control', 'private, no-store');
    }
}
