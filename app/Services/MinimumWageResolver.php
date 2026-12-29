<?php

namespace App\Services;

use App\Models\MinimumWageBenchmark;
use DateTimeImmutable;
use Illuminate\Database\Eloquent\Builder;

class MinimumWageResolver
{
    public const LOCATION_SOURCE = 'verified_employment_record';

    public const AMOUNT_BASIS = 'monthly_general_benchmark';

    /**
     * Candidate feed for one type and canonical key. The report year remains in
     * the signature for callers, but must not filter out cross-year conflicts.
     *
     * @return Builder<MinimumWageBenchmark>
     */
    public function candidates(string $wageType, string $regionKey, int $year): Builder
    {
        return $this->candidatesForRegions($wageType, [$regionKey]);
    }

    /** @return Builder<MinimumWageBenchmark> */
    public function candidatesForRegions(string $wageType, array $regionKeys): Builder
    {
        return MinimumWageBenchmark::query()->where('wage_type', $wageType)->whereIn('region_key', $regionKeys);
    }

    /**
     * @param  array<string, mixed>  $location  Internally attested location and its evidence period.
     * @param  iterable<MinimumWageBenchmark>  $candidates  All rows for the requested type and identity across years.
     * @return array<string, mixed>
     */
    public function resolve(array $location, int $month, int $year, string $wageType, iterable $candidates): array
    {
        $lookup = $this->lookup($location, $month, $year, $wageType);
        if (isset($lookup['reason'])) {
            return $this->unavailable($lookup['reason']);
        }

        return $this->evaluate($location, $year, $wageType, $lookup, $candidates);
    }

    /** @return array{reason: string}|array{key: string, month_start: string, month_end: string} */
    public function lookup(array $location, int $month, int $year, string $wageType): array
    {
        $status = $location['location_resolution_status'] ?? 'unavailable';
        if ($status !== 'verified') {
            return ['reason' => match ($status) {
                'unavailable' => 'missing_work_location',
                'ambiguous' => 'ambiguous_work_location',
                default => 'unverified_location',
            }];
        }

        if (($location['location_source'] ?? null) !== self::LOCATION_SOURCE
            || ! $this->hasText($location['location_evidence_reference'] ?? null)) {
            return ['reason' => 'unverified_location'];
        }

        $locationKey = $this->regionKey($location);
        if ($locationKey === null || ($location['region_key'] ?? null) !== $locationKey
            || ! $this->hasText($location['region_code_edition'] ?? null)) {
            return ['reason' => 'unverified_location'];
        }

        if ($month < 1 || $month > 12 || $year < 2020 || $year > 2035) {
            return ['reason' => 'invalid_report_period'];
        }

        $monthStart = sprintf('%04d-%02d-01', $year, $month);
        $monthEnd = (new DateTimeImmutable($monthStart))->modify('+1 month')->format('Y-m-d');
        $locationFrom = $this->date($location['location_effective_from'] ?? null);
        $locationUntil = $this->date($location['location_effective_until'] ?? null);
        if ($locationFrom === null || $locationUntil === null
            || $locationFrom > $monthStart || $locationUntil < $monthEnd) {
            return ['reason' => 'unverified_location'];
        }

        if (! in_array($wageType, ['UMP', 'UMK'], true)) {
            return ['reason' => 'unsupported_wage_type'];
        }

        if ($wageType === 'UMK' && $location['administrative_region_type'] === 'province') {
            return ['reason' => 'missing_work_location'];
        }

        return [
            'key' => $wageType === 'UMP' ? 'province:'.$location['province_code'] : $locationKey,
            'month_start' => $monthStart,
            'month_end' => $monthEnd,
        ];
    }

    private function evaluate(array $location, int $year, string $wageType, array $lookup, iterable $candidates): array
    {
        ['key' => $key, 'month_start' => $monthStart, 'month_end' => $monthEnd] = $lookup;
        $relevant = [];
        foreach ($candidates as $candidate) {
            $row = $candidate->getAttributes();
            if (($row['wage_type'] ?? null) !== $wageType || ($row['region_key'] ?? null) !== $key) {
                continue;
            }

            $period = $this->effectivePeriod($row);
            if ($period === null) {
                return $this->unavailable('invalid_minimum_wage');
            }

            [$from, $until, $declaredYear] = $period;
            if ($from < $monthEnd && $until > $monthStart) {
                if ($declaredYear !== $year) {
                    return $this->unavailable('invalid_minimum_wage');
                }
                $relevant[] = [$candidate, $row, $from, $until];
            }
        }

        if ($relevant === []) {
            return $this->unavailable('minimum_wage_not_found');
        }

        if (count($relevant) > 1) {
            return $this->unavailable($this->conflictReason($relevant, $monthStart));
        }

        return $this->resolveCandidate($relevant[0], $location, $lookup);
    }

    /** @param array{MinimumWageBenchmark, array, string, string} $entry */
    private function resolveCandidate(array $entry, array $location, array $lookup): array
    {
        [$candidate, $row, $from, $until] = $entry;
        $amount = $this->amount($row['amount'] ?? null, $candidate->exists);
        if ($this->regionKey($row) !== $lookup['key']
            || $row['province_code'] !== $location['province_code']
            || ($row['region_code_edition'] ?? null) !== $location['region_code_edition']
            || ! $this->hasText($row['province_name'] ?? null)
            || ($row['wage_type'] === 'UMP' ? ($row['city_name'] ?? null) !== null : ! $this->hasText($row['city_name'] ?? null))
            || ! filter_var($row['version'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
            || $amount === null || ($row['currency'] ?? null) !== 'IDR'
            || ($row['amount_basis'] ?? null) !== self::AMOUNT_BASIS
            || ($row['verification_status'] ?? null) === 'invalid') {
            return $this->unavailable('invalid_minimum_wage');
        }

        if (! $this->hasProvenance($row)) {
            return $this->unavailable('unverified_minimum_wage');
        }

        if ($from > $lookup['month_start'] || $until < $lookup['month_end']) {
            return $this->unavailable('minimum_wage_period_change');
        }

        return [
            'resolution_status' => 'resolved',
            'reason_codes' => [],
            'amount' => $amount,
            'effective_from' => $from,
            'effective_until' => $until,
            'document_enacted_at' => $this->date($row['document_enacted_at']),
        ] + array_intersect_key($row, array_flip([
            'wage_type', 'region_key', 'region_code_edition', 'province_code', 'province_name',
            'city_code', 'city_name', 'administrative_region_type', 'currency', 'amount_basis',
            'source_document_number', 'source_document_title', 'source_issuer', 'source_url',
            'source_locator', 'verification_status',
        ])) + ['city_code' => null, 'city_name' => null];
    }

    /** @param list<array{MinimumWageBenchmark, array, string, string}> $relevant */
    private function conflictReason(array $relevant, string $monthStart): string
    {
        // A gap or boundary inside the month is a period problem. Two rows active
        // on the same day are ambiguous even when one has not been verified.
        usort($relevant, static fn (array $left, array $right): int => $left[2] <=> $right[2]);
        $previousEnd = $monthStart;
        foreach ($relevant as [, , $from, $until]) {
            if ($previousEnd > max($from, $monthStart)) {
                return 'ambiguous_minimum_wage';
            }
            $previousEnd = $until;
        }

        return 'minimum_wage_period_change';
    }

    /** @return array{string, string, int}|null */
    private function effectivePeriod(array $row): ?array
    {
        $from = $this->date($row['effective_from'] ?? null);
        $until = $this->date($row['effective_until'] ?? null);
        $declaredYear = $row['year'] ?? null;
        if (is_string($declaredYear) && preg_match('/\A[0-9]{4}\z/', $declaredYear)) {
            $declaredYear = (int) $declaredYear;
        }
        if (! is_int($declaredYear) || $declaredYear < 1 || $declaredYear > 9999
            || $from === null || $until === null || $from >= $until
            || (int) substr($from, 0, 4) !== $declaredYear
            || ((int) substr($until, 0, 4) !== $declaredYear && $until !== sprintf('%04d-01-01', $declaredYear + 1))) {
            return null;
        }

        return [$from, $until, $declaredYear];
    }

    private function unavailable(string $reason): array
    {
        return ['resolution_status' => 'unavailable', 'reason_codes' => [$reason], 'amount' => null];
    }

    private function regionKey(array $region): ?string
    {
        $province = $region['province_code'] ?? null;
        $city = $region['city_code'] ?? null;
        if (! is_string($province) || ! preg_match('/\A[A-Z0-9.\-]{1,32}\z/', $province)) {
            return null;
        }

        $type = $region['administrative_region_type'] ?? null;
        if ($type === 'province') {
            return $city === null ? "province:{$province}" : null;
        }

        if (! in_array($type, ['city', 'regency'], true)
            || ! is_string($city) || ! preg_match('/\A[A-Z0-9.\-]{1,32}\z/', $city)) {
            return null;
        }

        return "{$type}:{$province}:{$city}";
    }

    private function date(mixed $value): ?string
    {
        // Eloquent may store a date as midnight in SQLite.
        if (! is_string($value) || ! preg_match('/\A(\d{4})-(\d{2})-(\d{2})(?: 00:00:00)?\z/', $value, $parts)
            || ! checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
            return null;
        }

        return substr($value, 0, 10);
    }

    private function amount(mixed $value, bool $persisted): ?string
    {
        if (is_float($value) && $persisted) {
            // SQLite PDO exposes REAL as float. Read its representation without
            // rounding it to the business scale before validation.
            if (ini_get('serialize_precision') !== '-1') {
                return null;
            }
            $value = json_encode($value);
        } elseif (is_int($value)) {
            $value = (string) $value;
        }

        if (! is_string($value) || ! preg_match('/\A(0|[1-9][0-9]{0,12})(?:\.([0-9]{1,2}))?\z/', $value, $parts)) {
            return null;
        }

        $amount = $parts[1].'.'.str_pad($parts[2] ?? '', 2, '0');

        return $amount === '0.00' ? null : $amount;
    }

    private function hasProvenance(array $row): bool
    {
        foreach (['source_document_number', 'source_document_title', 'source_issuer', 'source_locator', 'verified_by'] as $field) {
            if (! $this->hasText($row[$field] ?? null)) {
                return false;
            }
        }

        $url = $row['source_url'] ?? null;
        $verifiedAt = $row['verified_at'] ?? null;

        return ($row['verification_status'] ?? null) === 'verified'
            && $this->date($row['document_enacted_at'] ?? null) !== null
            && is_string($url) && filter_var($url, FILTER_VALIDATE_URL) !== false
            && parse_url($url, PHP_URL_SCHEME) === 'https'
            && parse_url($url, PHP_URL_USER) === null && parse_url($url, PHP_URL_PASS) === null
            && is_string($verifiedAt) && preg_match('/\A(\d{4}-\d{2}-\d{2}) (?:[01]\d|2[0-3]):[0-5]\d:[0-5]\d\z/', $verifiedAt, $timestamp)
            && $this->date($timestamp[1]) !== null;
    }

    private function hasText(mixed $value): bool
    {
        return is_string($value) && trim($value) !== '';
    }
}
