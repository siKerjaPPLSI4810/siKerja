<?php

namespace App\Http\Controllers\Government;

use App\Http\Controllers\Controller;
use App\Http\Requests\Government\ShowWorkerComplaintRequest;
use App\Services\WorkerComplaintAccessPolicy;
use App\Services\WorkerComplaintEvidenceResolver;
use App\Services\WorkerComplaintMonitoringQuery;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\HeaderUtils;

class WorkerComplaintEvidenceController extends Controller
{
    public function download(
        Request $request,
        WorkerComplaintAccessPolicy $policy,
        WorkerComplaintMonitoringQuery $query,
        WorkerComplaintEvidenceResolver $resolver,
    ): Response {
        $grant = $policy->authorize($request->user(), 'read_detail');
        abort_unless(in_array('download_evidence', $grant['capabilities'], true), 403);
        $id = ShowWorkerComplaintRequest::parseComplaintId($request->route('complaint'));
        abort_if($request->query() !== [], 422);

        $file = $resolver->attachment($query, $grant, $id);

        return response($file['bytes'], 200, [
            'Content-Type' => $file['mime'],
            'Content-Length' => (string) strlen($file['bytes']),
            'Content-Disposition' => HeaderUtils::makeDisposition('attachment', $file['filename']),
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
