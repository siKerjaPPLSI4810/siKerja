<?php

namespace App\Http\Controllers\Government;

use App\Http\Controllers\Controller;
use App\Http\Requests\Government\ListSalaryReportMonitoringRequest;
use App\Models\SalaryReport;
use App\Services\SalaryReportPopulationPolicy;
use App\Services\SalaryReportMonitoringQuery;
use Illuminate\Http\Response;
use Throwable;

class SalaryReportMonitoringController extends Controller
{
    public function index(ListSalaryReportMonitoringRequest $request, SalaryReportMonitoringQuery $query): Response
    {
        $filters = $request->filters();
        $input = $request->validated();
        $page = (int) ($input['page'] ?? 1);
        $perPage = (int) ($input['per_page'] ?? 15);
        $queryParameters = array_filter($filters, fn ($value) => $value !== null) + ['per_page' => $perPage];
        $route = 'government.salary-report-monitoring.index';
        $policy = $request->populationPolicy();
        $snapshot = ($filters['population_scope'] ?? null) === SalaryReportPopulationPolicy::SNAPSHOT;

        try {
            $groups = $query->paginate($filters, $page, $perPage, $policy);
        } catch (Throwable $exception) {
            report($exception);

            return response()->view('government.salary-report-monitoring.index', [
                'groups' => null,
                'filters' => $filters,
                'dataState' => 'load_error',
                'policy' => $policy,
                'retryUrl' => route($route, $queryParameters + ['page' => $page]),
            ], 500)->header('Cache-Control', 'no-store, private');
        }

        $groups->through(function (array $group): array {
            $group['period_label'] = SalaryReport::MONTH_NAMES[$group['period_month']].' '.$group['period_year'];

            return $group;
        });

        $hasFilters = $filters['q'] !== null || $filters['period_month'] !== null || $filters['period_year'] !== null;
        $dataState = match (true) {
            $groups->currentPage() > $groups->lastPage() => 'page_out_of_range',
            $groups->total() === 0 => $hasFilters ? 'no_results' : 'empty',
            default => 'ready',
        };

        return response()->view('government.salary-report-monitoring.index', [
            'groups' => $groups,
            'filters' => $filters,
            'dataState' => $dataState,
            'firstPageUrl' => route($route, $queryParameters),
            'scope' => $policy->metadata($snapshot),
            'policy' => $policy,
        ])->header('Cache-Control', 'no-store, private');
    }
}
