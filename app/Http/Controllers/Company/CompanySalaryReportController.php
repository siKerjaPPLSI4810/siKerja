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
 * Melaporkan pembayaran gaji pekerja per periode agar dapat dipantau oleh Pemerintah (Fadlan & Hasya).
 */
class CompanySalaryReportController extends Controller
{
    // Memastikan pengguna yang mengakses controller ini memiliki peran perusahaan.
    protected function ensureCompanyUser(Request $request): void
    {
        if ($request->user()->role !== 'perusahaan') {
            abort(403, 'Akses terbatas hanya untuk akun perusahaan.');
        }
    }

    // Mengambil profil perusahaan milik pengguna yang sedang login, atau membuat profil baru jika belum ada.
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

    // Mengambil snapshot upah minimum (UMK/UMP) berdasarkan kota terlebih dahulu, lalu fallback ke provinsi perusahaan.
    protected function resolveMinimumWageSnapshot(CompanyProfile $profile, int $year): ?float
    {
        return $this->lookupMinimumWage('city', $profile->city, $year)
            ?? $this->lookupMinimumWage('province', $profile->province, $year);
    }

    // Helper: mencari nominal upah minimum di tabel regional_minimum_wages (prioritas tahun yang sama, lalu tahun terbaru).
    private function lookupMinimumWage(string $column, ?string $region, int $year): ?float
    {
        if (! $region) {
            return null;
        }

        $amount = DB::table('regional_minimum_wages')
            ->where($column, 'like', '%'.$region.'%')
            ->orderByRaw('CASE WHEN year = ? THEN 0 ELSE 1 END', [$year])
            ->orderByDesc('year')
            ->value('amount');

        return $amount !== null ? (float) $amount : null;
    }

    /**
     * PBI 2.4.2 — Menampilkan halaman pelaporan gaji, filter riwayat, daftar pekerja, dan ringkasan konfirmasi.
     */
    public function index(Request $request): View
    {
        // Validasi role perusahaan dan ambil profil perusahaan yang sedang login.
        $this->ensureCompanyUser($request);
        $profile = $this->getCompanyProfile($request);
        $filters = $this->resolveReportFilters($request);

        // Siapkan query riwayat laporan gaji milik perusahaan ini lalu terapkan filter URL jika ada.
        $reportsQuery = SalaryReport::query()
            ->where('company_profile_id', $profile->id)
            ->with(['hiredWorker.jobseeker.user']);
        $this->applyReportFilters($reportsQuery, $filters);

        // Urutkan dari periode terbaru dan tampilkan 10 data per halaman.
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

    /**
     * PBI 2.4.2 — Memvalidasi input, mencegah laporan ganda, menyimpan bukti slip gaji,
     * dan mencatat laporan pembayaran gaji beserta snapshot UMK/UMP ke database.
     */
    public function store(Request $request): RedirectResponse
    {
        // Validasi role perusahaan, ambil profil perusahaan, dan validasi seluruh input form.
        $this->ensureCompanyUser($request);
        $profile = $this->getCompanyProfile($request);
        $validated = $this->validateSalaryReport($request);

        // Pastikan pekerja yang dipilih benar milik perusahaan ini (Anti-IDOR).
        $worker = $this->findCompanyWorker($profile, (int) $validated['hired_worker_id']);
        $monthName = SalaryReport::MONTH_NAMES[(int) $validated['period_month']] ?? $validated['period_month'];
        $workerName = $worker->jobseeker->user?->name ?? 'Pekerja';

        // Cegah pengiriman laporan ganda untuk pekerja dan periode bulan/tahun yang sama.
        if ($this->hasDuplicateReport($worker, $validated)) {
            return back()
                ->withInput()
                ->with('error', "Laporan pembayaran gaji untuk {$workerName} periode {$monthName} {$validated['period_year']} sudah pernah dikirim.");
        }

        // Simpan berkas bukti pembayaran ke storage privat (disk local), lalu simpan record laporan gaji.
        $validated['payment_proof_file'] = $request->file('payment_proof_file')?->store('salary_proofs', 'local');
        $this->createSalaryReport($profile, $worker, $validated);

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
        // Validasi role perusahaan dan pastikan laporan gaji milik perusahaan ini.
        $this->ensureCompanyUser($request);
        $profile = $this->getCompanyProfile($request);

        $salaryReport = SalaryReport::query()
            ->with('hiredWorker.jobseeker.user')
            ->where('company_profile_id', $profile->id)
            ->findOrFail($report);

        // Cek apakah file bukti pembayaran tersedia di storage privat (disk local).
        if (! $salaryReport->payment_proof_file || ! Storage::disk('local')->exists($salaryReport->payment_proof_file)) {
            return back()->with('error', 'Bukti pembayaran gaji belum diunggah atau tidak ditemukan.');
        }

        return Storage::disk('local')->download(
            $salaryReport->payment_proof_file,
            $this->buildProofFilename($salaryReport)
        );
    }

    // Helper: mengambil daftar pekerja milik perusahaan (pekerja aktif diurutkan paling atas).
    private function getCompanyWorkers(CompanyProfile $profile): Collection
    {
        return HiredWorker::query()
            ->where('company_profile_id', $profile->id)
            ->with('jobseeker.user')
            ->orderByRaw("CASE WHEN employment_status = 'aktif' THEN 0 ELSE 1 END")
            ->orderByDesc('id')
            ->get();
    }

    // Helper: membaca dan menormalisasi filter URL (worker_id, period_month 1-12, period_year 2020-2035).
    private function resolveReportFilters(Request $request): array
    {
        $worker = $request->query('worker_id');
        $month = $request->query('period_month');
        $year = $request->query('period_year');

        return [
            'worker' => is_numeric($worker) ? $worker : null,
            'month' => is_numeric($month) && (int) $month >= 1 && (int) $month <= 12 ? $month : null,
            'year' => is_numeric($year) && (int) $year >= 2020 && (int) $year <= 2035 ? $year : null,
        ];
    }

    // Helper: menerapkan filter pekerja, bulan, dan tahun pada query riwayat laporan gaji.
    private function applyReportFilters(Builder $query, array $filters): void
    {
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

    // Helper: menghitung ringkasan status konfirmasi laporan gaji dalam 1 query GROUP BY untuk kartu statistik.
    private function getReportSummary(CompanyProfile $profile): array
    {
        $counts = SalaryReport::query()
            ->where('company_profile_id', $profile->id)
            ->selectRaw('worker_confirmation_status, COUNT(*) as total')
            ->groupBy('worker_confirmation_status')
            ->pluck('total', 'worker_confirmation_status');

        return [
            'total' => (int) $counts->sum(),
            'pending' => (int) ($counts[SalaryReport::CONFIRM_PENDING] ?? 0),
            'sesuai' => (int) ($counts[SalaryReport::CONFIRM_SESUAI] ?? 0),
            'tidak_sesuai' => (int) ($counts[SalaryReport::CONFIRM_TIDAK_SESUAI] ?? 0),
        ];
    }

    // Helper: memvalidasi seluruh input form pelaporan gaji beserta pesan kesalahan bahasa Indonesia.
    private function validateSalaryReport(Request $request): array
    {
        return $request->validate([
            'hired_worker_id' => ['required', 'integer', 'exists:hired_workers,id'],
            'period_month' => ['required', 'integer', 'between:1,12'],
            'period_year' => ['required', 'integer', 'min:2020', 'max:2035'],
            'reported_amount' => ['required', 'numeric', 'min:1', 'max:999999999999.99'],
            'payment_date' => ['required', 'date', 'before_or_equal:today'],
            'payment_proof_file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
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
            'payment_proof_file.required' => 'Bukti slip atau transfer gaji wajib diunggah.',
            'payment_proof_file.mimes' => 'Bukti pembayaran hanya boleh berformat PDF, JPG, JPEG, atau PNG.',
            'payment_proof_file.max' => 'Ukuran berkas bukti pembayaran maksimal 5MB.',
        ]);
    }

    // Helper: memastikan pekerja yang dipilih benar milik perusahaan (Anti-IDOR).
    private function findCompanyWorker(CompanyProfile $profile, int $workerId): HiredWorker
    {
        return HiredWorker::query()
            ->with('jobseeker.user')
            ->where('company_profile_id', $profile->id)
            ->findOrFail($workerId);
    }

    // Helper: memeriksa apakah laporan gaji untuk pekerja dan periode bulan/tahun yang sama sudah ada.
    private function hasDuplicateReport(HiredWorker $worker, array $validated): bool
    {
        return SalaryReport::query()
            ->where('hired_worker_id', $worker->id)
            ->where('period_month', $validated['period_month'])
            ->where('period_year', $validated['period_year'])
            ->exists();
    }

    // Helper: menyimpan record laporan gaji baru ke database beserta snapshot UMK/UMP untuk pemantauan pemerintah.
    private function createSalaryReport(CompanyProfile $profile, HiredWorker $worker, array $validated): void
    {
        $wageSnapshot = $this->resolveMinimumWageSnapshot($profile, (int) $validated['period_year']);

        SalaryReport::create([
            'hired_worker_id' => $worker->id,
            'company_profile_id' => $profile->id,
            'period_month' => (int) $validated['period_month'],
            'period_year' => (int) $validated['period_year'],
            'reported_amount' => $validated['reported_amount'],
            'payment_date' => $validated['payment_date'],
            'payment_proof_file' => $validated['payment_proof_file'],
            'worker_confirmation_status' => SalaryReport::CONFIRM_PENDING,
            'minimum_wage_snapshot' => $wageSnapshot,
        ]);
    }

    // Helper: menyusun nama file unduhan slip gaji yang rapi (format SlipGaji_nama-pekerja_bulan_tahun.ext).
    private function buildProofFilename(SalaryReport $salaryReport): string
    {
        $ext = pathinfo($salaryReport->payment_proof_file, PATHINFO_EXTENSION) ?: 'pdf';
        $workerSlug = Str::slug($salaryReport->hiredWorker->jobseeker->user?->name ?? 'pekerja');

        return "SlipGaji_{$workerSlug}_{$salaryReport->period_month}_{$salaryReport->period_year}.{$ext}";
    }
}