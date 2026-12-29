<?php

namespace App\Services;

use Brick\Math\BigDecimal;
use LogicException;

final class SalaryComplianceEvaluator
{
    private const REPORT_REASONS = [
        'missing_reported_amount', 'invalid_reported_amount', 'duplicate_worker_period', 'report_attribution_unavailable',
    ];

    private const LOCATION_REASONS = ['missing_work_location', 'ambiguous_work_location', 'unverified_location'];

    private const STANDARD_REASONS = [
        'minimum_wage_not_found', 'ambiguous_minimum_wage', 'invalid_minimum_wage',
        'unverified_minimum_wage', 'minimum_wage_period_change', 'unsupported_wage_type',
    ];

    /**
     * @param  array{
     *     company_id: int, period_year: int, period_month: int, wage_type: string,
     *     reported_amount: ?string, report_data_status: string, recorded_report_count: int,
     *     report_currency: ?string, location_resolution_status: string, location_period: ?string,
     *     standard_resolution_status: string, minimum_wage_amount: ?string, standard_currency: ?string,
     *     standard_wage_type: ?string, amount_basis: ?string, verification_status: ?string,
     *     standard_period: ?string, standard_effective_from: ?string, standard_effective_until: ?string,
     *     reason_codes: list<string>
     * }  $input  One authorized worker-period and the outcome of its internal location lookup and resolver call.
     * @param  array{mode: string, report_basis: string, benchmark_basis: string, currency: string,
     *     wage_types: list<string>, company_ids: list<int>, period_from: string, period_until: string,
     *     can_view_derived: bool}|null  $approvedContext
     * @return array{comparison_status: string, difference_amount: ?string, reason_codes: list<string>}
     */
    public function evaluate(array $input, ?array $approvedContext): array
    {
        $period = $this->validateInput($input);
        $reasons = $this->upstreamReasons($input);
        if ($reasons !== []) {
            return $this->unavailable($reasons);
        }

        if (! in_array($input['wage_type'], ['UMP', 'UMK'], true)) {
            return $this->unavailable(['unsupported_wage_type']);
        }

        if ($input['report_currency'] !== 'IDR' || $input['standard_currency'] !== $input['report_currency']
            || $input['amount_basis'] !== 'monthly_general_benchmark') {
            return $this->unavailable(['unsupported_comparison_context']);
        }

        if ($approvedContext === null) {
            return $this->unavailable(['comparison_context_not_approved']);
        }

        if (! $this->covers($approvedContext, $input, $period)) {
            return $this->unavailable(['unsupported_comparison_context']);
        }

        $difference = BigDecimal::of($input['reported_amount'])->minus($input['minimum_wage_amount'])->toScale(2);

        return [
            'comparison_status' => match ($difference->getSign()) {
                -1 => 'below_standard',
                0 => 'equal_to_standard',
                1 => 'above_standard',
            },
            'difference_amount' => (string) $difference,
            'reason_codes' => [],
        ];
    }

    private function validateInput(array $input): string
    {
        foreach (['reported_amount', 'report_currency', 'location_period', 'minimum_wage_amount',
            'standard_currency', 'standard_wage_type', 'amount_basis', 'verification_status',
            'standard_period', 'standard_effective_from', 'standard_effective_until'] as $field) {
            if (! array_key_exists($field, $input) || ($input[$field] !== null && ! is_string($input[$field]))) {
                throw $this->invalidContract();
            }
        }

        $period = $this->validatedReportPeriod($input);
        $report = $input['report_data_status'] ?? null;
        $location = $input['location_resolution_status'] ?? null;
        $standard = $input['standard_resolution_status'] ?? null;
        if (! in_array($report, ['available', 'unavailable'], true)
            || ! in_array($location, ['verified', 'candidate', 'proxy', 'ambiguous', 'unavailable'], true)
            || ! in_array($standard, ['resolved', 'unavailable'], true)
            || $input['location_period'] !== ($location === 'verified' ? $period : null)
            || $input['standard_period'] !== ($standard === 'resolved' ? $period : null)) {
            throw $this->invalidContract();
        }

        $reportAmount = $input['reported_amount'];
        if ($report === 'available'
            ? ($input['recorded_report_count'] !== 1 || $reportAmount === null || ! preg_match('/\A[1-9][0-9]{0,11}\.[0-9]{2}\z/', $reportAmount))
            : $reportAmount !== null) {
            throw $this->invalidContract();
        }

        $this->validateBenchmark($input, $period);

        return $period;
    }

    private function validatedReportPeriod(array $input): string
    {
        $year = $input['period_year'] ?? null;
        $month = $input['period_month'] ?? null;
        $count = $input['recorded_report_count'] ?? null;
        $company = $input['company_id'] ?? null;
        $type = $input['wage_type'] ?? null;
        if (! is_int($year) || $year < 2020 || $year > 2035 || ! is_int($month) || $month < 1 || $month > 12
            || ! is_int($count) || $count < 1 || ! is_int($company) || $company < 1 || ! is_string($type) || $type === '') {
            throw $this->invalidContract();
        }

        return sprintf('%04d-%02d', $year, $month);
    }

    private function validateBenchmark(array $input, string $period): void
    {
        $benchmark = $input['minimum_wage_amount'];
        if ($input['standard_resolution_status'] === 'resolved') {
            $year = $input['period_year'];
            $month = $input['period_month'];
            $nextMonth = $month === 12 ? sprintf('%04d-01-01', $year + 1) : sprintf('%04d-%02d-01', $year, $month + 1);
            $from = $input['standard_effective_from'];
            $until = $input['standard_effective_until'];
            if ($input['location_resolution_status'] !== 'verified' || $input['verification_status'] !== 'verified' || $input['standard_wage_type'] !== $input['wage_type']
                || ! $this->isCalendarDate($from) || ! $this->isCalendarDate($until) || $from > $period.'-01' || $until < $nextMonth
                || $benchmark === null || ! preg_match('/\A(?:0|[1-9][0-9]{0,12})\.[0-9]{2}\z/', $benchmark) || $benchmark === '0.00') {
                throw $this->invalidContract();
            }
        } elseif (array_filter([
            $benchmark, $input['standard_currency'], $input['standard_wage_type'], $input['amount_basis'],
            $input['verification_status'], $input['standard_effective_from'], $input['standard_effective_until'],
        ], static fn ($value) => $value !== null) !== []) {
            throw $this->invalidContract();
        }
    }

    private function isCalendarDate(?string $date): bool
    {
        return $date !== null && preg_match('/\A([0-9]{4})-([0-9]{2})-([0-9]{2})\z/', $date, $parts)
            && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]);
    }

    private function upstreamReasons(array $input): array
    {
        $reasons = $input['reason_codes'] ?? null;
        $domains = [self::REPORT_REASONS, self::LOCATION_REASONS, self::STANDARD_REASONS];
        $allowed = array_merge(...$domains);
        if (! is_array($reasons) || ! array_is_list($reasons)
            || array_filter($reasons, static fn ($reason) => ! in_array($reason, $allowed, true)) !== []) {
            throw $this->invalidContract();
        }

        [$report, $location, $standard] = array_map(
            static fn (array $domain) => array_values(array_intersect($domain, $reasons)),
            $domains,
        );
        $hasLocation = $input['location_resolution_status'] === 'verified';
        if (($report === []) !== ($input['report_data_status'] === 'available')
            || ($location === []) !== $hasLocation
            || ($standard !== []) !== ($hasLocation && $input['standard_resolution_status'] === 'unavailable')
            || (in_array('duplicate_worker_period', $report, true) && $input['recorded_report_count'] < 2)) {
            throw $this->invalidContract();
        }

        return [...$report, ...$location, ...$standard];
    }

    private function covers(array $approval, array $input, string $period): bool
    {
        $companies = $approval['company_ids'] ?? null;
        $types = $approval['wage_types'] ?? null;
        $from = $approval['period_from'] ?? null;
        $until = $approval['period_until'] ?? null;

        return ($approval['mode'] ?? null) === 'general_numeric'
            && ($approval['report_basis'] ?? null) === 'reported_paid_amount'
            && ($approval['benchmark_basis'] ?? null) === $input['amount_basis']
            && ($approval['currency'] ?? null) === $input['report_currency']
            && ($approval['can_view_derived'] ?? null) === true
            && is_array($types) && array_is_list($types) && in_array($input['wage_type'], $types, true)
            && is_array($companies) && array_is_list($companies) && in_array($input['company_id'], $companies, true)
            && is_string($from) && preg_match('/\A[0-9]{4}-(?:0[1-9]|1[0-2])\z/', $from)
            && is_string($until) && preg_match('/\A[0-9]{4}-(?:0[1-9]|1[0-2])\z/', $until)
            && $from <= $period && $period <= $until;
    }

    private function unavailable(array $reasons): array
    {
        return ['comparison_status' => 'unavailable', 'difference_amount' => null, 'reason_codes' => $reasons];
    }

    private function invalidContract(): LogicException
    {
        return new LogicException('Invalid salary comparison input contract.');
    }
}
