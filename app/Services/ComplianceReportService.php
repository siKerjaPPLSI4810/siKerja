<?php

namespace App\Services;

use App\Models\CompanyProfile;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * PBI 3.5.2 - Membuat Laporan dan Mengevaluasi Kepatuhan Perusahaan.
 * Sub-task 3.5.2.3: mengumpulkan data perusahaan, lowongan, gaji, dan pengaduan per periode
 * (bulan dan tahun), lalu mengevaluasinya dengan ComplianceEvaluationService.
 *
 * Catatan batasan data: status verifikasi perusahaan dan status pekerja (hired_workers) adalah
 * status terkini karena tidak ada riwayat perubahan status. Untuk periode lampau, "pekerja aktif"
 * dihitung dari status saat ini dan tanggal mulai bekerja.
 */
class ComplianceReportService
{
    public const ACTIVE_WORKER_STATUS = 'aktif';

    public const DISPUTED_CONFIRMATION_STATUS = 'tidak_sesuai';

    public const REJECTED_JOB_STATUS = 'rejected';

    public function __construct(private ComplianceEvaluationService $evaluator) {}

    /**
     * Laporan lengkap satu periode: daftar perusahaan beserta evaluasinya dan ringkasan jumlah per hasil.
     * Sub-task 3.5.2.5: filter provinsi mempersempit perusahaan yang dievaluasi, sedangkan filter hasil
     * evaluasi hanya mempersempit daftar perusahaan (ringkasan tetap menghitung semua hasil).
     *
     * @param  array{month: int, year: int}  $period
     * @param  array{province: ?string, result: ?string}  $filters
     * @return array{period: array{month: int, year: int, label: string}, filters: array{province: ?string, result: ?string}, summary: array<string, int>, companies: list<array<string, mixed>>, generated_at: string}
     */
    public function report(array $period, array $filters): array
    {
        ['month' => $month, 'year' => $year] = $period;
        ['province' => $province, 'result' => $result] = $filters;
        $companies = $this->companies($month, $year, $province);

        return [
            'period' => $period + [
                'label' => Carbon::create($year, $month, 1)->locale('id')->translatedFormat('F Y'),
            ],
            'filters' => $filters,
            'summary' => $this->summarize($companies),
            'companies' => $result === null
                ? $companies
                : array_values(array_filter($companies, fn (array $company): bool => $company['evaluation']['result'] === $result)),
            'generated_at' => now()->toIso8601String(),
        ];
    }

    /**
     * Daftar provinsi perusahaan untuk pilihan filter.
     *
     * @return list<string>
     */
    public function provinceOptions(): array
    {
        return CompanyProfile::query()
            ->whereNotNull('province')
            ->where('province', '!=', '')
            ->distinct()
            ->orderBy('province')
            ->pluck('province')
            ->all();
    }

    /**
     * Data dan hasil evaluasi setiap perusahaan terdaftar untuk satu periode.
     *
     * @return list<array<string, mixed>>
     */
    public function companies(int $month, int $year, ?string $province = null): array
    {
        $companies = CompanyProfile::query()
            ->when($province, fn ($query, string $province) => $query->where('province', $province))
            ->orderBy('company_name')
            ->orderBy('id')
            ->get(['id', 'company_name', 'province', 'verification_status']);

        $data = $this->periodData($companies->modelKeys(), Carbon::create($year, $month, 1)->startOfMonth());

        return $companies
            ->map(function (CompanyProfile $company) use ($data): array {
                $metrics = $this->metricsFor($company, $data);

                return [
                    'company_id' => $company->id,
                    'company_name' => $company->company_name,
                    'province' => $company->province,
                ] + $metrics + ['evaluation' => $this->evaluator->evaluate($metrics)];
            })
            ->values()
            ->all();
    }

    /**
     * Mengambil data lowongan, pekerja, laporan gaji, dan pengaduan untuk satu periode.
     *
     * @param  list<int>  $companyIds
     * @return array<string, Collection>
     */
    private function periodData(array $companyIds, Carbon $periodStart): array
    {
        $periodEnd = $periodStart->copy()->endOfMonth();
        $rows = fn (string $table): Builder => DB::table($table)->whereIn('company_profile_id', $companyIds);

        return [
            'active_jobs' => $this->countByCompany($rows('job_postings')
                ->where('status', SupervisionDashboardService::ACTIVE_JOB_STATUS)
                ->where('created_at', '<=', $periodEnd)),
            'rejected_jobs' => $this->countByCompany($rows('job_postings')
                ->where('status', self::REJECTED_JOB_STATUS)
                ->whereBetween('created_at', [$periodStart, $periodEnd])),
            'open_complaints' => $this->countByCompany($rows('worker_complaints')
                ->whereIn('status', SupervisionDashboardService::OPEN_COMPLAINT_STATUSES)
                ->where('created_at', '<=', $periodEnd)),
            'workers' => $rows('hired_workers')
                ->where('employment_status', self::ACTIVE_WORKER_STATUS)
                ->whereDate('start_date', '<=', $periodEnd->toDateString())
                ->get(['id', 'company_profile_id']),
            'reports' => $rows('salary_reports')
                ->where('period_month', $periodStart->month)
                ->where('period_year', $periodStart->year)
                ->get(['company_profile_id', 'hired_worker_id', 'worker_confirmation_status']),
        ];
    }

    /**
     * Menghitung angka satu perusahaan dari data periode yang sudah diambil.
     *
     * @param  array<string, Collection>  $data
     * @return array<string, int|string|null>
     */
    private function metricsFor(CompanyProfile $company, array $data): array
    {
        $workers = $data['workers']->where('company_profile_id', $company->id);
        $reports = $data['reports']->where('company_profile_id', $company->id);
        $reportedWorkerIds = $data['reports']->pluck('hired_worker_id');

        return [
            'verification_status' => $company->verification_status,
            'active_jobs' => (int) $data['active_jobs']->get($company->id, 0),
            'rejected_jobs' => (int) $data['rejected_jobs']->get($company->id, 0),
            'active_workers' => $workers->count(),
            'salary_reports' => $reports->count(),
            'unreported_workers' => $workers->whereNotIn('id', $reportedWorkerIds)->count(),
            'disputed_reports' => $reports->where('worker_confirmation_status', self::DISPUTED_CONFIRMATION_STATUS)->count(),
            'open_complaints' => (int) $data['open_complaints']->get($company->id, 0),
        ];
    }

    /**
     * Jumlah perusahaan untuk setiap hasil evaluasi.
     *
     * @param  list<array<string, mixed>>  $companies
     * @return array<string, int>
     */
    public function summarize(array $companies): array
    {
        $results = collect($companies)->countBy(fn (array $company): string => $company['evaluation']['result']);

        return [
            'total' => count($companies),
            ComplianceEvaluationService::RESULT_NO_FINDINGS => (int) $results->get(ComplianceEvaluationService::RESULT_NO_FINDINGS, 0),
            ComplianceEvaluationService::RESULT_NEEDS_REVIEW => (int) $results->get(ComplianceEvaluationService::RESULT_NEEDS_REVIEW, 0),
            ComplianceEvaluationService::RESULT_PRIORITY_REVIEW => (int) $results->get(ComplianceEvaluationService::RESULT_PRIORITY_REVIEW, 0),
        ];
    }

    /**
     * @return Collection<int, int>
     */
    private function countByCompany(Builder $query): Collection
    {
        return $query
            ->select('company_profile_id', DB::raw('COUNT(*) as total'))
            ->groupBy('company_profile_id')
            ->pluck('total', 'company_profile_id');
    }
}
