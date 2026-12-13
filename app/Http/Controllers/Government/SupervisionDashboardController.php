<?php

namespace App\Http\Controllers\Government;

use App\Http\Controllers\Controller;
use Illuminate\Http\Response;

class SupervisionDashboardController extends Controller
{
    /**
     * PBI 3.5.1 - Melihat Dashboard Pengawasan Ketenagakerjaan.
     * Sub-task 3.5.1.1: kerangka tampilan; data diisi pada sub-task berikutnya.
     */
    public function index(): Response
    {
        return response()
            ->view('government.supervision-dashboard.index')
            ->header('Cache-Control', 'no-store, private');
    }
}