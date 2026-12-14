<?php

namespace App\Http\Controllers\Government;

use App\Http\Controllers\Controller;
use App\Http\Requests\Government\ComplianceReportRequest;
use App\Services\ComplianceEvaluationService;
use App\Services\ComplianceReportService;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;

class ComplianceReportController extends Controller
{
    /**
     * PBI 3.5.2 - Membuat Laporan dan Mengevaluasi Kepatuhan Perusahaan.
     * Sub-task 3.5.2.4: menampilkan laporan dan ringkasan evaluasi dari ComplianceReportService,
     * sumber data yang sama dengan endpoint API agar angka di halaman dan API selalu konsisten.
     * Sub-task 3.5.2.5: menerima filter bulan, tahun, provinsi, dan hasil evaluasi.
     */
    public function index(
        ComplianceReportRequest $request,
        ComplianceReportService $service,
        ComplianceEvaluationService $evaluator
    ): Response {
        $period = $request->period();
        $filters = $request->filters();
        $report = $service->report($period['month'], $period['year'], $filters['province'], $filters['result']);

        return response()
            ->view('government.compliance-report.index', [
                'period' => $report['period'],
                'filters' => $report['filters'],
                'summary' => $report['summary'],
                'companies' => $report['companies'],
                'rules' => $evaluator->rules(),
                'monthOptions' => collect(range(1, 12))
                    ->mapWithKeys(fn (int $month): array => [$month => Carbon::create(2000, $month, 1)->locale('id')->translatedFormat('F')])
                    ->all(),
                'yearOptions' => range(ComplianceReportRequest::MAX_YEAR, ComplianceReportRequest::MIN_YEAR),
                'provinceOptions' => $service->provinceOptions(),
                'resultOptions' => ComplianceEvaluationService::RESULT_LABELS,
            ])
            ->header('Cache-Control', 'no-store, private');
    }
}