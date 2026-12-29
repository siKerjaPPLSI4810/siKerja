<?php

namespace Tests\Unit;

use App\Services\SalaryComplianceEvaluator;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SalaryComplianceEvaluatorTest extends TestCase
{
    #[DataProvider('arithmetic')]
    public function test_exact_arithmetic_is_deterministic(string $report, string $standard, string $status, string $difference): void
    {
        $input = $this->input(['reported_amount' => $report, 'minimum_wage_amount' => $standard]);
        $before = $input;
        $approval = $this->approval();
        $approvalBefore = $approval;
        $evaluator = new SalaryComplianceEvaluator;
        $expected = ['comparison_status' => $status, 'difference_amount' => $difference, 'reason_codes' => []];
        $this->assertSame($expected, $evaluator->evaluate($input, $approval));
        $this->assertSame($expected, $evaluator->evaluate($input, $approval));
        $this->assertSame($before, $input);
        $this->assertSame($approvalBefore, $approval);
    }

    public static function arithmetic(): iterable
    {
        yield ['4500000.00', '5000000.00', 'below_standard', '-500000.00'];
        yield ['5000000.00', '5000000.00', 'equal_to_standard', '0.00'];
        yield ['5500000.00', '5000000.00', 'above_standard', '500000.00'];
        yield ['100.00', '100.01', 'below_standard', '-0.01'];
        yield ['100.01', '100.00', 'above_standard', '0.01'];
        yield ['999999999999.99', '9999999999999.99', 'below_standard', '-9000000000000.00'];
        yield ['999999999999.99', '0.01', 'above_standard', '999999999999.98'];
        yield ['1.00', '0.01', 'above_standard', '0.99'];
    }

    #[DataProvider('invalidAmounts')]
    public function test_noncanonical_or_invalid_internal_money_throws(string $field, mixed $value): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Invalid salary comparison input contract.');
        (new SalaryComplianceEvaluator)->evaluate($this->input([$field => $value]), $this->approval());
    }

    public static function invalidAmounts(): iterable
    {
        foreach (['0001.00', '1e2', 'Rp 1.00', '1,000.00', ' 1.00', 1.0, 1, '1.000', '1.0', null,
            '', '-1.00', '0.00', '0.99', '1000000000000.00'] as $index => $value) {
            yield 'report '.$index => ['reported_amount', $value];
        }
        foreach ([null, '0.00', '0001.00', 1, '10000000000000.00'] as $index => $value) {
            yield 'benchmark '.$index => ['minimum_wage_amount', $value];
        }
    }

    #[DataProvider('contractDefects')]
    public function test_contradictions_throw_without_echoing_the_input(array $overrides, ?string $remove = null): void
    {
        $input = $this->input($overrides);
        if ($remove !== null) {
            unset($input[$remove]);
        }
        try {
            (new SalaryComplianceEvaluator)->evaluate($input, null);
            $this->fail('Contract violation did not throw.');
        } catch (LogicException $error) {
            $this->assertSame('Invalid salary comparison input contract.', $error->getMessage());
            $this->assertStringNotContainsString('SENSITIVE-SENTINEL', $error->getMessage());
        }
    }

    public static function contractDefects(): iterable
    {
        yield [['recorded_report_count' => 2]];
        yield [['report_data_status' => 'unavailable']];
        yield [['standard_resolution_status' => 'unavailable']];
        yield [['location_period' => null]];
        yield [['location_period' => '2025-06']];
        yield [['standard_period' => '2026-07']];
        yield [['standard_effective_until' => '2026-06-29']];
        yield [['standard_effective_from' => '2026-02-30']];
        yield [['verification_status' => 'unverified']];
        yield [['standard_wage_type' => 'UMP']];
        yield [['report_data_status' => 'SENSITIVE-SENTINEL']];
        yield [['standard_resolution_status' => 'unknown']];
        yield [['location_resolution_status' => 'unknown']];
        yield [['reason_codes' => ['SENSITIVE-SENTINEL']]];
        yield [['reason_codes' => ['duplicate_worker_period']]];
        yield [['reason_codes' => [false]]];
        yield [['report_currency' => 360]];
        yield [[], 'reported_amount'];
        yield [[], 'reason_codes'];
    }

    #[DataProvider('upstreamBlockers')]
    public function test_upstream_blockers_are_preserved_before_context(array $input, array $reasons): void
    {
        $this->assertSame($this->unavailable($reasons), (new SalaryComplianceEvaluator)->evaluate($this->input($input), null));
    }

    public static function upstreamBlockers(): iterable
    {
        $noReport = ['report_data_status' => 'unavailable', 'reported_amount' => null];
        $noStandard = ['standard_resolution_status' => 'unavailable', 'minimum_wage_amount' => null, 'standard_period' => null,
            'standard_effective_from' => null, 'standard_effective_until' => null, 'standard_currency' => null,
            'standard_wage_type' => null, 'amount_basis' => null, 'verification_status' => null];
        foreach (['missing_reported_amount', 'invalid_reported_amount', 'report_attribution_unavailable', 'duplicate_worker_period'] as $reason) {
            yield $reason => [$noReport + ['recorded_report_count' => $reason === 'duplicate_worker_period' ? 2 : 1,
                'reason_codes' => [$reason]], [$reason]];
        }
        foreach (['unavailable' => 'missing_work_location', 'ambiguous' => 'ambiguous_work_location',
            'candidate' => 'unverified_location', 'proxy' => 'unverified_location'] as $status => $reason) {
            yield $status => [$noStandard + ['location_resolution_status' => $status, 'location_period' => null,
                'reason_codes' => [$reason]], [$reason]];
        }
        foreach (['minimum_wage_not_found', 'unverified_minimum_wage', 'ambiguous_minimum_wage',
            'invalid_minimum_wage', 'minimum_wage_period_change', 'unsupported_wage_type'] as $reason) {
            yield $reason => [$noStandard + ['reason_codes' => [$reason]], [$reason]];
        }
        yield 'ordered and deduplicated' => [
            $noReport + $noStandard + ['recorded_report_count' => 2, 'location_resolution_status' => 'ambiguous',
                'location_period' => null, 'reason_codes' => ['ambiguous_work_location', 'duplicate_worker_period', 'ambiguous_work_location']],
            ['duplicate_worker_period', 'ambiguous_work_location'],
        ];
        yield 'report then standard' => [
            $noReport + $noStandard + ['reason_codes' => ['ambiguous_minimum_wage', 'report_attribution_unavailable']],
            ['report_attribution_unavailable', 'ambiguous_minimum_wage'],
        ];
    }

    #[DataProvider('unsupportedContexts')]
    public function test_scope_currency_basis_and_derived_permission_must_match(array $input, array $approval): void
    {
        $this->assertSame($this->unavailable(['unsupported_comparison_context']), (new SalaryComplianceEvaluator)->evaluate(
            $this->input($input), $this->approval($approval),
        ));
    }

    public static function unsupportedContexts(): iterable
    {
        yield 'mode' => [[], ['mode' => 'legal']];
        yield 'basis' => [['amount_basis' => 'hourly'], []];
        yield 'report basis unknown' => [[], ['report_basis' => null]];
        yield 'approval basis mismatch' => [[], ['benchmark_basis' => 'hourly']];
        yield 'currency mismatch' => [['standard_currency' => 'USD'], []];
        yield 'currency unknown' => [['report_currency' => null], []];
        yield 'approval currency mismatch' => [[], ['currency' => 'USD']];
        yield 'type outside approval' => [[], ['wage_types' => ['UMP']]];
        yield 'company outside approval' => [[], ['company_ids' => [100]]];
        yield 'month outside approval' => [[], ['period_until' => '2026-05']];
        yield 'period malformed' => [[], ['period_until' => '2026-99']];
        yield 'derived permission denied' => [[], ['can_view_derived' => false]];
        yield 'derived permission not a boolean' => [[], ['can_view_derived' => 1]];
    }

    public function test_december_benchmark_must_cover_the_start_of_the_next_year(): void
    {
        $input = $this->input([
            'period_month' => 12, 'location_period' => '2026-12', 'standard_period' => '2026-12',
        ]);
        $approval = $this->approval(['period_until' => '2026-12']);
        $evaluator = new SalaryComplianceEvaluator;
        $this->assertSame('below_standard', $evaluator->evaluate($input, $approval)['comparison_status']);

        $input['standard_effective_until'] = '2026-12-31';
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Invalid salary comparison input contract.');
        $evaluator->evaluate($input, $approval);
    }

    public function test_nominals_and_verified_location_do_not_grant_comparison(): void
    {
        $this->assertSame($this->unavailable(['comparison_context_not_approved']),
            (new SalaryComplianceEvaluator)->evaluate($this->input(), null));
    }

    private function input(array $overrides = []): array
    {
        return $overrides + [
            'company_id' => 1, 'period_year' => 2026, 'period_month' => 6, 'wage_type' => 'UMK',
            'reported_amount' => '4500000.00', 'report_data_status' => 'available', 'recorded_report_count' => 1,
            'report_currency' => 'IDR', 'location_resolution_status' => 'verified', 'location_period' => '2026-06',
            'standard_resolution_status' => 'resolved', 'minimum_wage_amount' => '5000000.00',
            'standard_currency' => 'IDR', 'standard_wage_type' => 'UMK', 'amount_basis' => 'monthly_general_benchmark',
            'verification_status' => 'verified', 'standard_period' => '2026-06',
            'standard_effective_from' => '2026-01-01', 'standard_effective_until' => '2027-01-01', 'reason_codes' => [],
        ];
    }

    private function approval(array $overrides = []): array
    {
        return $overrides + [
            'mode' => 'general_numeric', 'report_basis' => 'reported_paid_amount',
            'benchmark_basis' => 'monthly_general_benchmark', 'currency' => 'IDR', 'wage_types' => ['UMK'],
            'company_ids' => [1], 'period_from' => '2026-06', 'period_until' => '2026-06', 'can_view_derived' => true,
        ];
    }

    private function unavailable(array $reasons): array
    {
        return ['comparison_status' => 'unavailable', 'difference_amount' => null, 'reason_codes' => $reasons];
    }
}
