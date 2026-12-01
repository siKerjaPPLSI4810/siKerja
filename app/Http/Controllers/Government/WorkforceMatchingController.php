<?php

namespace App\Http\Controllers\Government;

use App\Http\Controllers\Controller;
use App\Http\Requests\Government\WorkforceMatchingRequest;
use App\Services\WorkforceMatchingService;
use Illuminate\Http\Response;

class WorkforceMatchingController extends Controller
{
    public function index(WorkforceMatchingRequest $request, WorkforceMatchingService $service): Response
    {
        $filters = $service->normalizeFilters($request->validated());
        $page = max(1, (int) $request->query('page', 1));
        $data = $service->match($filters, $page);

        return response()
            ->view('government.workforce-matching.index', $data)
            ->header('Cache-Control', 'no-store, private');
    }
}
