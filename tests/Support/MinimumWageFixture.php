<?php

namespace Tests\Support;

use App\Models\MinimumWageBenchmark;
use App\Services\MinimumWageResolver;

final class MinimumWageFixture
{
    public const KEY = 'city:TEST-01:TEST-001';

    public static function location(array $overrides = []): array
    {
        return $overrides + [
            'location_resolution_status' => 'verified',
            'location_source' => MinimumWageResolver::LOCATION_SOURCE,
            'location_evidence_reference' => 'TEST-EMPLOYMENT',
            'location_effective_from' => '2025-01-01',
            'location_effective_until' => '2028-01-01',
            'region_key' => self::KEY,
            'region_code_edition' => 'synthetic-testing',
            'province_code' => 'TEST-01',
            'city_code' => 'TEST-001',
            'administrative_region_type' => 'city',
        ];
    }

    public static function province(): array
    {
        return [
            'wage_type' => 'UMP',
            'region_key' => 'province:TEST-01',
            'city_code' => null,
            'city_name' => null,
            'administrative_region_type' => 'province',
        ];
    }

    public static function row(array $overrides = []): array
    {
        return $overrides + [
            'wage_type' => 'UMK',
            'region_key' => self::KEY,
            'region_code_edition' => 'synthetic-testing',
            'province_code' => 'TEST-01',
            'province_name' => 'Synthetic Province',
            'city_code' => 'TEST-001',
            'city_name' => 'Synthetic City',
            'administrative_region_type' => 'city',
            'year' => 2026,
            'amount' => '1234.56',
            'currency' => 'IDR',
            'amount_basis' => MinimumWageResolver::AMOUNT_BASIS,
            'effective_from' => '2026-01-01',
            'effective_until' => '2027-01-01',
            'source_document_number' => 'TEST-REFERENCE',
            'source_document_title' => 'Synthetic benchmark fixture',
            'source_issuer' => 'Synthetic test fixture',
            'source_url' => 'https://benchmark.invalid/test-fixture',
            'source_locator' => 'Synthetic appendix A',
            'document_enacted_at' => '2025-12-31',
            'verification_status' => 'verified',
            'verified_at' => '2026-01-01 08:00:00',
            'verified_by' => 'fixture:reviewer',
            'version' => 1,
        ];
    }

    public static function candidate(array $overrides = []): MinimumWageBenchmark
    {
        return (new MinimumWageBenchmark)->setRawAttributes(self::row($overrides));
    }
}
