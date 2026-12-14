<?php

namespace App\Http\Controllers\Government;

use App\Http\Controllers\Controller;
use App\Http\Requests\Government\SupervisionDashboardRequest;
use App\Services\SupervisionDashboardService;
use Illuminate\Http\Response;

class SupervisionDashboardController extends Controller
{
    /**
     * PBI 3.5.1 - Melihat Dashboard Pengawasan Ketenagakerjaan.
     * Data indikator, grafik, dan tabel berasal dari SupervisionDashboardService
     * yang sama dengan endpoint API agar angka di halaman dan API selalu konsisten.
     * Sub-task 3.5.1.5: menerima filter periode, provinsi, dan kategori lowongan.
     */
    public function index(SupervisionDashboardRequest $request, SupervisionDashboardService $service): Response
    {
        $summary = $service->summary($request->validated());

        return response()
            ->view('government.supervision-dashboard.index', [
                'filters' => $summary['filters'],
                'filterOptions' => $service->filterOptions(),
                'periodOptions' => SupervisionDashboardRequest::PERIOD_OPTIONS,
                'indicators' => $summary['indicators'],
                'monthlyTrend' => $summary['monthly_trend'],
                'companyVerification' => $summary['company_verification'],
                'provinces' => $summary['provinces'],
            ])
            ->header('Cache-Control', 'no-store, private');
    }
}