<?php

namespace Tests\Unit;

use App\Services\MinimumWageResolver;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\MinimumWageFixture as Fixture;

class MinimumWageResolverTest extends TestCase
{
    public function test_resolved_result_projects_only_benchmark_evidence_and_keeps_input_unchanged(): void
    {
        $location = Fixture::location();
        $candidate = Fixture::candidate(['id' => 4, 'supersedes_id' => 3]);
        $before = $candidate->getAttributes();
        $result = (new MinimumWageResolver)->resolve($location, 1, 2026, 'UMK', [$candidate]);

        $this->assertSame([
            'resolution_status' => 'resolved', 'reason_codes' => [], 'amount' => '1234.56',
            'effective_from' => '2026-01-01', 'effective_until' => '2027-01-01',
            'document_enacted_at' => '2025-12-31',
        ] + array_diff_key($before, array_flip([
            'id', 'supersedes_id', 'year', 'version', 'verified_by', 'verified_at',
        ])), $result);
        $this->assertSame($before, $candidate->getAttributes());
        $this->assertSame(Fixture::location(), $location);
    }

    #[DataProvider('rejectedLocations')]
    public function test_rejected_location_and_context(array $location, int $month, int $year, string $type, string $reason): void
    {
        $this->assertUnavailable($reason, (new MinimumWageResolver)->resolve(
            Fixture::location($location), $month, $year, $type, [Fixture::candidate()],
        ));
    }

    public static function rejectedLocations(): iterable
    {
        yield 'unavailable' => [['location_resolution_status' => 'unavailable'], 6, 2026, 'UMK', 'missing_work_location'];
        yield 'ambiguous' => [['location_resolution_status' => 'ambiguous'], 6, 2026, 'UMK', 'ambiguous_work_location'];
        yield 'candidate' => [['location_resolution_status' => 'candidate'], 6, 2026, 'UMK', 'unverified_location'];
        yield 'proxy' => [['location_resolution_status' => 'proxy'], 6, 2026, 'UMK', 'unverified_location'];
        yield 'missing key' => [['region_key' => null], 6, 2026, 'UMK', 'unverified_location'];
        yield 'missing edition' => [['region_code_edition' => null], 6, 2026, 'UMK', 'unverified_location'];
        yield 'inconsistent province' => [['province_code' => 'TEST-02'], 6, 2026, 'UMK', 'unverified_location'];
        yield 'inconsistent type' => [['administrative_region_type' => 'regency'], 6, 2026, 'UMK', 'unverified_location'];
        yield 'ineligible source' => [['location_source' => 'job_posting'], 6, 2026, 'UMK', 'unverified_location'];
        yield 'missing evidence' => [['location_evidence_reference' => ''], 6, 2026, 'UMK', 'unverified_location'];
        yield 'historical evidence gap' => [['location_effective_from' => '2026-06-03'], 6, 2026, 'UMK', 'unverified_location'];
        yield 'evidence ends early' => [['location_effective_until' => '2026-06-30'], 6, 2026, 'UMK', 'unverified_location'];
        yield 'invalid month' => [[], 13, 2026, 'UMK', 'invalid_report_period'];
        yield 'invalid year' => [[], 1, 2036, 'UMK', 'invalid_report_period'];
        yield 'UMSP' => [[], 6, 2026, 'UMSP', 'unsupported_wage_type'];
        yield 'UMSK' => [[], 6, 2026, 'UMSK', 'unsupported_wage_type'];
    }

    #[DataProvider('rejectedRows')]
    public function test_rejected_candidate(array $row, string $reason): void
    {
        $this->assertUnavailable($reason, (new MinimumWageResolver)->resolve(
            Fixture::location(), 6, 2026, 'UMK', [Fixture::candidate($row)],
        ));
    }

    public static function rejectedRows(): iterable
    {
        foreach ([
            'different edition' => ['region_code_edition' => 'another-edition'],
            'wrong city' => ['city_code' => 'TEST-002'],
            'wrong province' => ['province_code' => 'TEST-02'],
            'wrong region type' => ['administrative_region_type' => 'regency'],
            'zero amount' => ['amount' => '0.00'],
            'negative amount' => ['amount' => '-5.00'],
            'null amount' => ['amount' => null],
            'empty amount' => ['amount' => ''],
            'malformed amount' => ['amount' => '1,234'],
            'precision overflow' => ['amount' => '10000000000000.00'],
            'scale overflow' => ['amount' => '100.009'],
            'scientific' => ['amount' => '1e3'],
            'float input' => ['amount' => 100.01],
            'NaN' => ['amount' => NAN],
            'infinity' => ['amount' => INF],
            'currency' => ['currency' => 'USD'],
            'basis' => ['amount_basis' => 'hourly'],
            'invalid reference' => ['verification_status' => 'invalid'],
            'open interval' => ['effective_until' => null],
            'reversed dates' => ['effective_until' => '2025-01-01'],
            'invalid calendar date' => ['effective_from' => '2026-02-30'],
            'cross year' => ['effective_until' => '2027-02-01'],
        ] as $label => $row) {
            yield $label => [$row, 'invalid_minimum_wage'];
        }

        foreach ([
            'unverified' => ['verification_status' => 'unverified'],
            'invalid timestamp' => ['verified_at' => '2026-02-30 08:00:00'],
            'invalid enactment date' => ['document_enacted_at' => '2025-02-29'],
            'unsafe URL' => ['source_url' => 'http://benchmark.invalid/test'],
        ] as $label => $row) {
            yield $label => [$row, 'unverified_minimum_wage'];
        }

        foreach (['source_document_number', 'source_document_title', 'source_locator', 'source_issuer', 'source_url', 'verified_at', 'verified_by'] as $field) {
            yield 'missing '.$field => [[$field => null], 'unverified_minimum_wage'];
        }

        yield 'invalid amount before missing provenance and partial coverage' => [[
            'amount' => '0', 'verified_by' => null, 'effective_from' => '2026-06-15',
        ], 'invalid_minimum_wage'];
        yield 'missing provenance before partial coverage' => [[
            'verified_by' => null, 'effective_from' => '2026-06-15',
        ], 'unverified_minimum_wage'];
        yield 'starts during month' => [['effective_from' => '2026-06-15'], 'minimum_wage_period_change'];
        yield 'ends during month' => [['effective_until' => '2026-06-30'], 'minimum_wage_period_change'];
        yield 'previous year' => [['year' => 2025, 'effective_from' => '2025-01-01', 'effective_until' => '2026-01-01'], 'minimum_wage_not_found'];
        yield 'following year' => [['year' => 2027, 'effective_from' => '2027-01-01', 'effective_until' => '2028-01-01'], 'minimum_wage_not_found'];
    }

    public function test_ump_is_explicit_and_neither_type_falls_back_to_the_other(): void
    {
        $resolver = new MinimumWageResolver;
        $ump = Fixture::candidate(Fixture::province());
        $umk = Fixture::candidate();
        $location = Fixture::location();

        $result = $resolver->resolve($location, 6, 2026, 'UMP', [$umk, $ump]);
        $this->assertSame('resolved', $result['resolution_status']);
        $this->assertSame('UMP', $result['wage_type']);
        $this->assertSame('province:TEST-01', $result['region_key']);
        $this->assertNull($result['city_code']);
        $this->assertUnavailable('minimum_wage_not_found', $resolver->resolve($location, 6, 2026, 'UMK', [$ump]));
        $this->assertUnavailable('minimum_wage_not_found', $resolver->resolve($location, 6, 2026, 'UMP', [$umk]));
        $this->assertUnavailable('minimum_wage_not_found', $resolver->resolve($location, 6, 2026, 'UMK', []));
        $this->assertUnavailable('missing_work_location', $resolver->resolve(
            Fixture::location(Fixture::province()), 6, 2026, 'UMK', [$umk],
        ));
    }

    public function test_only_the_effective_version_and_year_is_selected_at_boundaries(): void
    {
        $junior = Fixture::candidate(['id' => 90, 'effective_until' => '2026-07-01']);
        $successor = Fixture::candidate([
            'id' => 1, 'version' => 2, 'supersedes_id' => 90, 'effective_from' => '2026-07-01', 'amount' => '1235',
        ]);
        $nextYear = Fixture::candidate([
            'year' => 2027, 'effective_from' => '2027-01-01', 'effective_until' => '2028-01-01', 'amount' => '1236.9',
        ]);
        $rows = [$successor, $nextYear, $junior];
        $resolver = new MinimumWageResolver;

        $this->assertSame('1234.56', $resolver->resolve(Fixture::location(), 6, 2026, 'UMK', $rows)['amount']);
        $this->assertSame('1235.00', $resolver->resolve(Fixture::location(), 7, 2026, 'UMK', $rows)['amount']);
        $this->assertSame('1235.00', $resolver->resolve(Fixture::location(), 12, 2026, 'UMK', $rows)['amount']);
        $this->assertSame('1236.90', $resolver->resolve(Fixture::location(), 1, 2027, 'UMK', $rows)['amount']);
    }

    public function test_canonical_identity_preserves_leading_zeroes_and_amount_precision(): void
    {
        $region = ['region_key' => 'regency:00-TEST:001-TEST', 'province_code' => '00-TEST',
            'city_code' => '001-TEST', 'administrative_region_type' => 'regency'];
        $result = (new MinimumWageResolver)->resolve(Fixture::location($region), 6, 2026, 'UMK', [
            Fixture::candidate($region + ['amount' => '9999999999999.99']),
        ]);

        $this->assertSame('regency:00-TEST:001-TEST', $result['region_key']);
        $this->assertSame('9999999999999.99', $result['amount']);
    }

    #[DataProvider('conflicts')]
    public function test_conflict_result_is_independent_of_candidate_order(array $first, array $second, string $reason): void
    {
        $resolver = new MinimumWageResolver;
        $rows = [Fixture::candidate($first), Fixture::candidate($second)];
        $this->assertUnavailable($reason, $resolver->resolve(Fixture::location(), 6, 2026, 'UMK', $rows));
        $this->assertUnavailable($reason, $resolver->resolve(Fixture::location(), 6, 2026, 'UMK', array_reverse($rows)));
    }

    public static function conflicts(): iterable
    {
        yield 'identical' => [[], [], 'ambiguous_minimum_wage'];
        yield 'same amount different source' => [[], ['source_document_number' => 'ANOTHER-DOC'], 'ambiguous_minimum_wage'];
        yield 'conflicting larger id and version' => [
            ['id' => 1], ['id' => 99, 'version' => 99, 'supersedes_id' => 1, 'amount' => '1235.67'], 'ambiguous_minimum_wage',
        ];
        yield 'overlap' => [[], ['effective_from' => '2026-06-15'], 'ambiguous_minimum_wage'];
        yield 'unverified conflict' => [[], ['verification_status' => 'unverified', 'amount' => '1235.67'], 'ambiguous_minimum_wage'];
        yield 'midmonth change' => [
            ['effective_until' => '2026-06-15'], ['effective_from' => '2026-06-15'], 'minimum_wage_period_change',
        ];
        yield 'disjoint rows with a gap before checking amounts' => [
            ['effective_until' => '2026-06-10', 'amount' => '0'], ['effective_from' => '2026-06-20'], 'minimum_wage_period_change',
        ];
        yield 'invalid date alongside full candidate' => [[], ['effective_from' => '2026-06-31'], 'invalid_minimum_wage'];
        yield 'cross-year incorrect metadata' => [[], ['year' => 2025], 'invalid_minimum_wage'];
        yield 'cross-year invalid dates' => [
            [], ['year' => 2025, 'effective_from' => '2025-02-30', 'effective_until' => '2026-01-01'], 'invalid_minimum_wage',
        ];
        yield 'cross-year open end' => [
            [], ['year' => 2025, 'effective_from' => '2025-01-01', 'effective_until' => null], 'invalid_minimum_wage',
        ];
    }

    private function assertUnavailable(string $reason, array $result): void
    {
        $this->assertSame(['resolution_status' => 'unavailable', 'reason_codes' => [$reason], 'amount' => null], $result);
    }
}
