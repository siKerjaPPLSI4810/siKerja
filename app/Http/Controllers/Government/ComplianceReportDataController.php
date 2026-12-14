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
     * Sub-task 3.5.2.5: menerima filter yang sama dengan halaman (month, year, province, result).
     */
    public function index(ComplianceReportRequest $request, ComplianceReportService $service): JsonResponse
    {
        $period = $request->period();
        $filters = $request->filters();

        return response()
            ->json(['data' => $service->report($period['month'], $period['year'], $filters['province'], $filters['result'])])
            ->header('Cache-Control', 'no-store, private');
    }
}