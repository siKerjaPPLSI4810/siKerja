<?php

namespace App\Services;

/**
 * PBI 3.5.2 - Membuat Laporan dan Mengevaluasi Kepatuhan Perusahaan.
 * Sub-task 3.5.2.2: aturan evaluasi kepatuhan perusahaan per periode (bulan dan tahun).
 *
 * Hasil evaluasi adalah penanda untuk ditinjau, bukan vonis pelanggaran hukum.
 * Lowongan aktif dan ditolak hanya ditampilkan sebagai informasi, tidak dihitung sebagai temuan.
 */
class ComplianceEvaluationService
{
    public const RESULT_NO_FINDINGS = 'no_findings';

    public const RESULT_NEEDS_REVIEW = 'needs_review';

    public const RESULT_PRIORITY_REVIEW = 'priority_review';

    /** Jumlah temuan minimum untuk hasil "Prioritas tinjauan". */
    public const PRIORITY_THRESHOLD = 2;

    public const RESULT_LABELS = [
        self::RESULT_NO_FINDINGS => 'Tanpa temuan',
        self::RESULT_NEEDS_REVIEW => 'Perlu ditinjau',
        self::RESULT_PRIORITY_REVIEW => 'Prioritas tinjauan',
    ];

    /** Kode temuan beserta label singkat dan aturan lengkapnya. */
    public const FINDINGS = [
        'unverified_company' => [
            'label' => 'Belum terverifikasi',
            'rule' => 'Status verifikasi perusahaan bukan "terverifikasi".',
        ],
        'unreported_salary' => [
            'label' => 'Gaji belum dilaporkan',
            'rule' => 'Ada pekerja berstatus aktif yang sudah mulai bekerja sebelum akhir bulan, tetapi belum memiliki laporan gaji untuk periode tersebut.',
        ],
        'disputed_salary_report' => [
            'label' => 'Laporan gaji dibantah',
            'rule' => 'Ada laporan gaji periode tersebut yang dikonfirmasi pekerja sebagai "tidak sesuai".',
        ],
        'open_complaint' => [
            'label' => 'Pengaduan belum selesai',
            'rule' => 'Ada pengaduan pekerja yang dibuat sampai akhir bulan dan berstatus masuk, diverifikasi, mediasi, atau tindak lanjut.',
        ],
    ];

    /**
     * Mengevaluasi satu perusahaan pada satu periode berdasarkan angka yang sudah dihitung.
     *
     * @param  array{verification_status: ?string, unreported_workers: int, disputed_reports: int, open_complaints: int}  $metrics
     * @return array{findings: list<string>, finding_count: int, result: string, result_label: string}
     */
    public function evaluate(array $metrics): array
    {
        $findings = [];

        if (($metrics['verification_status'] ?? null) !== SupervisionDashboardService::VERIFIED_COMPANY_STATUS) {
            $findings[] = 'unverified_company';
        }

        if (($metrics['unreported_workers'] ?? 0) > 0) {
            $findings[] = 'unreported_salary';
        }

        if (($metrics['disputed_reports'] ?? 0) > 0) {
            $findings[] = 'disputed_salary_report';
        }

        if (($metrics['open_complaints'] ?? 0) > 0) {
            $findings[] = 'open_complaint';
        }

        $result = $this->resultFor(count($findings));

        return [
            'findings' => $findings,
            'finding_count' => count($findings),
            'result' => $result,
            'result_label' => self::RESULT_LABELS[$result],
        ];
    }

    public function resultFor(int $findingCount): string
    {
        return match (true) {
            $findingCount >= self::PRIORITY_THRESHOLD => self::RESULT_PRIORITY_REVIEW,
            $findingCount === 1 => self::RESULT_NEEDS_REVIEW,
            default => self::RESULT_NO_FINDINGS,
        };
    }

    /**
     * Aturan evaluasi dalam bentuk yang siap ditampilkan di halaman.
     *
     * @return array{findings: list<array{key: string, label: string, rule: string}>, results: list<array{key: string, label: string, rule: string}>}
     */
    public function rules(): array
    {
        return [
            'findings' => collect(self::FINDINGS)
                ->map(fn (array $finding, string $key): array => ['key' => $key] + $finding)
                ->values()
                ->all(),
            'results' => [
                ['key' => self::RESULT_NO_FINDINGS, 'label' => self::RESULT_LABELS[self::RESULT_NO_FINDINGS], 'rule' => 'Tidak ada temuan.'],
                ['key' => self::RESULT_NEEDS_REVIEW, 'label' => self::RESULT_LABELS[self::RESULT_NEEDS_REVIEW], 'rule' => 'Terdapat 1 temuan.'],
                ['key' => self::RESULT_PRIORITY_REVIEW, 'label' => self::RESULT_LABELS[self::RESULT_PRIORITY_REVIEW], 'rule' => 'Terdapat '.self::PRIORITY_THRESHOLD.' temuan atau lebih.'],
            ],
        ];
    }
}