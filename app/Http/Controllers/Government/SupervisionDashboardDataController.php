<?php

namespace App\Http\Controllers\Government;

use App\Http\Controllers\Controller;
use App\Http\Requests\Government\SupervisionDashboardRequest;
use App\Services\SupervisionDashboardService;
use Illuminate\Http\JsonResponse;

class SupervisionDashboardDataController extends Controller
{
    /**
     * PBI 3.5.1 - Sub-task 3.5.1.3: API data ringkasan dashboard pengawasan.
     * Mengembalikan indikator, tren bulanan, status verifikasi perusahaan, dan ringkasan per provinsi.
     * Sub-task 3.5.1.5: menerima filter yang sama dengan halaman (period, province, category).
     */
    public function index(SupervisionDashboardRequest $request, SupervisionDashboardService $service): JsonResponse
    {
        return response()
            ->json(['data' => $service->summary($request->validated())])
            ->header('Cache-Control', 'no-store, private');
    }
}