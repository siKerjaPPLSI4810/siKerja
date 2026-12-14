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
     *
     * @return array{period: array{month: int, year: int, label: string}, summary: array<string, int>, companies: list<array<string, mixed>>, generated_at: string}
         /**
     * Laporan lengkap satu periode: daftar perusahaan beserta evaluasinya dan ringkasan jumlah per hasil.
     * Sub-task 3.5.2.5: filter provinsi mempersempit perusahaan yang dievaluasi, sedangkan filter hasil
     * evaluasi hanya mempersempit daftar perusahaan (ringkasan tetap menghitung semua hasil).
     *
     * @return array{period: array{month: int, year: int, label: string}, filters: array{province: ?string, result: ?string}, summary: array<string, int>, companies: list<array<string, mixed>>, generated_at: string}
     */
    public function report(int $month, int $year, ?string $province = null, ?string $result = null): array
    {
        $companies = $this->companies($month, $year, $province);

        return [
            'period' => [
                'month' => $month,
                'year' => $year,
                'label' => Carbon::create($year, $month, 1)->locale('id')->translatedFormat('F Y'),
            ],
            'filters' => [
                'province' => $province,
                'result' => $result,
            ],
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
        $periodStart = Carbon::create($year, $month, 1)->startOfMonth();
        $periodEnd = $periodStart->copy()->endOfMonth();

        /** @var \Illuminate\Database\Eloquent\Collection<int, CompanyProfile> $companies */
        $companies = CompanyProfile::query()
            ->when($province, fn ($query, string $province) => $query->where('province', $province))
            ->orderBy('company_name')
            ->orderBy('id')
            ->get(['id', 'company_name', 'province', 'verification_status']);

        if ($companies->isEmpty()) {
            return [];
        }

        $companyIds = $companies->pluck('id')->all();

        $activeJobs = $this->countByCompany(
            DB::table('job_postings')
                ->whereIn('company_profile_id', $companyIds)
                ->where('status', SupervisionDashboardService::ACTIVE_JOB_STATUS)
                ->where('created_at', '<=', $periodEnd)
        );

        $rejectedJobs = $this->countByCompany(
            DB::table('job_postings')
                ->whereIn('company_profile_id', $companyIds)
                ->where('status', self::REJECTED_JOB_STATUS)
                ->whereBetween('created_at', [$periodStart, $periodEnd])
        );

        $activeWorkers = DB::table('hired_workers')
            ->whereIn('company_profile_id', $companyIds)
            ->where('employment_status', self::ACTIVE_WORKER_STATUS)
            ->whereDate('start_date', '<=', $periodEnd->toDateString())
            ->get(['id', 'company_profile_id']);

        $reports = DB::table('salary_reports')
            ->whereIn('company_profile_id', $companyIds)
            ->where('period_month', $month)
            ->where('period_year', $year)
            ->get(['company_profile_id', 'hired_worker_id', 'worker_confirmation_status']);

        $reportedWorkerIds = $reports->pluck('hired_worker_id')->unique()->flip();

        $openComplaints = $this->countByCompany(
            DB::table('worker_complaints')
                ->whereIn('company_profile_id', $companyIds)
                ->whereIn('status', SupervisionDashboardService::OPEN_COMPLAINT_STATUSES)
                ->where('created_at', '<=', $periodEnd)
        );

        return $companies
            ->map(function (CompanyProfile $company) use ($activeJobs, $rejectedJobs, $activeWorkers, $reports, $reportedWorkerIds, $openComplaints): array {
                $workers = $activeWorkers->where('company_profile_id', $company->id);
                $companyReports = $reports->where('company_profile_id', $company->id);

                $metrics = [
                    'verification_status' => $company->verification_status,
                    'active_jobs' => (int) $activeJobs->get($company->id, 0),
                    'rejected_jobs' => (int) $rejectedJobs->get($company->id, 0),
                    'active_workers' => $workers->count(),
                    'salary_reports' => $companyReports->count(),
                    'unreported_workers' => $workers->reject(fn (object $worker): bool => $reportedWorkerIds->has($worker->id))->count(),
                    'disputed_reports' => $companyReports->where('worker_confirmation_status', self::DISPUTED_CONFIRMATION_STATUS)->count(),
                    'open_complaints' => (int) $openComplaints->get($company->id, 0),
                ];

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