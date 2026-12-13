<?php

namespace App\Http\Controllers\Government;

use App\Http\Controllers\Controller;
use App\Http\Requests\Government\ListWorkerComplaintRequest;
use App\Http\Requests\Government\ShowWorkerComplaintRequest;
use App\Http\Requests\Government\UpdateWorkerComplaintRequest;
use App\Http\Resources\WorkerComplaintDetailResource;
use App\Http\Resources\WorkerComplaintListResource;
use App\Services\WorkerComplaintMonitoringQuery;
use App\Services\WorkerComplaintHandlingService;
use Illuminate\Http\JsonResponse;

class WorkerComplaintMonitoringDataController extends Controller
{
    public function index(ListWorkerComplaintRequest $request, WorkerComplaintMonitoringQuery $query): JsonResponse
    {
        $grant = $request->grant();
        $list = $query->paginate($grant, $request->validated());
        $includeDetailUrl = in_array('read_detail', $grant['capabilities'], true);

        return response()->json([
            'data' => $list['data']->map(fn (object $row): array => (new WorkerComplaintListResource($row, $includeDetailUrl))->resolve($request)),
            'meta' => $list['meta'],
        ])->header('Cache-Control', 'private, no-store');
    }

    public function show(ShowWorkerComplaintRequest $request, WorkerComplaintMonitoringQuery $query): JsonResponse
    {
        $detail = $query->detail($request->grant(), $request->complaintId(), (int) $request->validated('history_page', 1));

        return response()->json([
            'data' => (new WorkerComplaintDetailResource($detail))->resolve($request),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function update(UpdateWorkerComplaintRequest $request, WorkerComplaintHandlingService $handling): JsonResponse
    {
        $input = $request->validated();
        $result = $handling->handle($request->user(), $request->grant(), $request->complaintId(),
            $input['action'], $input['expected_version'], $input['handling_note'], $input['new_status'] ?? null);

        return response()->json(['data' => $result])->header('Cache-Control', 'private, no-store');
    }
}
