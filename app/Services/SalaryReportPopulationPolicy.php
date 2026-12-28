<?php

namespace App\Services;

use Carbon\CarbonImmutable;

final readonly class SalaryReportPopulationPolicy
{
    public const SNAPSHOT = 'current_snapshot';

    public const EXISTING = 'existing_reports';

    public const INCLUDED_STATUSES = ['aktif'];

    public const STATUS_LABELS = [
        'all' => 'Semua status',
        'recorded' => 'Laporan tercatat',
        'not_recorded' => 'Laporan belum tercatat',
        'unavailable' => 'Status tidak tersedia',
    ];

    public const REVIEW_FLAGS = [
        'company_mismatch', 'missing_worker_reference', 'duplicate_worker_period',
        'period_before_employment', 'unknown_confirmation', 'invalid_period',
    ];

    public CarbonImmutable $asOf;

    public bool $snapshotEnabled;

    public bool $reviewEnabled;

    public function __construct()
    {
        $this->asOf = CarbonImmutable::now('Asia/Jakarta');
        $this->snapshotEnabled = config('salary_report_monitoring.snapshot_enabled') === true;
        $this->reviewEnabled = config('salary_report_monitoring.review_indicator_enabled') === true;
    }

    public function supportsSnapshot(?int $month, ?int $year): bool
    {
        return $this->snapshotEnabled && $month === $this->asOf->month && $year === $this->asOf->year;
    }

    public function metadata(bool $snapshot): array
    {
        $metadata = [
            'population_basis' => $snapshot ? 'current_active_worker_snapshot' : self::EXISTING,
            'obligation_assessment_available' => false,
            'limitation' => $snapshot
                ? 'Penilaian terbatas pada record kerja aktif yang tercatat saat pemeriksaan.'
                : 'Cakupan terbatas pada laporan yang dapat diatribusikan. Laporan bermasalah dapat dikecualikan. Kelengkapan kewajiban pelaporan belum dapat dinilai. Penanda kualitas terbatas pada pemeriksaan kelompok di halaman ini.',
        ];
        if ($this->reviewEnabled) {
            $metadata['review_indicator_enabled'] = true;
        }
        if ($snapshot) {
            $metadata += [
                'snapshot_assessment_available' => true,
                'as_of' => $this->asOf->toIso8601String(),
                'timezone' => 'Asia/Jakarta',
                'scope_period' => ['period_year' => $this->asOf->year, 'period_month' => $this->asOf->month],
                'included_employment_statuses' => self::INCLUDED_STATUSES,
            ];
        }

        return $metadata;
    }
}
