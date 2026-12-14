<?php

namespace App\Services;

use App\Models\CompanyProfile;
use App\Models\JobApplication;
use App\Models\JobPosting;
use App\Models\JobseekerProfile;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * PBI 3.5.1 - Melihat Dashboard Pengawasan Ketenagakerjaan.
 * Sub-task 3.5.1.2: definisi indikator utama dashboard.
 *
 * Definisi disamakan dengan modul sumber agar angka dashboard konsisten:
 * - Pencari kerja terdaftar: semua profil milik akun berperan pencari_kerja (sama dengan PBI 3.3.1).
 * - Lowongan aktif: lowongan berstatus published (sama dengan PBI 1.2.1 dan PBI 3.2.2).
 * - Perusahaan terverifikasi: verification_status = verified (hasil PBI 3.1.1 dan 3.1.2).
 * - Pengaduan pekerja: pengaduan yang belum selesai ditangani (data PBI 3.4.2).
 *
 * Sub-task 3.5.1.5: semua data menerima filter periode, provinsi, dan kategori lowongan.
 * - Periode: berdasarkan tanggal data dibuat (pendaftaran, pengajuan lowongan, pengaduan).
 * - Provinsi: provinsi pencari kerja, atau provinsi perusahaan untuk lowongan dan pengaduan.
 * - Kategori: hanya berlaku untuk data lowongan dan lamaran.
 */
class SupervisionDashboardService
{
    public const ACTIVE_JOB_STATUS = 'published';

    public const PENDING_JOB_STATUS = 'pending_approval';

    public const VERIFIED_COMPANY_STATUS = 'verified';

    /** Status pengaduan yang masih perlu ditangani pemerintah. */
    public const OPEN_COMPLAINT_STATUSES = ['masuk', 'diverifikasi', 'mediasi', 'tindak_lanjut'];

    public const TREND_MONTHS = 6;

    /**
     * Menyamakan bentuk filter dari request (nilai kosong dianggap tidak difilter).
     *
     * @param  array<string, mixed>  $input
     * @return array{period: string, province: ?string, category: ?string}
     */
    public function normalizeFilters(array $input): array
    {
        return [
            'period' => filled($input['period'] ?? null) ? (string) $input['period'] : 'all',
            'province' => filled($input['province'] ?? null) ? trim((string) $input['province']) : null,
            'category' => filled($input['category'] ?? null) ? trim((string) $input['category']) : null,
        ];
    }

    /**
     * Pilihan isi dropdown filter, diambil dari data yang benar-benar ada.
     *
     * @return array{provinces: list<string>, categories: list<string>}
     */
    public function filterOptions(): array
    {
        $provinces = JobseekerProfile::query()->whereNotNull('province')->distinct()->pluck('province')
            ->merge(CompanyProfile::query()->whereNotNull('province')->distinct()->pluck('province'))
            ->filter(fn ($province): bool => filled($province))
            ->unique()
            ->sort()
            ->values()
            ->all();

        $categories = JobPosting::query()->whereNotNull('category')->distinct()->pluck('category')
            ->filter(fn ($category): bool => filled($category))
            ->sort()
            ->values()
            ->all();

        return ['provinces' => $provinces, 'categories' => $categories];
    }

    /**
     * Mengembalikan empat indikator utama beserta keterangan pendukungnya.
     *
     * @param  array{period?: string, province?: ?string, category?: ?string}  $filters
     * @return array<string, array{label: string, value: int, note_value: int, note_label: string}>
     */
    public function indicators(array $filters = []): array
    {
        $filters = $this->normalizeFilters($filters);
        $jobseekers = $this->jobseekerQuery($filters);
        $jobs = $this->jobPostingQuery($filters);
        $companies = $this->companyQuery($filters);
        $complaints = $this->complaintQuery($filters);

        return [
            'jobseekers' => [
                'label' => 'Pencari kerja terdaftar',
                'value' => (clone $jobseekers)->count(),
                'note_value' => (clone $jobseekers)->where('nik_verified', true)->count(),
                'note_label' => 'NIK terverifikasi',
            ],
            'active_jobs' => [
                'label' => 'Lowongan aktif',
                'value' => (clone $jobs)->where('job_postings.status', self::ACTIVE_JOB_STATUS)->count(),
                'note_value' => (clone $jobs)->where('job_postings.status', self::PENDING_JOB_STATUS)->count(),
                'note_label' => 'menunggu persetujuan',
            ],
            'verified_companies' => [
                'label' => 'Perusahaan terverifikasi',
                'value' => (clone $companies)->where('verification_status', self::VERIFIED_COMPANY_STATUS)->count(),
                'note_value' => (clone $companies)->count(),
                'note_label' => 'perusahaan terdaftar',
            ],
            'complaints' => [
                'label' => 'Pengaduan belum selesai',
                'value' => (clone $complaints)->whereIn('worker_complaints.status', self::OPEN_COMPLAINT_STATUSES)->count(),
                'note_value' => (clone $complaints)->count(),
                'note_label' => 'total pengaduan',
            ],
        ];
    }

    /**
     * Sub-task 3.5.1.3: seluruh data ringkasan dashboard dalam satu struktur,
     * dipakai bersama oleh halaman web dan endpoint API.
     *
     * @param  array{period?: string, province?: ?string, category?: ?string}  $filters
     * @return array<string, mixed>
     */
    public function summary(array $filters = []): array
    {
        $filters = $this->normalizeFilters($filters);

        return [
            'filters' => $filters,
            'indicators' => $this->indicators($filters),
            'monthly_trend' => $this->monthlyTrend($filters),
            'company_verification' => $this->companyVerificationBreakdown($filters),
            'provinces' => $this->provinceSummary($filters),
            'generated_at' => now()->toIso8601String(),
        ];
    }

    /**
     * Jumlah lowongan yang diajukan dan lamaran yang dikirim per bulan (selalu 6 bulan terakhir).
     * Filter provinsi dan kategori tetap berlaku. Pengelompokan dilakukan di PHP
     * agar tidak bergantung pada fungsi tanggal database tertentu.
     *
     * @param  array{period?: string, province?: ?string, category?: ?string}  $filters
     * @return array{labels: list<string>, job_postings: list<int>, job_applications: list<int>}
     */
    public function monthlyTrend(array $filters = [], int $months = self::TREND_MONTHS): array
    {
        // Grafik tren memakai rentang tetap 6 bulan, jadi filter periode tidak diterapkan di sini.
        $filters = array_merge($this->normalizeFilters($filters), ['period' => 'all']);

        $start = now()->startOfMonth()->subMonths($months - 1);
        $monthKeys = collect(range(0, $months - 1))
            ->map(fn (int $offset): string => $start->copy()->addMonths($offset)->format('Y-m'));

        $postingCounts = $this->jobPostingQuery($filters)
            ->where('job_postings.created_at', '>=', $start)
            ->pluck('job_postings.created_at')
            ->countBy(fn ($date): string => Carbon::parse($date)->format('Y-m'));

        $applicationCounts = JobApplication::query()
            ->where('applied_at', '>=', $start)
            ->whereIn('job_posting_id', $this->jobPostingQuery($filters)->select('job_postings.id'))
            ->pluck('applied_at')
            ->countBy(fn ($date): string => Carbon::parse($date)->format('Y-m'));

        return [
            'labels' => $monthKeys
                ->map(fn (string $key): string => Carbon::createFromFormat('Y-m', $key)->locale('id')->translatedFormat('M Y'))
                ->all(),
            'job_postings' => $monthKeys->map(fn (string $key): int => (int) $postingCounts->get($key, 0))->all(),
            'job_applications' => $monthKeys->map(fn (string $key): int => (int) $applicationCounts->get($key, 0))->all(),
        ];
    }

    /**
     * Jumlah perusahaan per status verifikasi (pending, verified, rejected).
     *
     * @param  array{period?: string, province?: ?string, category?: ?string}  $filters
     * @return array<string, int>
     */
    public function companyVerificationBreakdown(array $filters = []): array
    {
        $counts = $this->companyQuery($this->normalizeFilters($filters))
            ->select('verification_status', DB::raw('COUNT(*) as total'))
            ->groupBy('verification_status')
            ->pluck('total', 'verification_status');

        return [
            'pending' => (int) $counts->get('pending', 0),
            'verified' => (int) $counts->get(self::VERIFIED_COMPANY_STATUS, 0),
            'rejected' => (int) $counts->get('rejected', 0),
        ];
    }

    /**
     * Ringkasan per provinsi. Lowongan, perusahaan, dan pengaduan memakai provinsi perusahaan,
     * karena kolom lokasi lowongan berupa teks bebas.
     *
     * @param  array{period?: string, province?: ?string, category?: ?string}  $filters
     * @return list<array{province: string, jobseekers: int, active_jobs: int, verified_companies: int, open_complaints: int}>
     */
    public function provinceSummary(array $filters = []): array
    {
        $filters = $this->normalizeFilters($filters);

        $jobseekers = $this->jobseekerQuery($filters)
            ->select('province', DB::raw('COUNT(*) as total'))
            ->groupBy('province')
            ->pluck('total', 'province');

        $activeJobs = $this->jobPostingQuery($filters)
            ->where('job_postings.status', self::ACTIVE_JOB_STATUS)
            ->select('company_profiles.province', DB::raw('COUNT(*) as total'))
            ->groupBy('company_profiles.province')
            ->pluck('total', 'province');

        $verifiedCompanies = $this->companyQuery($filters)
            ->where('verification_status', self::VERIFIED_COMPANY_STATUS)
            ->select('province', DB::raw('COUNT(*) as total'))
            ->groupBy('province')
            ->pluck('total', 'province');

        $openComplaints = $this->complaintQuery($filters)
            ->whereIn('worker_complaints.status', self::OPEN_COMPLAINT_STATUSES)
            ->select('company_profiles.province', DB::raw('COUNT(*) as total'))
            ->groupBy('company_profiles.province')
            ->pluck('total', 'province');

        $provinces = collect([$jobseekers, $activeJobs, $verifiedCompanies, $openComplaints])
            ->flatMap(fn ($counts) => $counts->keys())
            ->unique()
            ->values();

        return $provinces
            ->map(fn ($province): array => [
                'province' => filled($province) ? (string) $province : 'Tidak diketahui',
                'jobseekers' => (int) $jobseekers->get($province, 0),
                'active_jobs' => (int) $activeJobs->get($province, 0),
                'verified_companies' => (int) $verifiedCompanies->get($province, 0),
                'open_complaints' => (int) $openComplaints->get($province, 0),
            ])
            ->sortByDesc('jobseekers')
            ->values()
            ->all();
    }

    /**
     * Tanggal awal periode, atau null jika semua periode.
     */
    public function periodStart(string $period): ?Carbon
    {
        return match ($period) {
            '30_days' => now()->subDays(30)->startOfDay(),
            '90_days' => now()->subDays(90)->startOfDay(),
            'this_year' => now()->startOfYear(),
            default => null,
        };
    }

    /**
     * @param  array{period: string, province: ?string, category: ?string}  $filters
     */
    private function jobseekerQuery(array $filters): Builder
    {
        $start = $this->periodStart($filters['period']);

        return JobseekerProfile::query()
            ->whereHas('user', fn (Builder $query) => $query->where('role', 'pencari_kerja'))
            ->when($start, fn (Builder $query) => $query->where('jobseeker_profiles.created_at', '>=', $start))
            ->when($filters['province'], fn (Builder $query, string $province) => $query->where('province', $province));
    }

    /**
     * @param  array{period: string, province: ?string, category: ?string}  $filters
     */
    private function jobPostingQuery(array $filters): Builder
    {
        $start = $this->periodStart($filters['period']);

        return JobPosting::query()
            ->join('company_profiles', 'company_profiles.id', '=', 'job_postings.company_profile_id')
            ->when($start, fn (Builder $query) => $query->where('job_postings.created_at', '>=', $start))
            ->when($filters['province'], fn (Builder $query, string $province) => $query->where('company_profiles.province', $province))
            ->when($filters['category'], fn (Builder $query, string $category) => $query->where('job_postings.category', $category));
    }

    /**
     * @param  array{period: string, province: ?string, category: ?string}  $filters
     */
    private function companyQuery(array $filters): Builder
    {
        $start = $this->periodStart($filters['period']);

        return CompanyProfile::query()
            ->when($start, fn (Builder $query) => $query->where('created_at', '>=', $start))
            ->when($filters['province'], fn (Builder $query, string $province) => $query->where('province', $province));
    }

    /**
     * Pengaduan dibaca langsung dari tabel agar dashboard tidak bergantung pada model milik PBI 3.4.2.
     *
     * @param  array{period: string, province: ?string, category: ?string}  $filters
     */
    private function complaintQuery(array $filters): QueryBuilder
    {
        $start = $this->periodStart($filters['period']);

        return DB::table('worker_complaints')
            ->join('company_profiles', 'company_profiles.id', '=', 'worker_complaints.company_profile_id')
            ->when($start, fn (QueryBuilder $query) => $query->where('worker_complaints.created_at', '>=', $start))
            ->when($filters['province'], fn (QueryBuilder $query, string $province) => $query->where('company_profiles.province', $province));
    }
}