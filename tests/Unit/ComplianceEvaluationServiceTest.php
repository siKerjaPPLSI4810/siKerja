<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\ComplianceEvaluationService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * PBI 3.5.2 - Sub-task 3.5.2.6: menguji aturan evaluasi kepatuhan perusahaan (sub-task 3.5.2.2).
 */
class ComplianceEvaluationServiceTest extends TestCase
{
    #[DataProvider('evaluationScenarios')]
    public function test_findings_and_result_follow_the_agreed_rules(array $metrics, array $expectedFindings, string $expectedResult): void
    {
        $evaluation = (new ComplianceEvaluationService)->evaluate($metrics);

        $this->assertSame($expectedFindings, $evaluation['findings']);
        $this->assertSame(count($expectedFindings), $evaluation['finding_count']);
        $this->assertSame($expectedResult, $evaluation['result']);
        $this->assertSame(ComplianceEvaluationService::RESULT_LABELS[$expectedResult], $evaluation['result_label']);
    }

    public static function evaluationScenarios(): array
    {
        $clean = ['verification_status' => 'verified', 'unreported_workers' => 0, 'disputed_reports' => 0, 'open_complaints' => 0];

        return [
            'tanpa temuan' => [$clean, [], 'no_findings'],
            'belum terverifikasi' => [['verification_status' => 'pending'] + $clean, ['unverified_company'], 'needs_review'],
            'verifikasi ditolak' => [['verification_status' => 'rejected'] + $clean, ['unverified_company'], 'needs_review'],
            'gaji belum dilaporkan' => [['unreported_workers' => 3] + $clean, ['unreported_salary'], 'needs_review'],
            'laporan dibantah' => [['disputed_reports' => 1] + $clean, ['disputed_salary_report'], 'needs_review'],
            'pengaduan belum selesai' => [['open_complaints' => 2] + $clean, ['open_complaint'], 'needs_review'],
            'dua temuan' => [
                ['unreported_workers' => 1, 'disputed_reports' => 1] + $clean,
                ['unreported_salary', 'disputed_salary_report'],
                'priority_review',
            ],
            'semua temuan' => [
                ['verification_status' => 'pending', 'unreported_workers' => 1, 'disputed_reports' => 1, 'open_complaints' => 1],
                ['unverified_company', 'unreported_salary', 'disputed_salary_report', 'open_complaint'],
                'priority_review',
            ],
        ];
    }

    public function test_result_thresholds(): void
    {
        $evaluator = new ComplianceEvaluationService;

        $this->assertSame('no_findings', $evaluator->resultFor(0));
        $this->assertSame('needs_review', $evaluator->resultFor(1));
        $this->assertSame('priority_review', $evaluator->resultFor(ComplianceEvaluationService::PRIORITY_THRESHOLD));
        $this->assertSame('priority_review', $evaluator->resultFor(4));
    }

    public function test_rules_list_every_finding_and_result_for_display(): void
    {
        $rules = (new ComplianceEvaluationService)->rules();

        $this->assertSame(array_keys(ComplianceEvaluationService::FINDINGS), array_column($rules['findings'], 'key'));
        $this->assertSame(array_keys(ComplianceEvaluationService::RESULT_LABELS), array_column($rules['results'], 'key'));
        $this->assertStringContainsString((string) ComplianceEvaluationService::PRIORITY_THRESHOLD, $rules['results'][2]['rule']);
    }
}