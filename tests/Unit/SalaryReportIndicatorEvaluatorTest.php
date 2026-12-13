<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\SalaryReportIndicatorEvaluator;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use TypeError;

class SalaryReportIndicatorEvaluatorTest extends TestCase
{
    #[DataProvider('indicatorScenarios')]
    public function test_evaluates_company_period(
        array $reported,
        ?array $expected,
        bool $reliable,
        array $result,
    ): void {
        $actual = (new SalaryReportIndicatorEvaluator)->evaluate($reported, $expected, $reliable);

        $expectedResult = array_combine([
            'report_existence_status',
            'reporting_completeness_status',
            'recorded_report_count',
            'distinct_reported_worker_count',
            'expected_worker_count',
            'covered_worker_count',
            'missing_worker_count',
            'completeness_percentage',
            'data_quality_flags',
        ], $result);
        ksort($expectedResult);
        ksort($actual);

        $this->assertSame($expectedResult, $actual);
    }

    public static function indicatorScenarios(): array
    {
        $ten = range(1, 10);
        $seven = range(1, 7);

        // Result order: existence, completeness, records, distinct, expected, covered, missing, percent, flags.
        return [
            'complete' => [$ten, $ten, true, ['recorded', 'complete', 10, 10, 10, 10, 0, 100.0, []]],
            'partial' => [$seven, $ten, true, ['recorded', 'partial', 7, 7, 10, 7, 3, 70.0, []]],
            'known population without reports' => [[], $ten, true, ['not_recorded', 'none', 0, 0, 10, 0, 10, 0.0, []]],
            'unknown population with reports' => [[1], null, true, ['recorded', 'unavailable', 1, 1, null, null, null, null, []]],
            'unknown population without reports' => [[], null, true, ['unavailable', 'unavailable', 0, 0, null, null, null, null, []]],
            'known empty population' => [[], [], true, ['unavailable', 'not_required', 0, 0, 0, 0, 0, null, []]],
            'duplicate reports' => [[1, 1], [1], true, ['recorded', 'complete', 2, 1, 1, 1, 0, 100.0, ['duplicate_worker_period']]],
            'outside expected population' => [[...$seven, 11], $ten, true, ['recorded', 'partial', 8, 8, 10, 7, 3, 70.0, []]],
            'unreliable without reports' => [[], [1], false, ['unavailable', 'unavailable', 0, 0, 1, null, null, null, []]],
            'unreliable with reports' => [[1], [1], false, ['recorded', 'unavailable', 1, 1, 1, null, null, null, []]],
            'reports outside empty population' => [[1], [], true, ['recorded', 'not_required', 1, 1, 0, 0, 0, null, []]],
            'duplicate expected IDs' => [[1], [1, 1, 2, 2], true, ['recorded', 'partial', 1, 1, 2, 1, 1, 50.0, []]],
            'only reports outside the population' => [[2], [1], true, ['recorded', 'none', 1, 1, 1, 0, 1, 0.0, []]],
            'unreliable with empty population' => [[], [], false, ['unavailable', 'unavailable', 0, 0, 0, null, null, null, []]],
        ];
    }

    public function test_same_input_produces_same_output_without_mutating_inputs(): void
    {
        $evaluator = new SalaryReportIndicatorEvaluator;
        $reported = [1, 1];
        $expected = [1, 2, 2];
        $flags = ['company_mismatch', 'company_mismatch', 'duplicate_worker_period'];

        $result = $evaluator->evaluate($reported, $expected, false, $flags);

        $this->assertSame($result, $evaluator->evaluate($reported, $expected, false, $flags));
        $this->assertSame(['company_mismatch', 'duplicate_worker_period'], $result['data_quality_flags']);
        $this->assertSame([1, 1], $reported);
        $this->assertSame([1, 2, 2], $expected);
        $this->assertSame(['company_mismatch', 'company_mismatch', 'duplicate_worker_period'], $flags);
    }

    #[DataProvider('invalidInputs')]
    public function test_invalid_input_is_rejected(array $arguments, string $exception): void
    {
        $this->expectException($exception);

        (new SalaryReportIndicatorEvaluator)->evaluate(...$arguments);
    }

    public static function invalidInputs(): array
    {
        return [
            'numeric string ID' => [[['1'], null, true], InvalidArgumentException::class],
            'float ID' => [[[1.0], null, true], InvalidArgumentException::class],
            'zero ID' => [[[0], null, true], InvalidArgumentException::class],
            'negative ID' => [[[], [-1], true], InvalidArgumentException::class],
            'boolean ID' => [[[true], null, true], InvalidArgumentException::class],
            'associative IDs' => [[['worker' => 1], null, true], InvalidArgumentException::class],
            'associative expected IDs' => [[[], [2 => 1], true], InvalidArgumentException::class],
            'associative flag list' => [[[], null, true, ['flag' => 'company_mismatch']], InvalidArgumentException::class],
            'unknown flag' => [[[], null, true, ['other']], InvalidArgumentException::class],
            'non-string flag' => [[[], null, true, [1]], InvalidArgumentException::class],
            'non-array reports' => [['1', null, true], TypeError::class],
            'non-boolean reliability' => [[[], null, 'false'], TypeError::class],
        ];
    }
}
