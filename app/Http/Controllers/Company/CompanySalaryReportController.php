<?php

namespace App\Http\Controllers\Company;

use App\Http\Controllers\Controller;
use App\Models\CompanyProfile;
use App\Models\HiredWorker;
use App\Models\SalaryReport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * CONTROLLER: CompanySalaryReportController
 * Feature 2.4 - PBI 2.4.2 (Rifqi Ahmad Fauzy).
 * Melaporkan pembayaran gaji pekerja per periode
 * agar dapat dipantau oleh Pemerintah.
 */
class CompanySalaryReportController extends Controller
{
    // Memastikan pengguna memiliki peran perusahaan.
    protected function ensureCompanyUser(Request $request): void
    {
        if ($request->user()->role !== 'perusahaan') {
            abort(403, 'Akses terbatas hanya untuk akun perusahaan.');
        }
    }

    // Mengambil atau membuat profil perusahaan.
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
     * Mengambil snapshot upah minimum berdasarkan
     * kota atau provinsi perusahaan.
     */
    protected function resolveMinimumWageSnapshot(
        CompanyProfile $profile,
        int $year
    ): ?float {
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
     * PBI 2.4.2 - Menampilkan halaman pelaporan gaji.
     */
    public function index(Request $request): View
    {
        $this->ensureCompanyUser($request);
        $profile = $this->getCompanyProfile($request);

        $filters = $this->resolveReportFilters($request);

        $reportsQuery = SalaryReport::query()
            ->where('company_profile_id', $profile->id)
            ->with(['hiredWorker.jobseeker.user']);

        $this->applyReportFilters($reportsQuery, $filters);

        $reports = $reportsQuery
            ->orderByDesc('period_year')
            ->orderByDesc('period_month')
            ->orderByDesc('payment_date')
            ->paginate(10)
            ->withQueryString();

        return view('company.salaries.index', [
            'user' => $request->user(),
            'profile' => $profile,
            'workers' => $this->getCompanyWorkers($profile),
            'reports' => $reports,
            'summary' => $this->getReportSummary($profile),
            'monthNames' => SalaryReport::MONTH_NAMES,
            'workerFilter' => $filters['worker'],
            'monthFilter' => $filters['month'],
            'yearFilter' => $filters['year'],
        ]);
    }

    // Mengambil daftar pekerja milik perusahaan.
    private function getCompanyWorkers(
        CompanyProfile $profile
    ): Collection {
        return HiredWorker::query()
            ->where('company_profile_id', $profile->id)
            ->with('jobseeker.user')
            ->orderByRaw("CASE WHEN employment_status = 'aktif' THEN 0 ELSE 1 END")
            ->orderByDesc('id')
            ->get();
    }

    // Memeriksa dan menormalisasi filter laporan gaji.
    private function resolveReportFilters(Request $request): array
    {
        $worker = $request->query('worker_id');
        $month = $request->query('period_month');
        $year = $request->query('period_year');

        return [
            'worker' => is_numeric($worker) ? $worker : null,
            'month' => $this->isValidPeriodFilter($month, 1, 12)
                ? $month : null,
            'year' => $this->isValidPeriodFilter($year, 2020, 2035)
                ? $year : null,
        ];
    }

    // Memastikan filter periode berada dalam rentang yang valid.
    private function isValidPeriodFilter(
        mixed $value,
        int $minimum,
        int $maximum
    ): bool {
        return is_numeric($value)
            && (int) $value >= $minimum
            && (int) $value <= $maximum;
    }

    // Menerapkan filter pada query riwayat laporan gaji.
    private function applyReportFilters(
        Builder $query,
        array $filters
    ): void {
        $columns = [
            'worker' => 'hired_worker_id',
            'month' => 'period_month',
            'year' => 'period_year',
        ];

        foreach ($columns as $filter => $column) {
            if ($filters[$filter] !== null) {
                $query->where($column, (int) $filters[$filter]);
            }
        }
    }

    // Menghitung ringkasan status konfirmasi laporan gaji.
    private function getReportSummary(
        CompanyProfile $profile
    ): array {
        $query = SalaryReport::query()
            ->where('company_profile_id', $profile->id);

        return [
            'total' => (clone $query)->count(),
            'pending' => (clone $query)
                ->where('worker_confirmation_status', SalaryReport::CONFIRM_PENDING)
                ->count(),
            'sesuai' => (clone $query)
                ->where('worker_confirmation_status', SalaryReport::CONFIRM_SESUAI)
                ->count(),
            'tidak_sesuai' => (clone $query)
                ->where('worker_confirmation_status', SalaryReport::CONFIRM_TIDAK_SESUAI)
                ->count(),
        ];
    }

    /**
     * PBI 2.4.2 - Memvalidasi dan menyimpan
     * laporan pembayaran gaji pekerja.
     */
    public function store(Request $request): RedirectResponse
    {
        $this->ensureCompanyUser($request);
        $profile = $this->getCompanyProfile($request);

        $validated = $this->validateSalaryReport($request);

        $worker = $this->findCompanyWorker(
            $profile,
            (int) $validated['hired_worker_id']
        );

        $monthName = SalaryReport::MONTH_NAMES[(int) $validated['period_month']]
            ?? $validated['period_month'];

        if ($this->hasDuplicateReport($worker, $validated)) {
            return back()
                ->withInput()
                ->with('error', "Laporan pembayaran gaji untuk {$worker->jobseeker->user?->name} periode {$monthName} {$validated['period_year']} sudah pernah dikirim.");
        }

        $proofPath = $this->storePaymentProof($request);

        $this->createSalaryReport(
            $profile,
            $worker,
            $validated,
            $proofPath
        );

        $workerName = $worker->jobseeker->user?->name ?? 'Pekerja';

        return redirect()
            ->route('company.salaries.index')
            ->with('status', "Laporan pembayaran gaji {$workerName} periode {$monthName} {$validated['period_year']} berhasil disimpan dan tersedia untuk pemantauan pemerintah.");
    }

    // Memvalidasi seluruh input laporan pembayaran gaji.
    private function validateSalaryReport(Request $request): array
    {
        return $request->validate([
            'hired_worker_id' => ['required', 'integer', 'exists:hired_workers,id'],
            'period_month' => ['required', 'integer', 'between:1,12'],
            'period_year' => ['required', 'integer', 'min:2020', 'max:2035'],
            'reported_amount' => ['required', 'numeric', 'min:1', 'max:999999999999.99'],
            'payment_date' => ['required', 'date', 'before_or_equal:today'],
            'payment_proof_file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
        ], $this->salaryReportValidationMessages());
    }

    // Menyediakan pesan kesalahan validasi laporan gaji.
    private function salaryReportValidationMessages(): array
    {
        return [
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
            'payment_proof_file.required' => 'Bukti slip atau transfer gaji wajib diunggah.',
            'payment_proof_file.mimes' => 'Bukti pembayaran hanya boleh berformat PDF, JPG, JPEG, atau PNG.',
            'payment_proof_file.max' => 'Ukuran berkas bukti pembayaran maksimal 5MB.',
        ];
    }

    // Memastikan pekerja merupakan milik perusahaan (Anti-IDOR).
    private function findCompanyWorker(
        CompanyProfile $profile,
        int $workerId
    ): HiredWorker {
        return HiredWorker::query()
            ->with('jobseeker.user')
            ->where('company_profile_id', $profile->id)
            ->findOrFail($workerId);
    }

    // Memeriksa duplikasi laporan pekerja pada periode yang sama.
    private function hasDuplicateReport(
        HiredWorker $worker,
        array $validated
    ): bool {
        return SalaryReport::query()
            ->where('hired_worker_id', $worker->id)
            ->where('period_month', $validated['period_month'])
            ->where('period_year', $validated['period_year'])
            ->exists();
    }

    // Menyimpan bukti pembayaran pada storage privat.
    private function storePaymentProof(Request $request): string|false|null
    {
        if (! $request->hasFile('payment_proof_file')) {
            return null;
        }

        return $request->file('payment_proof_file')
            ->store('salary_proofs', 'local');
    }

    // Menyimpan laporan gaji beserta snapshot upah minimum.
    private function createSalaryReport(
        CompanyProfile $profile,
        HiredWorker $worker,
        array $validated,
        string|false|null $proofPath
    ): void {
        $wageSnapshot = $this->resolveMinimumWageSnapshot(
            $profile,
            (int) $validated['period_year']
        );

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
    }

    /**
     * PBI 2.4.2 - Mengunduh bukti pembayaran gaji
     * dengan verifikasi kepemilikan perusahaan.
     */
    public function downloadProof(
        Request $request,
        int $report
    ): StreamedResponse|RedirectResponse {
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

        return Storage::disk('local')->download(
            $salaryReport->payment_proof_file,
            $filename
        );
    }
}
