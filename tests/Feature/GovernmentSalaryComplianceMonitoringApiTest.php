<?php

namespace Tests\Feature;

use App\Models\CompanyProfile;
use App\Models\HiredWorker;
use App\Models\JobApplication;
use App\Models\JobPosting;
use App\Models\JobseekerProfile;
use App\Models\User;
use App\Services\MinimumWageResolver;
use App\Services\SalaryComplianceAccessPolicy;
use App\Services\SalaryComplianceComparisonContextPolicy;
use App\Services\SalaryComplianceLocationProvider;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\MinimumWageFixture as Fixture;
use Tests\TestCase;

class GovernmentSalaryComplianceMonitoringApiTest extends TestCase
{
    private const CONNECTION = 'salary_compliance_api_testing';

    private const URL = '/pemerintah/api/monitoring-kesesuaian-gaji';

    protected function setUp(): void
    {
        parent::setUp();
        if (! $this->app->environment('testing') || $this->app->configurationIsCached()) {
            throw new \RuntimeException('Salary compliance testing requires uncached testing configuration.');
        }

        config([
            'database.default' => self::CONNECTION,
            'database.connections.'.self::CONNECTION => [
                'driver' => 'sqlite', 'database' => ':memory:', 'foreign_key_constraints' => true,
            ],
            'session.driver' => 'array',
            'cache.default' => 'array',
            'salary_compliance_monitoring.enabled' => false,
        ]);

        $connection = DB::connection();
        $this->assertSame('sqlite', $connection->getDriverName());
        $this->assertSame(':memory:', $connection->getDatabaseName());
        $this->assertEmpty($connection->getConfig('url'));
        $this->assertSame(1, (int) DB::selectOne('PRAGMA foreign_keys')->foreign_keys);
        $this->beforeApplicationDestroyed(fn () => DB::purge(self::CONNECTION));

        foreach ([
            '0001_01_01_000000_create_users_table.php',
            '2026_11_06_073058_create_sikerja_table.php',
            '2026_12_02_000001_create_minimum_wage_benchmarks_table.php',
        ] as $file) {
            (require database_path('migrations/'.$file))->up();
        }
    }

    public function test_route_is_read_only_and_guest_gets_json_without_accept_header(): void
    {
        $route = app('router')->getRoutes()->getByName('government.salary-compliance-monitoring.api.index');
        $this->assertSame(ltrim(self::URL, '/'), $route->uri());
        $this->assertSame(['GET', 'HEAD'], $route->methods());
        $this->assertSame(['web', 'auth', 'can:access-government'], $route->gatherMiddleware());

        $this->startQueries();
        $this->assertError($this->get(self::URL), 401, 'Autentikasi diperlukan.');
        $this->assertError($this->post(self::URL), 405, 'Metode permintaan tidak diizinkan.');
        $this->assertSame([], $this->domainQueries());
    }

    #[DataProvider('forbiddenActors')]
    public function test_existing_gate_precedes_activation(string $role, bool $active): void
    {
        $this->actingAs(User::factory()->make(['role' => $role, 'is_active' => $active]));
        $this->startQueries();
        $this->assertError($this->getJson(self::URL.'?period_month=13'), 403, 'Akses monitoring kesesuaian gaji ditolak.');
        $this->assertSame([], $this->domainQueries());
    }

    public static function forbiddenActors(): iterable
    {
        yield ['perusahaan', true];
        yield ['pencari_kerja', true];
        yield ['pemerintah', false];
    }

    public function test_activation_default_access_and_scope_precede_validation_and_query(): void
    {
        $this->admin();
        $this->startQueries();
        $this->assertError($this->get(self::URL.'?enabled=1&per_page=xyz'), 503, 'Layanan monitoring kesesuaian gaji belum tersedia.');
        config(['salary_compliance_monitoring.enabled' => true]);
        $this->assertError($this->get(self::URL.'?capability=1&company_ids[]=1'), 403, 'Akses monitoring kesesuaian gaji ditolak.');

        foreach ([[], ['company_ids' => []], ['company_ids' => ['1']], ['company_ids' => [0]]] as $grant) {
            $this->grant($grant);
            $this->assertError($this->get(self::URL.'?period_month=0'), 403, 'Akses monitoring kesesuaian gaji ditolak.');
        }
        $this->grant(['company_ids' => [1], 'wage_type' => 'UMSP', 'report_currency' => 'IDR']);
        $this->assertError($this->get(self::URL), 503, 'Layanan monitoring kesesuaian gaji belum tersedia.');
        $this->assertSame([], $this->domainQueries());
    }

    #[DataProvider('invalidFilters')]
    public function test_validation_rejects_malformed_or_unsupported_filters(string $query, string $field): void
    {
        $this->authorizeCompanies([1]);
        $this->startQueries();
        $response = $this->get(self::URL.'?'.$query)->assertUnprocessable()
            ->assertJsonPath('message', 'Parameter permintaan tidak valid.')->assertJsonValidationErrors([$field]);
        $this->assertPrivate($response);
        $this->assertSame([], $this->domainQueries());
        if ($field === 'filters') {
            $response->assertExactJson(['message' => 'Parameter permintaan tidak valid.',
                'errors' => ['filters' => ['Terdapat parameter yang tidak didukung.']]]);
        }
    }

    public static function invalidFilters(): iterable
    {
        yield ['q[]=abc', 'q'];
        yield ['q='.str_repeat('q', 256), 'q'];
        yield ['period_month=0', 'period_month'];
        yield ['period_month=13', 'period_month'];
        yield ['period_month=1.5', 'period_month'];
        yield ['period_year=2019', 'period_year'];
        yield ['period_year=2036', 'period_year'];
        yield ['page=0', 'page'];
        yield ['page=100001', 'page'];
        yield ['per_page=51', 'per_page'];
        yield ['per_page[]=1', 'per_page'];
        foreach (['province', 'city', 'wage_type', 'benchmark_type', 'comparison_status',
            'location_resolution_status', 'standard_resolution_status', 'population_scope', 'arbitrary'] as $key) {
            yield [$key.'=UMP', 'filters'];
        }
    }

    public function test_scope_search_and_worker_period_pagination_are_applied_in_sql(): void
    {
        $a = $this->company('Synthetic %_! Company');
        $b = $this->company('Synthetic %_! Company');
        $out = $this->company('Private company outside scope');
        $first = $this->worker($a, ['employment_status' => HiredWorker::STATUS_SELESAI]);
        $second = $this->worker($a);
        $other = $this->worker($b);
        $this->report($first, '100.00');
        $this->report($first, '200.00', ['period_month' => 5]);
        $this->report($second, '300.00');
        $this->report($other, '400.00');
        $this->report($this->worker($out), '9876.54');
        $this->authorizeCompanies([$a->id, $b->id]);

        $page = $this->get(self::URL.'?'.http_build_query(['q' => '  %_!  ', 'per_page' => 2]))->assertOk()
            ->assertJsonPath('meta.total', 4)->assertJsonPath('meta.filters.q', '%_!')
            ->assertJsonPath('data.0.reported_amount', '100.00')->assertJsonPath('data.1.reported_amount', '300.00');
        parse_str(parse_url($page->json('links.next'), PHP_URL_QUERY), $next);
        $this->assertEquals(['q' => '%_!', 'per_page' => 2, 'page' => 2], $next);
        $this->get($page->json('links.next'))->assertOk()->assertJsonPath('data.0.reported_amount', '400.00')
            ->assertJsonPath('data.1.reported_amount', '200.00');
        $this->get(self::URL.'?page=3&per_page=2')->assertOk()->assertJsonCount(0, 'data')->assertJsonPath('meta.total', 4);
        $this->get(self::URL.'?q=Private')->assertOk()->assertJsonCount(0, 'data')->assertJsonPath('meta.total', 0);
        $this->get(self::URL.'?'.http_build_query(['q' => "' OR 1=1 --"]))->assertOk()->assertJsonPath('meta.total', 0);
        $this->get(self::URL.'?period_month=5')->assertOk()->assertJsonPath('meta.total', 1);
        $this->get(self::URL.'?period_year=2026')->assertOk()->assertJsonPath('meta.total', 4)->assertDontSee('9876.54');

        $this->grant(['company_ids' => [$a->id], 'wage_type' => 'UMK', 'report_currency' => 'IDR']);
        $this->get(self::URL.'?per_page=2')->assertOk()->assertJsonPath('meta.total', 3)
            ->assertJsonMissing(['reported_amount' => '400.00']);
    }

    public function test_mismatch_and_orphans_do_not_build_groups_and_block_only_the_exact_tuple(): void
    {
        $owner = $this->company('Synthetic Company');
        $outsider = $this->company('Out-of-scope sentinel');
        $first = $this->worker($owner);
        $second = $this->worker($owner);
        $this->report($first, '100.00');
        $this->report($second, '200.00');
        $this->report($first, '7654.32', ['company_profile_id' => $outsider->id]);
        $this->report($second, '7654.32', ['company_profile_id' => $outsider->id, 'period_year' => 2025]);
        $this->report($second, '7654.32', ['company_profile_id' => $outsider->id, 'period_month' => 5]);
        $this->report($this->worker($owner), '7654.32', ['period_month' => 13]);
        Schema::withoutForeignKeyConstraints(function () use ($owner, $first): void {
            $this->report($first, '7654.32', ['company_profile_id' => 999999, 'period_month' => 4]);
            $this->report($first, '7654.32', ['hired_worker_id' => 999999, 'company_profile_id' => $owner->id]);
        });
        $this->assertSame(1, (int) DB::selectOne('PRAGMA foreign_keys')->foreign_keys);

        $this->authorizeCompanies([$owner->id]);
        $response = $this->get(self::URL)->assertOk()->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.reported_amount', null)->assertJsonPath('data.0.recorded_report_count', 1)
            ->assertJsonPath('data.0.reason_codes', ['report_attribution_unavailable', 'missing_work_location'])
            ->assertJsonPath('data.1.reported_amount', '200.00');
        $response->assertDontSee('Out-of-scope sentinel')->assertDontSee('7654.32')->assertDontSee('999999');
    }

    public function test_duplicate_groups_do_not_supply_nominal_or_fetch_member_amounts(): void
    {
        $owner = $this->company('Synthetic Company');
        $worker = $this->worker($owner);
        $this->report($worker, '100.00');
        $this->report($worker, '100.00');
        $this->report($worker, '999.00', ['period_month' => 5]);
        $this->report($worker, '800.00', ['period_month' => 5]);
        $this->report($worker, '777.00', ['period_month' => 4]);
        $this->report($worker, 'malformed', ['period_month' => 4]);
        for ($index = 0; $index < 100; $index++) {
            $this->report($worker, '100.00', ['period_month' => 4]);
        }
        $this->authorizeCompanies([$owner->id]);
        $this->startQueries();

        $response = $this->get(self::URL)->assertOk()->assertJsonPath('meta.total', 3);
        foreach ([2, 2, 102] as $index => $count) {
            $response->assertJsonPath("data.$index.recorded_report_count", $count)
                ->assertJsonPath("data.$index.reported_amount", null)
                ->assertJsonPath("data.$index.comparison_status", 'unavailable')
                ->assertJsonPath("data.$index.difference_amount", null)
                ->assertJsonPath("data.$index.reason_codes", ['duplicate_worker_period', 'missing_work_location']);
        }
        $this->assertStringNotContainsString('reported_amount', implode(' ', $this->domainQueries()));
    }

    #[DataProvider('invalidAmounts')]
    public function test_raw_amount_validation_keeps_the_group_and_has_no_fallback(string $amount, string $reason): void
    {
        $owner = $this->company();
        $this->report($this->worker($owner), $amount);
        $this->authorizeCompanies([$owner->id]);

        $this->get(self::URL)->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.reported_amount', null)
            ->assertJsonPath('data.0.reason_codes', [$reason, 'missing_work_location'])->assertDontSee('76543.21');
    }

    public static function invalidAmounts(): iterable
    {
        yield ['', 'missing_reported_amount'];
        yield ['0', 'invalid_reported_amount'];
        yield ['-1.23', 'invalid_reported_amount'];
        yield ['0.99', 'invalid_reported_amount'];
        yield ['100.123', 'invalid_reported_amount'];
        yield ['1000000000000.00', 'invalid_reported_amount'];
        yield ['malformed', 'invalid_reported_amount'];
    }

    public function test_default_provider_does_not_use_company_or_job_posting_location(): void
    {
        $owner = $this->company('Synthetic Company');
        $owner->update(['city' => 'Synthetic City', 'province' => 'Synthetic Province']);
        $worker = $this->worker($owner);
        $application = JobApplication::factory()->create([
            'job_posting_id' => JobPosting::factory()->for($owner, 'company')->create(['location' => 'Synthetic City, Synthetic Province'])->id,
            'jobseeker_profile_id' => $worker->jobseeker_profile_id,
        ]);
        $worker->update(['job_application_id' => $application->id]);
        $this->report($worker, '2345.67');
        $this->benchmark();
        $this->authorizeCompanies([$owner->id]);
        $this->startQueries();

        $response = $this->get(self::URL)->assertOk();
        $this->assertSame($this->baseItem(), $response->json('data.0'));
        $response->assertDontSee('Synthetic City');
        $sql = implode(' ', $this->domainQueries());
        $this->assertStringNotContainsString('job_postings', $sql);
        $this->assertStringNotContainsString('job_applications', $sql);
    }

    #[DataProvider('unavailableLocations')]
    public function test_location_eligibility(array $contexts, string $status, string $reason): void
    {
        $company = $this->company();
        $worker = $this->worker($company);
        $this->report($worker, '100.00');
        $this->benchmark();
        $this->authorizeCompanies([$company->id]);
        $this->locations([$worker->id.':2026:6' => $contexts]);
        $this->startQueries();

        $this->get(self::URL)->assertOk()->assertJsonPath('data.0.location_resolution_status', $status)
            ->assertJsonPath('data.0.comparison_location', null)->assertJsonPath('data.0.minimum_wage_amount', null)
            ->assertJsonPath('data.0.reason_codes', [$reason]);
        $this->assertCount(0, $this->benchmarkQueries());
    }

    public static function unavailableLocations(): iterable
    {
        yield [[], 'unavailable', 'missing_work_location'];
        yield [[Fixture::location(['location_resolution_status' => 'ambiguous'])], 'ambiguous', 'ambiguous_work_location'];
        yield [[Fixture::location(['location_resolution_status' => 'candidate'])], 'candidate', 'unverified_location'];
        yield [[Fixture::location(['location_resolution_status' => 'proxy'])], 'proxy', 'unverified_location'];
        yield [[Fixture::location(['location_evidence_reference' => null])], 'unavailable', 'unverified_location'];
        yield [[Fixture::location(['location_effective_until' => '2026-06-30'])], 'unavailable', 'unverified_location'];
        yield [[Fixture::location(), Fixture::location(['location_evidence_reference' => 'OTHER'])], 'ambiguous', 'ambiguous_work_location'];
    }

    public function test_resolved_benchmark_returns_exact_allowlist_and_domain_is_read_only(): void
    {
        $company = $this->company('Synthetic Company');
        $worker = $this->worker($company);
        $this->report($worker, '2345.67');
        $this->benchmark();
        $this->authorizeCompanies([$company->id]);
        $this->locations([$worker->id.':2026:6' => [Fixture::location()]]);
        $before = $this->domainRows();

        $response = $this->get(self::URL, ['X-Comparison-Approval' => 'true'])->assertOk()->assertJsonPath('meta.total', 1)
            ->assertJsonPath('meta.population_basis', 'attributable_recorded_worker_periods')
            ->assertJsonPath('meta.benchmark_scope', 'general_numeric')
            ->assertJsonPath('meta.supported_wage_types', ['UMP', 'UMK'])
            ->assertJsonPath('meta.comparison_available', false)
            ->assertJsonPath('meta.comparison_evaluator_supported', true);
        $this->assertPrivate($response);
        $this->assertSame(array_replace($this->baseItem(), [
            'comparison_location' => [
                'region_key' => Fixture::KEY, 'region_code_edition' => 'synthetic-testing',
                'province_code' => 'TEST-01', 'city_code' => 'TEST-001', 'administrative_region_type' => 'city',
            ],
            'location_source' => 'verified_employment_record',
            'location_resolution_status' => 'verified',
            'minimum_wage_amount' => '1234.56',
            'standard_resolution_status' => 'resolved',
            'standard_effective_period' => ['from' => '2026-01-01', 'until' => '2027-01-01'],
            'standard_source_reference' => [
                'issuer' => 'Synthetic test fixture', 'document_number' => 'TEST-REFERENCE',
                'url' => 'https://benchmark.invalid/test-fixture', 'locator' => 'Synthetic appendix A',
            ],
            'reason_codes' => ['comparison_context_not_approved'],
        ]), $response->json('data.0'));
        $response->assertDontSee('TEST-EMPLOYMENT')->assertDontSee('fixture:reviewer')
            ->assertDontSee('private-proof-marker')->assertDontSee('private-confirmation-marker')->assertDontSee('76543.21');
        $this->assertSame($before, $this->domainRows());
    }

    #[DataProvider('benchmarkCases')]
    public function test_benchmark_selection_is_exact_and_conservative(string $type, array $rows, ?string $amount, array $reasons): void
    {
        $company = $this->company();
        $worker = $this->worker($company);
        $this->report($worker, '100.00');
        foreach ($rows as $row) {
            $this->benchmark($row);
        }
        $this->authorizeCompanies([$company->id], $type);
        $this->locations([$worker->id.':2026:6' => [Fixture::location()]]);

        $result = $this->get(self::URL)->assertOk()->assertJsonPath('data.0.wage_type', $type)
            ->assertJsonPath('data.0.comparison_status', 'unavailable')->assertJsonPath('data.0.difference_amount', null)
            ->assertJsonPath('data.0.minimum_wage_amount', $amount)->assertJsonPath('data.0.reason_codes', $reasons)
            ->assertJsonPath('data.0.standard_resolution_status', $amount === null ? 'unavailable' : 'resolved');
        if ($type === 'UMP') {
            $result->assertJsonPath('data.0.comparison_location.region_key', 'province:TEST-01')
                ->assertJsonPath('data.0.comparison_location.city_code', null);
        }
    }

    public static function benchmarkCases(): iterable
    {
        yield 'explicit UMP' => ['UMP', [Fixture::province(), []], '1234.56', ['comparison_context_not_approved']];
        yield 'different region' => ['UMK', [['region_key' => 'city:TEST-01:OTHER', 'city_code' => 'OTHER']], null, ['minimum_wage_not_found']];
        yield 'historical only' => ['UMK', [['year' => 2025, 'effective_from' => '2025-01-01', 'effective_until' => '2026-01-01']], null, ['minimum_wage_not_found']];
        yield 'future and current' => ['UMK', [[], ['year' => 2027, 'effective_from' => '2027-01-01', 'effective_until' => '2028-01-01']], '1234.56', ['comparison_context_not_approved']];
        yield 'cross-year metadata' => ['UMK', [[], ['year' => 2025, 'version' => 2]], null, ['invalid_minimum_wage']];
        yield 'invalid cross-year date' => ['UMK', [[], ['year' => 2025, 'effective_from' => '2025-02-30']], null, ['invalid_minimum_wage']];
        yield 'other edition' => ['UMK', [['region_code_edition' => 'unrelated-edition']], null, ['invalid_minimum_wage']];
        yield 'no UMP fallback' => ['UMK', [Fixture::province()], null, ['minimum_wage_not_found']];
        yield 'overlap' => ['UMK', [[], ['version' => 2]], null, ['ambiguous_minimum_wage']];
        yield 'unverified cross-version conflict' => ['UMK', [[], ['version' => 2, 'verification_status' => 'unverified']], null, ['ambiguous_minimum_wage']];
        yield 'unverified single' => ['UMK', [['verification_status' => 'unverified']], null, ['unverified_minimum_wage']];
        yield 'mid-month' => ['UMK', [['effective_until' => '2026-06-15'], ['effective_from' => '2026-06-15']], null, ['minimum_wage_period_change']];
        yield 'empty master' => ['UMK', [], null, ['minimum_wage_not_found']];
    }

    public function test_candidate_limit_accepts_5000_and_rejects_5001_without_partial_results(): void
    {
        $company = $this->company('CANDIDATE-OVERFLOW-COMPANY');
        $worker = $this->worker($company);
        $this->report($worker, '6543210.19');
        foreach (array_chunk(range(1, 5000), 40) as $versions) {
            DB::table('minimum_wage_benchmarks')->insert(array_map(
                fn (int $version) => Fixture::row(['version' => $version]), $versions,
            ));
        }
        $this->authorizeCompanies([$company->id]);
        $this->locations([$worker->id.':2026:6' => [Fixture::location()]]);

        $this->getJson(self::URL)->assertOk()->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.minimum_wage_amount', null)
            ->assertJsonPath('data.0.reason_codes', ['ambiguous_minimum_wage']);

        $this->benchmark(['version' => 5001]);
        $this->assertSame(5001, DB::table('minimum_wage_benchmarks')
            ->where('wage_type', 'UMK')->where('region_key', Fixture::KEY)->count());
        $this->startQueries();
        $this->assertError($this->getJson(self::URL), 503, 'Layanan monitoring kesesuaian gaji belum tersedia.')
            ->assertJsonMissingPath('data')->assertJsonMissingPath('meta')
            ->assertDontSee('6543210.19')->assertDontSee('CANDIDATE-OVERFLOW-COMPANY')
            ->assertDontSee('minimum_wage_amount')->assertDontSee('comparison_status');
        $this->assertCount(1, $this->benchmarkQueries());
        $this->assertStringContainsString('limit 5001', $this->benchmarkQueries()[0]);
    }

    public function test_schema_readiness_and_unexpected_database_failure_have_distinct_safe_errors_and_logs(): void
    {
        $this->authorizeCompanies([1]);
        Schema::drop('minimum_wage_benchmarks');
        $this->assertError($this->get(self::URL), 503, 'Layanan monitoring kesesuaian gaji belum tersedia.');

        (require database_path('migrations/2026_12_02_000001_create_minimum_wage_benchmarks_table.php'))->up();
        Schema::drop('salary_reports');
        config(['app.debug' => true]);
        Log::spy();
        $this->assertError($this->get(self::URL.'?q=PAYROLL-SENTINEL'), 500, 'Data monitoring kesesuaian gaji gagal dimuat.')
            ->assertDontSee('PAYROLL-SENTINEL')->assertDontSee('salary_reports')->assertDontSee('SQLSTATE');
        Log::shouldHaveReceived('error')->once();
        Log::shouldHaveReceived('error')->once()->with('salary_compliance_monitoring_failed', [
            'exception_type' => QueryException::class,
        ]);
    }

    public function test_unexpected_location_tuple_fails_the_whole_read(): void
    {
        $company = $this->company();
        $this->report($this->worker($company), '100.00');
        $this->authorizeCompanies([$company->id]);
        $this->locations(['unrequested:2026:6' => [Fixture::location()]]);

        $this->assertError($this->get(self::URL), 503, 'Layanan monitoring kesesuaian gaji belum tersedia.');
    }

    public function test_changed_report_count_between_page_and_batch_fails_the_whole_read(): void
    {
        $company = $this->company();
        $worker = $this->worker($company);
        $this->report($worker, '100.00');
        $this->authorizeCompanies([$company->id]);

        $changed = false;
        DB::listen(function (QueryExecuted $query) use (&$changed, $worker): void {
            if (! $changed && str_contains($query->sql, 'as "worker_periods" order by')) {
                $changed = true;
                $this->report($worker, '200.00');
            }
        });

        $this->assertError($this->get(self::URL), 503, 'Layanan monitoring kesesuaian gaji belum tersedia.');
        $this->assertTrue($changed);
        $this->assertSame(1, DB::table('salary_reports')->count());
    }

    #[DataProvider('approvalModes')]
    public function test_domain_query_count_is_constant_at_one_fifteen_and_fifty_groups(bool $approved): void
    {
        $owner = $this->company();
        $contexts = [];
        $this->benchmark();
        $other = ['region_key' => 'city:TEST-01:OTHER', 'city_code' => 'OTHER'];
        $this->benchmark($other + ['amount' => '2345.67']);
        $profile = JobseekerProfile::factory()->create();
        for ($index = 0; $index < 50; $index++) {
            $worker = $this->worker($owner, ['jobseeker_profile_id' => $profile->id]);
            $this->report($worker, '100.00');
            $contexts[$worker->id.':2026:6'] = [Fixture::location($index % 2 ? $other : [])];
        }
        $this->authorizeCompanies([$owner->id]);
        $this->locations($contexts, true);
        if ($approved) {
            $this->approve([$owner->id]);
        }

        foreach ([1, 15, 50] as $size) {
            $this->startQueries();
            $response = $this->get(self::URL.'?per_page='.$size)->assertOk()
                ->assertJsonPath('meta.total', 50)->assertJsonCount($size, 'data');
            $response->assertJsonPath('data.0.minimum_wage_amount', '1234.56')
                ->assertJsonPath('data.0.comparison_status', $approved ? 'below_standard' : 'unavailable')
                ->assertJsonPath('data.0.difference_amount', $approved ? '-1134.56' : null);
            if ($size > 1) {
                $response->assertJsonPath('data.1.minimum_wage_amount', '2345.67');
            }
            $this->assertCount(6, $this->domainQueries());
            $this->assertCount(1, $this->benchmarkQueries());
            $this->assertCount(6, DB::getQueryLog());
            $queries = $this->domainQueries();
            foreach (['sqlite_master', 'aggregate', 'order by', 'as "blocked"', 'reported_amount', 'from "minimum_wage_benchmarks"'] as $index => $marker) {
                $this->assertStringContainsString($marker, $queries[$index]);
            }
        }
    }

    public static function approvalModes(): iterable
    {
        yield 'default unapproved' => [false];
        yield 'synthetic approved' => [true];
    }

    public function test_approved_comparison_is_exact_and_stays_within_company_and_period(): void
    {
        $company = $this->company();
        $other = $this->company('Another authorized synthetic company');
        $out = $this->company('Outside jurisdiction sentinel');
        $contexts = [];
        foreach (['4500000.00', '5000000.00', '5500000.00'] as $amount) {
            $worker = $this->worker($company);
            $this->report($worker, $amount);
            $contexts[$worker->id.':2026:6'] = [Fixture::location()];
        }
        $earlier = $this->worker($company);
        $this->report($earlier, '4500000.00', ['period_month' => 5]);
        $contexts[$earlier->id.':2026:5'] = [Fixture::location()];
        $otherWorker = $this->worker($other);
        $this->report($otherWorker, '4500000.00');
        $contexts[$otherWorker->id.':2026:6'] = [Fixture::location()];
        $this->report($this->worker($out), '7654321.01');
        $this->benchmark(['amount' => '5000000.00']);
        $this->authorizeCompanies([$company->id, $other->id]);
        $this->locations($contexts, true);
        $this->approve([$company->id, $out->id]);
        $before = $this->domainRows();

        $response = $this->get(self::URL)->assertOk()->assertJsonPath('meta.total', 5)
            ->assertJsonPath('meta.comparison_available', false)->assertJsonPath('meta.comparison_evaluator_supported', true);
        $this->assertPrivate($response);
        $this->assertSame(
            ['unavailable', 'below_standard', 'equal_to_standard', 'above_standard', 'unavailable'],
            array_column($response->json('data'), 'comparison_status'),
        );
        $this->assertSame([null, '-500000.00', '0.00', '500000.00', null], array_column($response->json('data'), 'difference_amount'));
        $response->assertJsonPath('data.0.reason_codes', ['unsupported_comparison_context'])
            ->assertJsonPath('data.4.reason_codes', ['unsupported_comparison_context'])
            ->assertDontSee('Outside jurisdiction sentinel')->assertDontSee('7654321.01')
            ->assertDontSee('can_view_derived')->assertDontSee('reported_paid_amount')
            ->assertDontSee('TEST-EMPLOYMENT')->assertDontSee('difference_percentage')->assertDontSee('legal_compliance');
        $this->assertSame($before, $this->domainRows());

        $this->approve([$company->id], ['can_view_derived' => false]);
        $this->get(self::URL)->assertOk()->assertJsonPath('data.1.comparison_status', 'unavailable')
            ->assertJsonPath('data.1.difference_amount', null)
            ->assertJsonPath('data.1.reason_codes', ['unsupported_comparison_context']);
    }

    public function test_inconsistent_resolver_result_uses_sanitized_internal_error(): void
    {
        $company = $this->company();
        $worker = $this->worker($company);
        $this->report($worker, '9876.54');
        $this->authorizeCompanies([$company->id]);
        $this->locations([$worker->id.':2026:6' => [Fixture::location()]]);
        $this->partialMock(MinimumWageResolver::class)
            ->shouldReceive('resolve')->once()->andReturn([
                'resolution_status' => 'unavailable', 'amount' => '5432.10', 'reason_codes' => ['SENSITIVE-SENTINEL'],
            ]);
        config(['app.debug' => true]);
        Log::spy();

        $this->assertError($this->get(self::URL), 500, 'Data monitoring kesesuaian gaji gagal dimuat.')
            ->assertDontSee('SENSITIVE-SENTINEL')->assertDontSee('5432.10')->assertDontSee('9876.54');
        Log::shouldHaveReceived('error')->once();
        Log::shouldHaveReceived('error')->once()->with('salary_compliance_monitoring_failed', [
            'exception_type' => \LogicException::class,
        ]);
    }

    public function test_batch_fetch_uses_exact_tuples_when_off_page_reports_form_cross_combinations(): void
    {
        $company = $this->company();
        $a = $this->worker($company);
        $b = $this->worker($company);
        $this->report($a, '100.00', ['period_year' => 2027]);
        $this->report($b, '200.00');
        $this->report($a, '300.00', ['period_month' => 5]);
        $this->report($b, '400.00', ['period_year' => 2025, 'period_month' => 6]);
        $this->report($a, '500.00', ['period_year' => 2025, 'period_month' => 5]);
        $this->authorizeCompanies([$company->id]);

        $this->get(self::URL.'?page=2&per_page=2')->assertOk()->assertJsonPath('meta.total', 5)
            ->assertJsonPath('data.0.reported_amount', '300.00')->assertJsonPath('data.1.reported_amount', '400.00');
    }

    private function baseItem(): array
    {
        return [
            'company_name' => 'Synthetic Company', 'period_month' => 6, 'period_year' => 2026,
            'period_label' => 'Juni 2026', 'reported_amount' => '2345.67', 'currency' => 'IDR',
            'report_data_status' => 'available', 'recorded_report_count' => 1, 'comparison_location' => null,
            'location_source' => null, 'location_resolution_status' => 'unavailable', 'wage_type' => 'UMK',
            'minimum_wage_amount' => null, 'standard_resolution_status' => 'unavailable',
            'standard_effective_period' => null, 'standard_source_reference' => null,
            'comparison_status' => 'unavailable', 'difference_amount' => null,
            'reason_codes' => ['missing_work_location'],
        ];
    }

    private function company(string $name = 'Synthetic Company'): CompanyProfile
    {
        return CompanyProfile::factory()->create(['company_name' => $name]);
    }

    private function worker(CompanyProfile $company, array $overrides = []): HiredWorker
    {
        return HiredWorker::create($overrides + [
            'company_profile_id' => $company->id,
            'jobseeker_profile_id' => $overrides['jobseeker_profile_id'] ?? JobseekerProfile::factory()->create()->id,
            'position' => 'Synthetic Position', 'agreed_salary' => '76543.21', 'start_date' => '2025-01-01',
            'employment_status' => HiredWorker::STATUS_AKTIF,
        ]);
    }

    private function report(HiredWorker $worker, string $amount, array $overrides = []): void
    {
        DB::table('salary_reports')->insert($overrides + [
            'hired_worker_id' => $worker->id, 'company_profile_id' => $worker->company_profile_id,
            'period_month' => 6, 'period_year' => 2026, 'reported_amount' => $amount, 'payment_date' => '2026-07-01',
            'payment_proof_file' => 'private-proof-marker', 'worker_confirmation_notes' => 'private-confirmation-marker',
            'minimum_wage_snapshot' => '76543.21',
        ]);
    }

    private function benchmark(array $overrides = []): void
    {
        DB::table('minimum_wage_benchmarks')->insert(Fixture::row($overrides));
    }

    private function admin(): void
    {
        $this->actingAs(User::factory()->make(['role' => 'pemerintah', 'is_active' => true]));
    }

    private function authorizeCompanies(array $companies, string $type = 'UMK'): void
    {
        $this->admin();
        config(['salary_compliance_monitoring.enabled' => true]);
        $this->grant(['company_ids' => $companies, 'wage_type' => $type, 'report_currency' => 'IDR']);
    }

    private function grant(array $grant): void
    {
        $this->app->instance(SalaryComplianceAccessPolicy::class, new class($grant) extends SalaryComplianceAccessPolicy
        {
            public function __construct(private array $decision) {}

            public function grant(User $actor): ?array
            {
                return $this->decision;
            }
        });
    }

    private function locations(array $contexts, bool $onlyRequested = false): void
    {
        $this->app->instance(SalaryComplianceLocationProvider::class, new class($contexts, $onlyRequested) extends SalaryComplianceLocationProvider
        {
            public function __construct(private array $contexts, private bool $onlyRequested) {}

            public function forGroups(array $groups): array
            {
                return $this->onlyRequested ? array_intersect_key($this->contexts, $groups) : $this->contexts;
            }
        });
    }

    private function approve(array $companies, array $overrides = []): void
    {
        $approval = $overrides + [
            'mode' => 'general_numeric', 'report_basis' => 'reported_paid_amount',
            'benchmark_basis' => 'monthly_general_benchmark', 'currency' => 'IDR',
            'wage_types' => ['UMP', 'UMK'], 'company_ids' => $companies,
            'period_from' => '2026-06', 'period_until' => '2026-06', 'can_view_derived' => true,
        ];
        $this->app->instance(SalaryComplianceComparisonContextPolicy::class, new class($approval) extends SalaryComplianceComparisonContextPolicy
        {
            public function __construct(private array $context) {}

            public function approval(User $actor): ?array
            {
                return $this->context;
            }
        });
    }

    private function assertError(TestResponse $response, int $status, string $message): TestResponse
    {
        $response->assertStatus($status)->assertExactJson(['message' => $message, 'errors' => []]);
        $this->assertIsObject(json_decode($response->getContent())->errors);
        $this->assertPrivate($response);

        return $response;
    }

    private function assertPrivate(TestResponse $response): void
    {
        $cache = $response->headers->get('Cache-Control');
        $this->assertStringContainsString('private', $cache);
        $this->assertStringContainsString('no-store', $cache);
    }

    private function startQueries(): void
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
    }

    private function domainQueries(): array
    {
        return array_values(array_filter(array_column(DB::getQueryLog(), 'query'), static fn (string $sql) => preg_match(
            '/salary_reports|hired_workers|company_profiles|minimum_wage_benchmarks|sqlite_master/i', $sql,
        )));
    }

    private function benchmarkQueries(): array
    {
        return array_values(array_filter($this->domainQueries(), static fn (string $sql) => str_contains($sql, 'from "minimum_wage_benchmarks"')));
    }

    private function domainRows(): array
    {
        return array_map(static fn (string $table) => DB::table($table)->orderBy('id')->get()
            ->map(static fn (object $row) => (array) $row)->all(), [
                'salary_reports', 'hired_workers', 'minimum_wage_benchmarks', 'regional_minimum_wages',
            ]);
    }
}
