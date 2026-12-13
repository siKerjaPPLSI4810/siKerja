<?php

namespace App\Services;

use App\Models\CompanyProfile;
use App\Models\JobPosting;
use App\Models\JobseekerProfile;
use Illuminate\Database\Eloquent\Builder;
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

    private function jobseekerQuery(): Builder
    {
        return JobseekerProfile::query()
            ->whereHas('user', fn (Builder $query) => $query->where('role', 'pencari_kerja'));
    }
}