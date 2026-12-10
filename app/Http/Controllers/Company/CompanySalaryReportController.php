<?php

namespace App\Http\Controllers\Company;

use App\Http\Controllers\Controller;
use App\Models\CompanyProfile;
use App\Models\HiredWorker;
use App\Models\SalaryReport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * CONTROLLER: CompanySalaryReportController (Feature 2.4 - PBI 2.4.2) rifqi
 * Tugas: Melaporkan Pembayaran Gaji Pekerja per periode agar dapat dipantau Pemerintah (Fadlan PBI 3.4.1 & 3.4.3).
 */
class CompanySalaryReportController extends Controller
{   
    //memastikan pengguna yang mengakses controller ini memiliki peran perusahaan.
    protected function ensureCompanyUser(Request $request): void
    {
        if ($request->user()->role !== 'perusahaan') {
            abort(403, 'Akses terbatas hanya untuk akun perusahaan.');
        }
    }

    //mengambil profil perusahaan milik pengguna yang sedang login, atau membuat profil baru jika belum ada.
    protected function getCompanyProfile(Request $request): CompanyProfile
    {
        $user = $request->user();

        return $user->companyProfile()->firstOrCreate(
            ['user_id' => $user->id],
            [
                'company_name' => $user->name,
                'verification_status' => 'pending',
                'verification_notes' => 'Menunggu verifikasi administratif oleh Kemnaker.',
            ]
        );
    }

    /**
     * Mengambil snapshot UMK dari tabel regional_minimum_wages berdasarkan kota/provinsi perusahaan
     * sebagai acuan pemantauan kesesuaian standar upah oleh Admin Pemerintah (PBI 3.4.1).
     */
    protected function resolveMinimumWageSnapshot(CompanyProfile $profile, int $year): ?float
    {
        if ($profile->city) {
            $byCity = DB::table('regional_minimum_wages')
                ->where('city', 'like', '%'.$profile->city.'%')
                ->orderByRaw('CASE WHEN year = ? THEN 0 ELSE 1 END', [$year])
                ->orderByDesc('year')
                ->value('amount');

            if ($byCity !== null) {
                return (float) $byCity;
            }
        }

        if ($profile->province) {
            $byProvince = DB::table('regional_minimum_wages')
                ->where('province', 'like', '%'.$profile->province.'%')
                ->orderByRaw('CASE WHEN year = ? THEN 0 ELSE 1 END', [$year])
                ->orderByDesc('year')
                ->value('amount');

            if ($byProvince !== null) {
                return (float) $byProvince;
            }
        }

        return null;
    }

    /**
     * PBI 2.4.2 (Sub-task 2.4.2.1, 2.4.2.3, 2.4.2.4) — Menampilkan formulir pelaporan gaji,
     * ringkasan status konfirmasi, dan riwayat laporan pembayaran gaji perusahaan.
     */
    public function index(Request $request): View
    {
        $this->ensureCompanyUser($request);
        $profile = $this->getCompanyProfile($request);

        $workerFilter = $request->query('worker_id');
        $monthFilter = $request->query('period_month');
        $yearFilter = $request->query('period_year');

        // Daftar pekerja perusahaan yang dapat dipilih pada form pelaporan gaji
        $workers = HiredWorker::query()
            ->where('company_profile_id', $profile->id)
            ->with('jobseeker.user')
            ->orderByRaw("CASE WHEN employment_status = 'aktif' THEN 0 ELSE 1 END")
            ->orderByDesc('id')
            ->get();

        // Riwayat laporan gaji milik perusahaan ini (dengan filter opsional)
        $reportsQuery = SalaryReport::query()
            ->where('company_profile_id', $profile->id)
            ->with(['hiredWorker.jobseeker.user']);

        if (is_numeric($workerFilter)) {
            $reportsQuery->where('hired_worker_id', (int) $workerFilter);
        } else {
            $workerFilter = null;
        }

        if (is_numeric($monthFilter) && (int) $monthFilter >= 1 && (int) $monthFilter <= 12) {
            $reportsQuery->where('period_month', (int) $monthFilter);
        } else {
            $monthFilter = null;
        }

        if (is_numeric($yearFilter) && (int) $yearFilter >= 2020 && (int) $yearFilter <= 2035) {
            $reportsQuery->where('period_year', (int) $yearFilter);
        } else {
            $yearFilter = null;
        }

        $reports = $reportsQuery
            ->orderByDesc('period_year')
            ->orderByDesc('period_month')
            ->orderByDesc('payment_date')
            ->paginate(10)
            ->withQueryString();

        // Ringkasan laporan gaji perusahaan
        $summary = [
            'total' => SalaryReport::where('company_profile_id', $profile->id)->count(),
            'pending' => SalaryReport::where('company_profile_id', $profile->id)->where('worker_confirmation_status', SalaryReport::CONFIRM_PENDING)->count(),
            'sesuai' => SalaryReport::where('company_profile_id', $profile->id)->where('worker_confirmation_status', SalaryReport::CONFIRM_SESUAI)->count(),
            'tidak_sesuai' => SalaryReport::where('company_profile_id', $profile->id)->where('worker_confirmation_status', SalaryReport::CONFIRM_TIDAK_SESUAI)->count(),
        ];

        return view('company.salaries.index', [
            'user' => $request->user(),
            'profile' => $profile,
            'workers' => $workers,
            'reports' => $reports,
            'summary' => $summary,
            'monthNames' => SalaryReport::MONTH_NAMES,
            'workerFilter' => $workerFilter,
            'monthFilter' => $monthFilter,
            'yearFilter' => $yearFilter,
        ]);
    }

    /**
     * PBI 2.4.2 (Sub-task 2.4.2.3, 2.4.2.5) — Memvalidasi dan menyimpan laporan pembayaran gaji
     * per periode (anti-duplikasi) beserta berkas bukti slip gaji pada storage privat.
     */
    public function store(Request $request): RedirectResponse
    {
        $this->ensureCompanyUser($request);
        $profile = $this->getCompanyProfile($request);

        $validated = $request->validate([
            'hired_worker_id' => ['required', 'integer', 'exists:hired_workers,id'],
            'period_month' => ['required', 'integer', 'between:1,12'],
            'period_year' => ['required', 'integer', 'min:2020', 'max:2035'],
            'reported_amount' => ['required', 'numeric', 'min:1', 'max:999999999999.99'],
            'payment_date' => ['required', 'date', 'before_or_equal:today'],
            'payment_proof_file' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
        ], [
            'hired_worker_id.required' => 'Silakan pilih pekerja yang akan dilaporkan pembayaran gajinya.',
            'hired_worker_id.exists' => 'Data pekerja tidak ditemukan.',
            'period_month.required' => 'Bulan periode pembayaran wajib dipilih.',
            'period_month.between' => 'Bulan periode harus antara Januari (1) sampai Desember (12).',
            'period_year.required' => 'Tahun periode pembayaran wajib diisi.',
            'period_year.min' => 'Tahun periode minimal 2020.',
            'period_year.max' => 'Tahun periode maksimal 2035.',
            'reported_amount.required' => 'Nominal gaji yang dibayarkan wajib diisi.',
            'reported_amount.numeric' => 'Nominal gaji harus berupa angka yang valid.',
            'reported_amount.min' => 'Nominal gaji harus lebih dari Rp 0.',
            'reported_amount.max' => 'Nominal gaji melebihi batas maksimum yang diizinkan.',
            'payment_date.required' => 'Tanggal pembayaran gaji wajib diisi.',
            'payment_date.date' => 'Format tanggal pembayaran tidak valid.',
            'payment_date.before_or_equal' => 'Tanggal pembayaran tidak boleh melebihi hari ini.',
            'payment_proof_file.mimes' => 'Bukti pembayaran hanya boleh berformat PDF, JPG, JPEG, atau PNG.',
            'payment_proof_file.max' => 'Ukuran berkas bukti pembayaran maksimal 5MB.',
        ]);

        // Pastikan pekerja memang milik perusahaan yang sedang login (Anti-IDOR)
        $worker = HiredWorker::query()
            ->with('jobseeker.user')
            ->where('company_profile_id', $profile->id)
            ->findOrFail($validated['hired_worker_id']);

        // Validasi anti-duplikasi: 1 pekerja hanya boleh 1 laporan per (bulan, tahun)
        $alreadyReported = SalaryReport::query()
            ->where('hired_worker_id', $worker->id)
            ->where('period_month', $validated['period_month'])
            ->where('period_year', $validated['period_year'])
            ->exists();

        if ($alreadyReported) {
            $monthName = SalaryReport::MONTH_NAMES[(int) $validated['period_month']] ?? $validated['period_month'];

            return back()
                ->withInput()
                ->with('error', "Laporan pembayaran gaji untuk {$worker->jobseeker->user?->name} periode {$monthName} {$validated['period_year']} sudah pernah dikirim.");
        }

        // Simpan bukti slip gaji ke storage privat (local) jika diunggah
        $proofPath = null;
        if ($request->hasFile('payment_proof_file')) {
            $proofPath = $request->file('payment_proof_file')->store('salary_proofs', 'local');
        }

        $wageSnapshot = $this->resolveMinimumWageSnapshot($profile, (int) $validated['period_year']);

        SalaryReport::create([
            'hired_worker_id' => $worker->id,
            'company_profile_id' => $profile->id,
            'period_month' => (int) $validated['period_month'],
            'period_year' => (int) $validated['period_year'],
            'reported_amount' => $validated['reported_amount'],
            'payment_date' => $validated['payment_date'],
            'payment_proof_file' => $proofPath,
            'worker_confirmation_status' => SalaryReport::CONFIRM_PENDING,
            'minimum_wage_snapshot' => $wageSnapshot,
        ]);

        $monthName = SalaryReport::MONTH_NAMES[(int) $validated['period_month']] ?? $validated['period_month'];
        $workerName = $worker->jobseeker->user?->name ?? 'Pekerja';

        return redirect()
            ->route('company.salaries.index')
            ->with('status', "Laporan pembayaran gaji {$workerName} periode {$monthName} {$validated['period_year']} berhasil disimpan dan tersedia untuk pemantauan pemerintah.");
    }

    /**
     * PBI 2.4.2 — Mengunduh berkas bukti pembayaran gaji dari storage privat (disk local)
     * dengan verifikasi kepemilikan perusahaan.
     */
    public function downloadProof(Request $request, int $report): StreamedResponse|RedirectResponse
    {
        $this->ensureCompanyUser($request);
        $profile = $this->getCompanyProfile($request);

        $salaryReport = SalaryReport::query()
            ->with('hiredWorker.jobseeker.user')
            ->where('company_profile_id', $profile->id)
            ->findOrFail($report);

        if (! $salaryReport->payment_proof_file || ! Storage::disk('local')->exists($salaryReport->payment_proof_file)) {
            return back()->with('error', 'Bukti pembayaran gaji belum diunggah atau tidak ditemukan.');
        }

        $ext = pathinfo($salaryReport->payment_proof_file, PATHINFO_EXTENSION) ?: 'pdf';
        $workerSlug = Str::slug($salaryReport->hiredWorker->jobseeker->user?->name ?? 'pekerja');
        $filename = "SlipGaji_{$workerSlug}_{$salaryReport->period_month}_{$salaryReport->period_year}.{$ext}";

        return Storage::disk('local')->download($salaryReport->payment_proof_file, $filename);
    }
}