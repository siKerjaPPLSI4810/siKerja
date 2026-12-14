<?php

namespace App\Http\Controllers\Government;

use App\Http\Controllers\Controller;
use App\Services\ComplianceEvaluationService;
use Illuminate\Http\Response;

class ComplianceReportController extends Controller
{
    /**
     * PBI 3.5.2 - Membuat Laporan dan Mengevaluasi Kepatuhan Perusahaan.
     * Sub-task 3.5.2.2: menampilkan aturan evaluasi dari ComplianceEvaluationService.
     */
    public function index(ComplianceEvaluationService $evaluator): Response
    {
        return response()
            ->view('government.compliance-report.index', [
                'rules' => $evaluator->rules(),
            ])
            ->header('Cache-Control', 'no-store, private');
    }
}