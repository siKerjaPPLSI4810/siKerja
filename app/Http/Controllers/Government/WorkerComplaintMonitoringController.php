<?php

namespace App\Http\Controllers\Government;

use App\Http\Controllers\Controller;
use App\Http\Requests\Government\ListWorkerComplaintWebRequest;
use App\Http\Requests\Government\ShowWorkerComplaintRequest;
use App\Http\Requests\Government\UpdateWorkerComplaintRequest;
use App\Http\Resources\WorkerComplaintDetailResource;
use App\Http\Resources\WorkerComplaintListResource;
use App\Services\WorkerComplaintEvidenceResolver;
use App\Services\WorkerComplaintHandlingService;
use App\Services\WorkerComplaintMonitoringQuery;
use Illuminate\Http\Response;
use Illuminate\Http\RedirectResponse;
use Illuminate\Pagination\LengthAwarePaginator;

class WorkerComplaintMonitoringController extends Controller
{
    public function index(WorkerComplaintMonitoringQuery $query): Response
    {
        if (config('worker_complaint_monitoring.enabled') !== true) {
            return response()->view('government.worker-complaints.index', ['state' => 'disabled'])
                ->header('Cache-Control', 'private, no-store');
        }

        $request = app(ListWorkerComplaintWebRequest::class);
        $grant = $request->grant();
        $filters = array_filter($request->validated(), static fn ($value) => $value !== null && $value !== '');
        $result = $query->paginate($grant, $filters);
        $meta = $result['meta'];
        $canReadDetail = in_array('read_detail', $grant['capabilities'], true);
        $items = $result['data']->map(function (object $row) use ($request, $canReadDetail): array {
            $item = (new WorkerComplaintListResource($row))->resolve($request);
            if ($canReadDetail) {
                $item['detail_url'] = route('government.worker-complaints.show', ['complaint' => $row->id], false);
            }

            return $item;
        });
        unset($filters['page']);
        $items = new LengthAwarePaginator($items, $meta['total'], $meta['per_page'], $meta['page'], [
            'path' => route('government.worker-complaints.index', [], false),
            'query' => $filters,
        ]);
        $state = match (true) {
            $meta['page'] > $meta['last_page'] => 'out_of_range',
            $meta['total'] > 0 => 'populated',
            isset($filters['q']) || isset($filters['status']) || isset($filters['complaint_type']) => 'filtered_empty',
            default => 'empty',
        };

        return response()->view('government.worker-complaints.index', compact('state', 'items', 'filters'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function show(
        ShowWorkerComplaintRequest $request,
        WorkerComplaintMonitoringQuery $query,
        WorkerComplaintEvidenceResolver $resolver,
    ): Response {
        $grant = $request->grant();
        $id = $request->complaintId();
        $detail = $query->detail($grant, $id, (int) $request->validated('history_page', 1));
        $complaint = (new WorkerComplaintDetailResource($detail))->resolve($request);
        $showComplaintListLink = in_array('read_list', $grant['capabilities'], true);

        if (isset($complaint['history'])) {
            $history = $complaint['history'];
            $meta = $history['meta'];
            $complaint['history'] = new LengthAwarePaginator($history['data'], $meta['total'], $meta['per_page'], $meta['page'], [
                'path' => route('government.worker-complaints.show', ['complaint' => $id], false),
                'pageName' => 'history_page',
            ]);
        }

        if (($complaint['evidence']['state'] ?? null) === 'recorded_unverified') {
            $key = $query->evidenceReference($grant, $id);
            $state = $resolver->referenceState($query, $id, $key);
            $complaint['evidence'] = ['state' => $state];
            if ($state === 'verified_reference') {
                $complaint['evidence']['url'] = route('government.worker-complaints.evidence.download', ['complaint' => $id], false);
            }
        }

        $handlingUrl = isset($complaint['actions'])
            ? route('government.worker-complaints.update', ['complaint' => $id], false) : null;

        return response()->view('government.worker-complaints.show', compact('complaint', 'showComplaintListLink', 'handlingUrl'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function update(UpdateWorkerComplaintRequest $request, WorkerComplaintHandlingService $handling): RedirectResponse
    {
        $input = $request->validated();
        $handling->handle($request->user(), $request->grant(), $request->complaintId(),
            $input['action'], (int) $input['expected_version'], $input['handling_note'], $input['new_status'] ?? null);

        return redirect()->route('government.worker-complaints.show', ['complaint' => $request->complaintId()], 303)
            ->with('status', 'Penanganan pengaduan berhasil disimpan.')
            ->header('Cache-Control', 'private, no-store');
    }
}
