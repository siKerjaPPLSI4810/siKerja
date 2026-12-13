<?php

namespace App\Http\Controllers\Government;

use App\Http\Controllers\Controller;
use App\Services\SupervisionDashboardService;
use Illuminate\Http\Response;

class SupervisionDashboardController extends Controller
{
    /**
     * PBI 3.5.1 - Melihat Dashboard Pengawasan Ketenagakerjaan.
     * Menampilkan indikator utama dari SupervisionDashboardService (sub-task 3.5.1.2).
     */
    public function index(SupervisionDashboardService $service): Response
    {
        return response()
            ->view('government.supervision-dashboard.index', [
                'indicators' => $service->indicators(),
            ])
            ->header('Cache-Control', 'no-store, private');
    }
}