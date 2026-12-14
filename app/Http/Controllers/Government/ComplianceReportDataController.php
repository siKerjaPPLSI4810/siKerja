<?php

namespace App\Http\Controllers\Government;

use App\Http\Controllers\Controller;
use App\Http\Requests\Government\ComplianceReportRequest;
use App\Services\ComplianceReportService;
use Illuminate\Http\JsonResponse;

class ComplianceReportDataController extends Controller
{
    /**
     * PBI 3.5.2 - Sub-task 3.5.2.3: API laporan kepatuhan perusahaan per periode.
     * Mengembalikan data perusahaan, lowongan, gaji, dan pengaduan beserta hasil evaluasinya.
     */
    public function index(ComplianceReportRequest $request, ComplianceReportService $service): JsonResponse
    {
        $period = $request->period();

        return response()
            ->json(['data' => $service->report($period['month'], $period['year'])])
            ->header('Cache-Control', 'no-store, private');
    }
}