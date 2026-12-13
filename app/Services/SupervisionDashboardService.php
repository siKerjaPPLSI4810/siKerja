<?php

namespace App\Services;

use App\Models\CompanyProfile;
use App\Models\JobApplication;
use App\Models\JobPosting;
use App\Models\JobseekerProfile;
use Illuminate\Database\Eloquent\Builder;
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
 */
class SupervisionDashboardService
{
    public const ACTIVE_JOB_STATUS = 'published';

    public const PENDING_JOB_STATUS = 'pending_approval';

    public const VERIFIED_COMPANY_STATUS = 'verified';

    /** Status pengaduan yang masih perlu ditangani pemerintah. */
    public const OPEN_COMPLAINT_STATUSES = ['masuk', 'diverifikasi', 'mediasi', 'tindak_lanjut'];

    /**
     * Mengembalikan empat indikator utama beserta keterangan pendukungnya.
     *
     * @return array<string, array{label: string, value: int, note_value: int, note_label: string}>
     */
    public function indicators(): array
    {
        $jobseekers = $this->jobseekerQuery();

        return [
            'jobseekers' => [
                'label' => 'Pencari kerja terdaftar',
                'value' => (clone $jobseekers)->count(),
                'note_value' => (clone $jobseekers)->where('nik_verified', true)->count(),
                'note_label' => 'NIK terverifikasi',
            ],
            'active_jobs' => [
                'label' => 'Lowongan aktif',
                'value' => JobPosting::query()->where('status', self::ACTIVE_JOB_STATUS)->count(),
                'note_value' => JobPosting::query()->where('status', self::PENDING_JOB_STATUS)->count(),
                'note_label' => 'menunggu persetujuan',
            ],
            'verified_companies' => [
                'label' => 'Perusahaan terverifikasi',
                'value' => CompanyProfile::query()->where('verification_status', self::VERIFIED_COMPANY_STATUS)->count(),
                'note_value' => CompanyProfile::query()->count(),
                'note_label' => 'perusahaan terdaftar',
            ],
            'complaints' => [
                'label' => 'Pengaduan belum selesai',
                // Dibaca langsung dari tabel agar tidak bergantung pada model milik PBI 3.4.2.
                'value' => DB::table('worker_complaints')->whereIn('status', self::OPEN_COMPLAINT_STATUSES)->count(),
                'note_value' => DB::table('worker_complaints')->count(),
                'note_label' => 'total pengaduan',
            ],
        ];
    }

        /**
     * Sub-task 3.5.1.3: seluruh data ringkasan dashboard dalam satu struktur,
     * dipakai bersama oleh halaman web dan endpoint API.
     *
     * @return array<string, mixed>
     */
    public function summary(): array
    {
        return [
            'indicators' => $this->indicators(),
            'monthly_trend' => $this->monthlyTrend(),
            'company_verification' => $this->companyVerificationBreakdown(),
            'provinces' => $this->provinceSummary(),
            'generated_at' => now()->toIso8601String(),
        ];
    }

    /**
     * Jumlah lowongan yang diajukan dan lamaran yang dikirim per bulan.
     * Pengelompokan dilakukan di PHP agar tidak bergantung pada fungsi tanggal database tertentu.
     *
     * @return array{labels: list<string>, job_postings: list<int>, job_applications: list<int>}
     */
    public function monthlyTrend(int $months = 6): array
    {
        $start = now()->startOfMonth()->subMonths($months - 1);
        $monthKeys = collect(range(0, $months - 1))
            ->map(fn (int $offset): string => $start->copy()->addMonths($offset)->format('Y-m'));

        $postingCounts = JobPosting::query()
            ->where('created_at', '>=', $start)
            ->pluck('created_at')
            ->countBy(fn ($date): string => Carbon::parse($date)->format('Y-m'));

        $applicationCounts = JobApplication::query()
            ->where('applied_at', '>=', $start)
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
     * @return array<string, int>
     */
    public function companyVerificationBreakdown(): array
    {
        $counts = CompanyProfile::query()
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
     * @return list<array{province: string, jobseekers: int, active_jobs: int, verified_companies: int, open_complaints: int}>
     */
    public function provinceSummary(): array
    {
        $jobseekers = $this->jobseekerQuery()
            ->select('province', DB::raw('COUNT(*) as total'))
            ->groupBy('province')
            ->pluck('total', 'province');

        $activeJobs = JobPosting::query()
            ->join('company_profiles', 'company_profiles.id', '=', 'job_postings.company_profile_id')
            ->where('job_postings.status', self::ACTIVE_JOB_STATUS)
            ->select('company_profiles.province', DB::raw('COUNT(*) as total'))
            ->groupBy('company_profiles.province')
            ->pluck('total', 'province');

        $verifiedCompanies = CompanyProfile::query()
            ->where('verification_status', self::VERIFIED_COMPANY_STATUS)
            ->select('province', DB::raw('COUNT(*) as total'))
            ->groupBy('province')
            ->pluck('total', 'province');

        $openComplaints = DB::table('worker_complaints')
            ->join('company_profiles', 'company_profiles.id', '=', 'worker_complaints.company_profile_id')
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
    
    private function jobseekerQuery(): Builder
    {
        return JobseekerProfile::query()
            ->whereHas('user', fn (Builder $query) => $query->where('role', 'pencari_kerja'));
    }
}