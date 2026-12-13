<?php

namespace Tests\Feature;

use App\Models\CompanyProfile;
use App\Models\HiredWorker;
use App\Models\JobseekerProfile;
use App\Models\User;
use App\Services\MinimumWageResolver;
use App\Services\SalaryComplianceAccessPolicy;
use App\Services\SalaryComplianceComparisonContextPolicy;
use App\Services\SalaryComplianceLocationProvider;
use App\Services\SalaryComplianceMonitoringQuery;
use DOMDocument;
use DOMXPath;
use Illuminate\Database\QueryException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\MinimumWageFixture as Fixture;
use Tests\TestCase;

class GovernmentSalaryComplianceMonitoringWebTest extends TestCase
{
    private const WEB = 'government.salary-compliance-monitoring.index';

    private const API = 'government.salary-compliance-monitoring.api.index';

    private const CONNECTION = 'salary_compliance_web_testing';

    protected function setUp(): void
    {
        parent::setUp();
        if (! $this->app->environment('testing') || $this->app->configurationIsCached()) {
            throw new \RuntimeException('Salary compliance Web tests require uncached testing configuration.');
        }

        config([
            'database.default' => self::CONNECTION,
            'database.connections.'.self::CONNECTION => [
                'driver' => 'sqlite', 'database' => ':memory:', 'foreign_key_constraints' => true,
            ],
            'session.driver' => 'array',
            'cache.default' => 'array',
            'salary_compliance_monitoring.enabled' => true,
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

    public function test_unauthorized_requests_do_not_query_domain_or_lookup_approval(): void
    {
        $this->mock(SalaryComplianceComparisonContextPolicy::class)->shouldNotReceive('approval');
        $this->startQueries();
        $guest = $this->get(route(self::WEB), ['Accept' => 'application/json'])->assertRedirect(route('login'));
        $this->assertPrivate($guest);
        $this->getJson(route(self::API))->assertUnauthorized();
        foreach ([['perusahaan', true], ['pencari_kerja', true], ['pemerintah', false]] as [$role, $active]) {
            $this->actingAs(User::factory()->make(['role' => $role, 'is_active' => $active]));
            $this->assertError($this->get(route(self::WEB), ['Accept' => 'application/json']), 403,
                'Akses pemantauan kesesuaian gaji ditolak.');
        }

        $this->admin();
        $this->assertError($this->get(route(self::WEB, ['grant' => 'true', 'company_ids' => [1]])), 403,
            'Akses pemantauan kesesuaian gaji ditolak.');
        foreach ([[], ['1'], [0]] as $scope) {
            $this->grant($scope);
            $this->assertError($this->get(route(self::WEB), ['X-Approval' => 'true']), 403,
                'Akses pemantauan kesesuaian gaji ditolak.');
        }
        $this->assertSame([], $this->queries());
    }

    public function test_disabled_web_is_information_and_api_keeps_503_without_lookups(): void
    {
        $this->admin();
        config(['salary_compliance_monitoring.enabled' => false]);
        $this->mock(SalaryComplianceAccessPolicy::class)->shouldNotReceive('grant');
        $this->mock(SalaryComplianceComparisonContextPolicy::class)->shouldNotReceive('approval');
        $this->startQueries();

        $this->assertPrivate($this->get(route(self::WEB, ['enabled' => 'true']), ['Accept' => 'application/json'])
            ->assertOk()->assertViewHas('dataState', 'disabled')->assertViewMissing('groups')
            ->assertSeeText('Pemantauan kesesuaian gaji belum tersedia.'));
        $this->getJson(route(self::API))->assertServiceUnavailable();
        $this->assertSame([], $this->queries());
    }

    #[DataProvider('invalidFilters')]
    public function test_invalid_filters_render_html_without_query_redirect_or_echoing_unsafe_input(array $query, ?string $control): void
    {
        $this->admin();
        $this->grant([1]);
        $this->mock(SalaryComplianceComparisonContextPolicy::class)->shouldNotReceive('approval');
        $this->startQueries();

        $response = $this->get(route(self::WEB, $query), ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertHeaderMissing('Location')->assertViewHas('dataState', 'invalid')
            ->assertViewMissing('groups')->assertSeeText('Periksa isian berikut:')
            ->assertDontSee('TOTAL-SENTINEL')->assertDontSee('UNKNOWN-SENTINEL')->assertDontSee('ARRAY-SENTINEL')
            ->assertDontSee('XSS-SENTINEL')->assertDontSee(str_repeat('a', 256));
        $this->assertPrivate($response);
        $this->assertSame([], $this->queries());
        $page = $this->markup($response);
        $this->assertSame(0, $page->query('//table')->length);
        if ($control !== null) {
            $this->assertSame(1, $page->query("//*[@name='$control' and @aria-invalid='true' and @aria-describedby]")->length);
        }
    }

    public static function invalidFilters(): iterable
    {
        yield [['q' => ['ARRAY-SENTINEL']], 'q'];
        yield [['q' => str_repeat('a', 256)], 'q'];
        yield [['period_month' => 0], 'period_month'];
        yield [['period_month' => 13], 'period_month'];
        yield [['period_month' => ['ARRAY-SENTINEL']], 'period_month'];
        yield [['period_year' => 2036], 'period_year'];
        yield [['period_year' => 2019], 'period_year'];
        yield [['page' => 0, 'q' => '<script>XSS-SENTINEL</script>'], null];
        yield [['per_page' => 51], null];
        yield [['province' => 'TOTAL-SENTINEL'], null];
        yield [['comparison_status' => 'below_standard'], null];
        yield [['UNKNOWN-SENTINEL' => 'TOTAL-SENTINEL'], null];
    }

    public function test_form_empty_periods_are_absent_only_on_web_and_filters_use_literal_search(): void
    {
        $company = $this->company('Synthetic !%_ Company');
        $other = $this->company('Other name');
        $this->report($this->worker($company), '1234.56');
        $this->report($this->worker($other), '999.99');
        $this->admin();
        $this->grant([$company->id, $other->id]);

        $this->get(route(self::WEB).'?'.http_build_query(['q' => '!%_', 'period_month' => '', 'period_year' => '']))
            ->assertOk()->assertViewHas('filters', ['q' => '!%_'])->assertSeeText('Synthetic !%_ Company')
            ->assertDontSeeText('Other name');
        $this->get(route(self::WEB).'?period_month=6&period_year=')->assertOk()->assertSeeText('Other name');
        $this->get(route(self::WEB).'?period_year=2026&period_month=')->assertOk()->assertSeeText('Other name');
        $this->get(route(self::WEB, ['period_month' => 5]))->assertOk()->assertViewHas('dataState', 'no_results');
        $this->getJson(route(self::API).'?period_month=&period_year=')->assertUnprocessable()
            ->assertJsonValidationErrors(['period_month', 'period_year']);
    }

    public function test_web_and_api_project_same_two_pages_within_scope_and_render_safe_markup(): void
    {
        $owner = $this->company('Synthetic <em>Company</em>');
        $outside = $this->company('Synthetic Outside scope sentinel');
        $contexts = [];
        $profile = JobseekerProfile::factory()->create(['address' => 'PRIVATE-ADDRESS-SENTINEL']);
        $companyReportIds = [];
        foreach (['4500000.00', '5000000.00', '5500000.00', '5000000.00'] as $index => $amount) {
            $worker = $this->worker($owner, $profile);
            $companyReportIds[] = $this->report($worker, $amount, ['id' => 1100000 + $index]);
            if ($index < 3) {
                $contexts[$worker->id.':2026:6'] = [Fixture::location(['location_evidence_reference' => 'PRIVATE-EVIDENCE-SENTINEL'])];
            } else {
                $this->report($worker, $amount);
            }
        }
        $this->report($this->worker($outside), '7654321.01');
        $this->benchmark([
            'amount' => '5000000.00', 'source_document_number' => 'TEST <img src=x onerror=alert(1)>',
            'verified_by' => 'PRIVATE-VERIFIER-SENTINEL',
        ]);
        $this->admin();
        $this->grant([$owner->id]);
        $this->approval([$owner->id, $outside->id]);
        $this->locations($contexts);
        $before = $this->domainRows();

        foreach ([1, 2] as $number) {
            $filters = ['q' => 'Synthetic', 'period_month' => 6, 'per_page' => 2, 'page' => $number];
            $web = $this->get(route(self::WEB, $filters))->assertOk();
            $api = $this->getJson(route(self::API, $filters))->assertOk()->assertJsonPath('meta.total', 4)
                ->assertJsonPath('meta.current_page', $number);
            $groups = $web->viewData('groups');
            $this->assertSame(4, $groups->total());
            $this->assertSame($number, $groups->currentPage());
            $this->assertSame($api->json('data'), $groups->items());
            $this->assertPrivate($web);
            foreach (['Outside scope sentinel', '7654321.01', 'PRIVATE-ADDRESS-SENTINEL',
                'PRIVATE-EVIDENCE-SENTINEL', 'PRIVATE-VERIFIER-SENTINEL', 'PRIVATE-PROOF-SENTINEL',
                'PRIVATE-POSITION-SENTINEL',
                '8765432.11', 'can_view_derived', 'company_ids', 'hired_worker_id', 'salary_report_id', 'minimum_wage_snapshot'] as $secret) {
                $web->assertDontSee($secret);
            }
            foreach ($companyReportIds as $id) {
                $web->assertDontSee((string) $id);
            }
            $web->assertSee('Synthetic &lt;em&gt;Company&lt;/em&gt;', false)
                ->assertSee('TEST &lt;img src=x onerror=alert(1)&gt;', false)
                ->assertDontSee('<em>Company</em>', false)->assertDontSee('<img src=x onerror=alert(1)>', false)
                ->assertSeeText('UMK Rp5.000.000,00')->assertSeeText('Kota TEST-001,')->assertSeeText('Provinsi TEST-01')
                ->assertSeeText('Juni 2026')->assertSeeText('Hasil bukan keputusan pelanggaran.')
                ->assertSeeText('Mulai 2026-01-01, sebelum 2027-01-01')
                ->assertDontSee('https://benchmark.invalid', false);

            $page = $this->markup($web);
            $this->assertSame(7, $page->query("//thead//th[@scope='col']")->length);
            $this->assertSame(2, $page->query("//tbody//th[@scope='row']")->length);
            $this->assertSame(1, $page->query("//div[@role='region' and @tabindex='0']/table/caption")->length);
            $this->assertSame(1, $page->query("//form[@method='GET']//label[@for='salary-compliance-company']")->length);
            $this->assertSame(3, $page->query("//select[@disabled and not(@name)]")->length);
            $this->assertSame(1, $page->query("//a[@href='".route(self::WEB)."' and normalize-space(.)='Reset filter']")->length);
            $next = $number === 1 ? 2 : 1;
            parse_str(parse_url($groups->url($next), PHP_URL_QUERY), $linkQuery);
            $this->assertEquals(array_replace($filters, ['page' => $next]), $linkQuery);
            $this->assertSame(parse_url(route(self::WEB), PHP_URL_PATH), parse_url($groups->url($next), PHP_URL_PATH));
            if ($number === 1) {
                $web->assertViewHas('dataState', 'comparable')->assertSeeText('−Rp500.000,00')
                    ->assertSeeText('Rp0,00')->assertSeeText('Indikasi di bawah standar')->assertSeeText('Nominal sama dengan standar');
            } else {
                $web->assertViewHas('dataState', 'mixed')->assertSeeText('+Rp500.000,00')
                    ->assertSeeText('Nominal di atas standar')->assertSeeText('Tidak dapat dibandingkan')
                    ->assertSeeTextInOrder(['Terdapat beberapa laporan pada record kerja dan periode yang sama', 'Lokasi kerja belum tersedia']);
                $this->assertSame(1, $page->query("//tbody/tr[2]/td[5]//span[@aria-hidden='true' and .='—']")->length);
            }
        }
        $this->assertSame($before, $this->domainRows());
    }

    public function test_no_derived_permission_or_approval_preserves_parity_and_all_unavailable_state(): void
    {
        $company = $this->company();
        $worker = $this->worker($company);
        $this->report($worker, '4500000.00');
        $this->benchmark(['amount' => '5000000.00']);
        $this->admin();
        $this->grant([$company->id]);
        $this->locations([$worker->id.':2026:6' => [Fixture::location()]]);

        foreach (['comparison_context_not_approved', 'unsupported_comparison_context'] as $index => $reason) {
            if ($index === 1) {
                $this->approval([$company->id], false);
            }
            $web = $this->get(route(self::WEB))->assertOk()->assertViewHas('dataState', 'all_unavailable')
                ->assertSeeText('Kelompok pada halaman ini belum dapat dibandingkan.')
                ->assertSeeText('Rp4.500.000,00')->assertDontSeeText('−Rp500.000,00');
            $api = $this->getJson(route(self::API))->assertOk()->assertJsonPath('data.0.reason_codes', [$reason])
                ->assertJsonPath('data.0.difference_amount', null);
            $this->assertSame($api->json('data'), $web->viewData('groups')->items());
        }
    }

    #[DataProvider('renderedBoundaries')]
    public function test_blade_keeps_exact_cents_and_large_signed_values(string $reported, string $benchmark, array $expected): void
    {
        $company = $this->company();
        $worker = $this->worker($company);
        $this->report($worker, $reported);
        $this->benchmark(['amount' => $benchmark]);
        $this->admin();
        $this->grant([$company->id]);
        $this->approval([$company->id]);
        $this->locations([$worker->id.':2026:6' => [Fixture::location()]]);

        $response = $this->get(route(self::WEB))->assertOk()->assertViewHas('dataState', 'comparable');
        foreach ($expected as $amount) {
            $response->assertSeeText($amount);
        }
    }

    public static function renderedBoundaries(): iterable
    {
        yield 'negative cent' => ['100.00', '100.01', ['−Rp0,01']];
        yield 'positive cent' => ['100.01', '100.00', ['+Rp0,01']];
        yield 'maximums' => ['999999999999.99', '9999999999999.99', [
            'Rp999.999.999.999,99', 'Rp9.999.999.999.999,99', '−Rp9.000.000.000.000,00',
        ]];
    }

    public function test_attribution_blocker_does_not_render_mismatched_data(): void
    {
        $company = $this->company();
        $other = $this->company('PRIVATE-MISMATCH-SENTINEL');
        $worker = $this->worker($company);
        $this->report($worker, '2345.67');
        $this->report($worker, '9876.54', ['company_profile_id' => $other->id]);
        $this->admin();
        $this->grant([$company->id]);

        $response = $this->get(route(self::WEB))->assertOk()->assertViewHas('dataState', 'all_unavailable')
            ->assertSeeTextInOrder(['Data laporan belum dapat dipastikan', 'Lokasi kerja belum tersedia'])
            ->assertDontSee('report_attribution_unavailable')->assertDontSee('PRIVATE-MISMATCH-SENTINEL')
            ->assertDontSeeText('Rp2.345,67')->assertDontSeeText('Rp9.876,54');
        $this->assertNull($response->viewData('groups')->items()[0]['difference_amount']);
    }

    public function test_empty_filtered_and_out_of_range_states_keep_authorized_totals(): void
    {
        $company = $this->company('Synthetic Company');
        $this->admin();
        $this->grant([$company->id]);
        $this->get(route(self::WEB))->assertOk()->assertViewHas('dataState', 'empty')
            ->assertSeeText('Belum ada laporan gaji dalam cakupan akses Anda.');
        $this->report($this->worker($company), '1.00');
        $this->get(route(self::WEB, ['q' => 'absent']))->assertOk()->assertViewHas('dataState', 'no_results')
            ->assertSeeText('Tidak ada laporan yang cocok dengan filter.');
        $response = $this->get(route(self::WEB, ['q' => 'Synthetic', 'per_page' => 1, 'page' => 2]))
            ->assertOk()->assertViewHas('dataState', 'page_out_of_range')->assertSeeText('Halaman ini tidak tersedia.')
            ->assertSeeText('Total dalam cakupan: 1 kelompok');
        $this->assertSame(1, $response->viewData('groups')->total());
        parse_str(parse_url($response->viewData('firstPageUrl'), PHP_URL_QUERY), $query);
        $this->assertEquals(['q' => 'Synthetic', 'per_page' => 1, 'page' => 1], $query);
    }

    public function test_missing_schema_and_transient_failure_render_the_same_safe_503_page(): void
    {
        $company = $this->company();
        $this->report($this->worker($company), '8765.43');
        $this->admin();
        $this->grant([$company->id]);

        Schema::drop('minimum_wage_benchmarks');
        $this->assertError($this->get(route(self::WEB)), 503, 'Data pemantauan belum dapat dimuat. Coba lagi.');
        (require database_path('migrations/2026_12_02_000001_create_minimum_wage_benchmarks_table.php'))->up();
        $this->mock(SalaryComplianceLocationProvider::class)->shouldReceive('forGroups')->once()
            ->andReturn(['unexpected:2026:6' => [Fixture::location()]]);

        $this->assertError($this->get(route(self::WEB), ['Accept' => 'application/json']), 503,
            'Data pemantauan belum dapat dimuat. Coba lagi.')->assertDontSee('8765.43')->assertDontSee('unexpected');
    }

    public function test_query_failure_uses_sanitized_html_and_logging_even_in_debug(): void
    {
        $this->admin();
        $this->grant([1]);
        Schema::drop('salary_reports');
        config(['app.debug' => true]);
        Log::spy();

        $this->assertError($this->get(route(self::WEB, ['q' => 'PRIVATE-BINDING']), ['Accept' => 'application/json']), 500,
            'Data pemantauan kesesuaian gaji gagal dimuat.')
            ->assertDontSee('PRIVATE-BINDING')->assertDontSee('salary_reports')->assertDontSee('SQLSTATE');
        $this->assertSanitizedLog(QueryException::class);
    }

    public function test_internal_contract_failure_uses_sanitized_html_and_logging(): void
    {
        $company = $this->company();
        $worker = $this->worker($company);
        $this->report($worker, '8765.43');
        $this->admin();
        $this->grant([$company->id]);
        $this->locations([$worker->id.':2026:6' => [Fixture::location()]]);
        $this->partialMock(MinimumWageResolver::class)
            ->shouldReceive('resolve')->once()->andReturn([
                'resolution_status' => 'unavailable', 'amount' => '5432.10', 'reason_codes' => ['CONTRACT-SENTINEL'],
            ]);
        config(['app.debug' => true]);
        Log::spy();

        $this->assertError($this->get(route(self::WEB)), 500, 'Data pemantauan kesesuaian gaji gagal dimuat.')
            ->assertDontSee('CONTRACT-SENTINEL')->assertDontSee('5432.10')->assertDontSee('8765.43');
        $this->assertSanitizedLog(\LogicException::class);
    }

    public function test_unknown_comparison_status_fails_closed_at_presentation_boundary(): void
    {
        $this->admin();
        $this->grant([1]);
        $this->mock(SalaryComplianceMonitoringQuery::class)->shouldReceive('paginate')->once()
            ->andReturn(new LengthAwarePaginator([[
                'company_name' => 'PARTIAL-SENTINEL', 'period_year' => 2026, 'period_month' => 6,
                'reported_amount' => '100.00', 'report_data_status' => 'available', 'currency' => 'IDR',
                'recorded_report_count' => 1, 'comparison_location' => null, 'location_source' => null,
                'location_resolution_status' => 'unavailable', 'wage_type' => 'UMK',
                'standard' => ['resolution_status' => 'unavailable', 'amount' => null],
                'comparison_status' => 'STATUS-SENTINEL', 'difference_amount' => null, 'reason_codes' => [],
            ]], 1, 15, 1));
        config(['app.debug' => true]);
        Log::spy();

        $this->assertError($this->get(route(self::WEB)), 500, 'Data pemantauan kesesuaian gaji gagal dimuat.')
            ->assertDontSee('PARTIAL-SENTINEL')->assertDontSee('STATUS-SENTINEL');
        $this->assertSanitizedLog(\Illuminate\View\ViewException::class);
    }

    #[DataProvider('approvalModes')]
    public function test_query_count_is_constant_with_and_without_comparison_approval(bool $approved): void
    {
        $company = $this->company();
        $profile = JobseekerProfile::factory()->create();
        $contexts = [];
        $this->benchmark();
        for ($index = 0; $index < 50; $index++) {
            $worker = $this->worker($company, $profile);
            $this->report($worker, '100.00');
            $contexts[$worker->id.':2026:6'] = [Fixture::location()];
        }
        $this->admin();
        $this->grant([$company->id]);
        $this->locations($contexts);
        if ($approved) {
            $this->approval([$company->id]);
        }

        foreach ([1, 15, 50] as $size) {
            $this->startQueries();
            $response = $this->get(route(self::WEB, ['per_page' => $size]))
                ->assertOk()->assertViewHas('dataState', $approved ? 'comparable' : 'all_unavailable');
            $this->assertCount($size, $response->viewData('groups')->items());
            $response->assertSeeText($approved ? '−Rp1.134,56' : 'Konteks perbandingan belum disetujui');
            $queries = $this->queries();
            $this->assertCount(6, $queries);
            $this->assertCount(6, DB::getQueryLog());
            $this->assertCount(1, array_filter($queries, fn ($sql) => str_contains($sql, 'from "minimum_wage_benchmarks"')));
        }
    }

    public static function approvalModes(): iterable
    {
        yield 'no approval' => [false];
        yield 'approved' => [true];
    }

    private function admin(): void
    {
        $this->actingAs(User::factory()->make(['role' => 'pemerintah', 'is_active' => true]));
    }

    private function grant(array $companies): void
    {
        $this->mock(SalaryComplianceAccessPolicy::class)->shouldReceive('grant')->andReturn([
            'company_ids' => $companies, 'wage_type' => 'UMK', 'report_currency' => 'IDR',
        ]);
    }

    private function approval(array $companies, bool $allowDerived = true): void
    {
        $this->mock(SalaryComplianceComparisonContextPolicy::class)->shouldReceive('approval')->andReturn([
            'mode' => 'general_numeric', 'report_basis' => 'reported_paid_amount',
            'benchmark_basis' => 'monthly_general_benchmark', 'currency' => 'IDR',
            'wage_types' => ['UMK'], 'company_ids' => $companies,
            'period_from' => '2026-06', 'period_until' => '2026-06', 'can_view_derived' => $allowDerived,
        ]);
    }

    private function locations(array $contexts): void
    {
        $this->mock(SalaryComplianceLocationProvider::class)->shouldReceive('forGroups')
            ->andReturnUsing(fn (array $groups) => array_intersect_key($contexts, $groups));
    }

    private function company(string $name = 'Synthetic Company'): CompanyProfile
    {
        return CompanyProfile::factory()->create(['company_name' => $name]);
    }

    private function worker(CompanyProfile $company, ?JobseekerProfile $profile = null): HiredWorker
    {
        return HiredWorker::create([
            'company_profile_id' => $company->id, 'jobseeker_profile_id' => ($profile ?? JobseekerProfile::factory()->create())->id,
            'position' => 'PRIVATE-POSITION-SENTINEL', 'agreed_salary' => '8765432.11',
            'employment_status' => HiredWorker::STATUS_AKTIF, 'start_date' => '2025-01-01',
        ]);
    }

    private function report(HiredWorker $worker, string $amount, array $overrides = []): int
    {
        return DB::table('salary_reports')->insertGetId($overrides + [
            'hired_worker_id' => $worker->id, 'company_profile_id' => $worker->company_profile_id,
            'period_month' => 6, 'period_year' => 2026, 'reported_amount' => $amount, 'payment_date' => '2026-07-01',
            'payment_proof_file' => 'PRIVATE-PROOF-SENTINEL', 'minimum_wage_snapshot' => '8765432.11',
        ]);
    }

    private function benchmark(array $overrides = []): void
    {
        DB::table('minimum_wage_benchmarks')->insert(Fixture::row($overrides));
    }

    private function assertError(TestResponse $response, int $status, string $message): TestResponse
    {
        $response->assertStatus($status)->assertSeeText($message)->assertDontSee('<table', false)
            ->assertDontSee('<form', false)->assertDontSee('Total dalam cakupan');
        $this->assertStringStartsWith('text/html', $response->headers->get('Content-Type'));
        $this->assertPrivate($response);

        return $response;
    }

    private function assertPrivate(TestResponse $response): void
    {
        $this->assertStringContainsString('private', $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
    }

    private function assertSanitizedLog(string $class): void
    {
        Log::shouldHaveReceived('error')->once();
        Log::shouldHaveReceived('error')->once()->with('salary_compliance_monitoring_web_failed', ['exception_type' => $class]);
    }

    private function markup(TestResponse $response): DOMXPath
    {
        $document = new DOMDocument;
        $document->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);

        return new DOMXPath($document);
    }

    private function startQueries(): void
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
    }

    private function queries(): array
    {
        return array_values(array_filter(array_column(DB::getQueryLog(), 'query'), static fn (string $sql) => preg_match(
            '/salary_reports|hired_workers|company_profiles|minimum_wage_benchmarks|sqlite_master/i', $sql,
        )));
    }

    private function domainRows(): array
    {
        return array_map(static fn (string $table) => DB::table($table)->orderBy('id')->get()
            ->map(static fn (object $row) => (array) $row)->all(), [
                'salary_reports', 'hired_workers', 'minimum_wage_benchmarks', 'regional_minimum_wages',
            ]);
    }
}
