<?php

namespace App\Http\Controllers\Government;

use App\Http\Controllers\Controller;
use App\Http\Requests\Government\WorkforceStatisticsRequest;
use App\Services\WorkforceStatisticsService;
use Illuminate\Http\Response;

class WorkforceStatisticsController extends Controller
{
    public function index(WorkforceStatisticsRequest $request, WorkforceStatisticsService $service): Response
    {
        $filters = $service->normalizeFilters($request->validated());
        $data = $service->buildDashboard($filters);

        return response()
            ->view('government.workforce-statistics.index', $data)
            ->header('Cache-Control', 'no-store, private');
    }
}
