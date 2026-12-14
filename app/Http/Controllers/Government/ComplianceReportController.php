<?php

namespace App\Http\Controllers\Government;

use App\Http\Controllers\Controller;
use Illuminate\Http\Response;

class ComplianceReportController extends Controller
{
    /**
     * PBI 3.5.2 - Membuat Laporan dan Mengevaluasi Kepatuhan Perusahaan.
     * Sub-task 3.5.2.1: kerangka tampilan; data diisi pada sub-task berikutnya.
     */
    public function index(): Response
    {
        return response()
            ->view('government.compliance-report.index')
            ->header('Cache-Control', 'no-store, private');
    }
}