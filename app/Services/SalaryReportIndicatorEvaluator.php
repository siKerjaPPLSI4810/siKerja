<?php

declare(strict_types=1);

namespace App\Services;

use InvalidArgumentException;

class SalaryReportIndicatorEvaluator
{
    private const QUALITY_FLAGS = [
        'company_mismatch',
        'missing_worker_reference',
        'invalid_period',
        'duplicate_worker_period',
        'period_before_employment',
        'unknown_confirmation',
    ];

    /**
     * Evaluate one company-period group. Each report contributes one worker ID.
     *
     * @param  list<int>  $reportedWorkerIds
     * @param  list<int>|null  $expectedWorkerIds
     * @param  list<string>  $dataQualityFlags
     * @return array{
     *     report_existence_status: 'recorded'|'not_recorded'|'unavailable',
     *     recorded_report_count: int,
     *     distinct_reported_worker_count: int,
     *     expected_worker_count: int|null,
     *     covered_worker_count: int|null,
     *     missing_worker_count: int|null,
     *     reporting_completeness_status: 'complete'|'partial'|'none'|'unavailable'|'not_required',
     *     completeness_percentage: float|null,
     *     data_quality_flags: list<string>
     * }
     */
    public function evaluate(
        array $reportedWorkerIds,
        ?array $expectedWorkerIds,
        bool $matchingReliable,
        array $dataQualityFlags = [],
    ): array {
        $reportedWorkers = $this->workerSet($reportedWorkerIds, 'reportedWorkerIds');
        $expectedWorkers = $expectedWorkerIds === null
            ? null
            : $this->workerSet($expectedWorkerIds, 'expectedWorkerIds');

        if (! array_is_list($dataQualityFlags)) {
            throw new InvalidArgumentException('dataQualityFlags must be a list of recognized flags.');
        }

        foreach ($dataQualityFlags as $flag) {
            if (! in_array($flag, self::QUALITY_FLAGS, true)) {
                throw new InvalidArgumentException('dataQualityFlags must contain only recognized flags.');
            }
        }

        $recordedCount = count($reportedWorkerIds);
        $distinctCount = count($reportedWorkers);
        $expectedCount = $expectedWorkers === null ? null : count($expectedWorkers);
        if ($recordedCount > $distinctCount) {
            $dataQualityFlags[] = 'duplicate_worker_period';
        }

        $existence = match (true) {
            $recordedCount > 0 => 'recorded',
            $matchingReliable && $expectedCount !== null && $expectedCount > 0 => 'not_recorded',
            default => 'unavailable',
        };

        $coveredCount = null;
        $missingCount = null;
        $percentage = null;
        $completeness = 'unavailable';

        if ($matchingReliable && $expectedWorkers !== null) {
            $coveredCount = count(array_intersect_key($expectedWorkers, $reportedWorkers));
            $missingCount = $expectedCount - $coveredCount;
            $completeness = match (true) {
                $expectedCount === 0 => 'not_required',
                $coveredCount === 0 => 'none',
                $missingCount === 0 => 'complete',
                default => 'partial',
            };

            if ($expectedCount > 0) {
                $percentage = 100.0 * $coveredCount / $expectedCount;
            }
        }

        return [
            'report_existence_status' => $existence,
            'recorded_report_count' => $recordedCount,
            'distinct_reported_worker_count' => $distinctCount,
            'expected_worker_count' => $expectedCount,
            'covered_worker_count' => $coveredCount,
            'missing_worker_count' => $missingCount,
            'reporting_completeness_status' => $completeness,
            'completeness_percentage' => $percentage,
            'data_quality_flags' => array_values(array_unique($dataQualityFlags)),
        ];
    }

    /** @return array<int, true> */
    private function workerSet(array $workerIds, string $parameter): array
    {
        if (! array_is_list($workerIds)) {
            throw new InvalidArgumentException($parameter.' must be a list of positive integer IDs.');
        }

        $workers = [];
        foreach ($workerIds as $id) {
            if (! is_int($id) || $id < 1) {
                throw new InvalidArgumentException($parameter.' must contain only positive integer IDs.');
            }

            $workers[$id] = true;
        }

        return $workers;
    }
}
