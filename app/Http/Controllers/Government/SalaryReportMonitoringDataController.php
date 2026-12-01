<?php

namespace App\Http\Controllers\Government;

use App\Http\Controllers\Controller;
use App\Http\Requests\Government\ListSalaryReportMonitoringRequest;
use App\Http\Resources\SalaryReportMonitoringResource;
use App\Services\SalaryReportPopulationPolicy;
use App\Services\SalaryReportMonitoringQuery;
use Illuminate\Http\JsonResponse;

class SalaryReportMonitoringDataController extends Controller
{
    public function index(ListSalaryReportMonitoringRequest $request, SalaryReportMonitoringQuery $query): JsonResponse
    {
        $filters = $request->filters();
        $input = $request->validated();
        $policy = $request->populationPolicy();
        $snapshot = ($filters['population_scope'] ?? null) === SalaryReportPopulationPolicy::SNAPSHOT;
        $groups = $query->paginate($filters, (int) ($input['page'] ?? 1), (int) ($input['per_page'] ?? 15), $policy);

        return SalaryReportMonitoringResource::collection($groups)->additional([
            'filters' => $filters,
            'scope' => $policy->metadata($snapshot),
        ])->response()->header('Cache-Control', 'no-store, private');
    }
}
