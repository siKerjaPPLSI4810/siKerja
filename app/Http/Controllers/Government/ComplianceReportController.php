<?php

namespace App\Http\Controllers\Government;

use App\Http\Controllers\Controller;
use App\Http\Requests\Government\ComplianceReportRequest;
use App\Services\ComplianceEvaluationService;
use App\Services\ComplianceReportService;
use Illuminate\Http\Response;

class ComplianceReportController extends Controller
{
    /**
     * PBI 3.5.2 - Membuat Laporan dan Mengevaluasi Kepatuhan Perusahaan.
     * Sub-task 3.5.2.4: menampilkan laporan dan ringkasan evaluasi dari ComplianceReportService,
     * sumber data yang sama dengan endpoint API agar angka di halaman dan API selalu konsisten.
     */
    public function index(
        ComplianceReportRequest $request,
        ComplianceReportService $service,
        ComplianceEvaluationService $evaluator
    ): Response {
        $period = $request->period();
        $report = $service->report($period['month'], $period['year']);

        return response()
            ->view('government.compliance-report.index', [
                'period' => $report['period'],
                'summary' => $report['summary'],
                'companies' => $report['companies'],
                'rules' => $evaluator->rules(),
            ])
            ->header('Cache-Control', 'no-store, private');
    }
}