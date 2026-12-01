<?php

namespace Tests\Feature;

use App\Models\CompanyProfile;
use App\Models\JobseekerProfile;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class GovernmentSalaryReportMonitoringApiTest extends TestCase
{
    private const URL = '/pemerintah/api/monitoring-laporan-gaji';

    private const CONNECTION = 'salary_monitoring_testing';

    protected function setUp(): void
    {
        parent::setUp();
        if (! $this->app->environment('testing')) {
            throw new RuntimeException('Salary monitoring tests require the testing environment.');
        }

        config([
            'database.default' => self::CONNECTION,
            'database.connections.'.self::CONNECTION => [
                'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '',
                'foreign_key_constraints' => true,
            ],
            'session.driver' => 'array',
            'cache.default' => 'array',
        ]);
        $this->beforeApplicationDestroyed(fn () => DB::purge(self::CONNECTION));
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());

        foreach (['0001_01_01_000000_create_users_table.php', '2026_11_06_073058_create_sikerja_table.php'] as $file) {
            (require database_path('migrations/'.$file))->up();
        }
    }

    #[DataProvider('accessCases')]
    public function test_access_without_accept_header(?string $role, bool $active, int $status): void
    {
        if ($role !== null) {
            $this->actingAs(User::factory()->make(['role' => $role, 'is_active' => $active]));
        }

        $response = $this->get(self::URL)->assertStatus($status)
            ->assertHeader('Content-Type', 'application/json')
            ->assertHeader('Cache-Control', 'no-store, private');

        if ($status === 200) {
            $response->assertJsonCount(0, 'data')->assertJsonPath('meta.total', 0);
        } else {
            $response->assertExactJson([
                'message' => $status === 401 ? 'Autentikasi diperlukan.' : 'Akses hanya untuk Admin Pemerintah aktif.',
                'errors' => [],
            ]);
        }
    }

    public static function accessCases(): array
    {
        return [
            'guest' => [null, false, 401],
            'company' => ['perusahaan', true, 403],
            'jobseeker' => ['pencari_kerja', true, 403],
            'inactive government' => ['pemerintah', false, 403],
            'active government' => ['pemerintah', true, 200],
        ];
    }

    #[DataProvider('invalidFilters')]
    public function test_invalid_filters_return_json(string $field, mixed $value): void
    {
        $this->admin();
        $response = $this->get(self::URL.'?'.http_build_query([$field => $value]))
            ->assertUnprocessable()->assertHeader('Cache-Control', 'no-store, private')
            ->assertHeader('Content-Type', 'application/json')
            ->assertJsonPath('message', 'Parameter permintaan tidak valid.')
            ->assertJsonValidationErrors($field);

        $message = match ($value) {
            'not_recorded' => 'Status laporan belum tercatat belum dapat dinilai karena populasi wajib lapor belum tersedia.',
            'unavailable' => 'Filter status tidak tersedia belum didukung pada cakupan laporan aktual.',
            default => null,
        };
        if ($message !== null) {
            $response->assertJsonPath('errors.report_status.0', $message);
        }
    }

    public static function invalidFilters(): array
    {
        return [
            ['period_month', 0], ['period_month', 13], ['period_month', 1.5],
            ['period_year', 2019], ['period_year', 2036], ['period_year', 2026.5],
            ['q', str_repeat('a', 256)], ['page', 0], ['page', 100001], ['page', ''],
            ['per_page', 0], ['per_page', 51], ['per_page', ''],
            ['report_status', 'other'], ['report_status', 'not_recorded'], ['report_status', 'unavailable'],
            ['q', ['x']], ['period_month', [1]], ['period_year', [2026]],
            ['report_status', ['recorded']], ['page', [1]], ['per_page', [15]],
        ];
    }

    public function test_default_filters_group_order_and_pagination(): void
    {
        $this->admin();
        $z = CompanyProfile::factory()->create(['company_name' => 'Zulu']);
        $a1 = CompanyProfile::factory()->create(['company_name' => 'Alpha']);
        $a2 = CompanyProfile::factory()->create(['company_name' => 'Alpha']);
        $zWorker = $this->worker($z);
        $a1Worker = $this->worker($a1);
        $this->report($z, $zWorker, 2026, 12);
        $this->report($a1, $a1Worker, 2026, 12);
        $this->report($a1, $this->worker($a1), 2026, 12);
        $this->report($a2, $this->worker($a2), 2026, 12);
        $this->report($a1, $a1Worker, 2026, 11);
        $this->report($a1, $a1Worker, 2025, 12);

        $all = $this->get(self::URL)->assertOk()->assertJsonPath('meta.total', 5)
            ->assertJsonPath('meta.per_page', 15)->assertJsonPath('filters.report_status', 'recorded')
            ->assertJsonPath('filters.q', null)->assertJsonPath('filters.period_month', null)
            ->assertJsonPath('scope.population_basis', 'existing_reports')
            ->assertJsonPath('scope.obligation_assessment_available', false)
            ->assertJsonPath('data.0.recorded_report_count', 2)
            ->assertJsonPath('data.0.distinct_reported_worker_count', 2)
            ->assertJsonPath('data.0.period_label', 'Desember 2026');
        $this->assertSame([$a1->id, $a2->id, $z->id, $a1->id, $a1->id], array_column($all->json('data'), 'company_profile_id'));
        $this->assertSame([12, 12, 12, 11, 12], array_column($all->json('data'), 'period_month'));
        $this->assertSame([2026, 2026, 2026, 2026, 2025], array_column($all->json('data'), 'period_year'));
        $this->assertSame($all->json('data'), $this->get(self::URL.'?report_status=recorded')->json('data'));
        $this->get(self::URL.'?period_month=12')->assertJsonPath('meta.total', 4);
        $this->get(self::URL.'?period_year=2026')->assertJsonPath('meta.total', 4);
        $this->get(self::URL.'?period_year=2025&period_month=12')->assertJsonPath('meta.total', 1);

        $filtered = $this->get(self::URL.'?q=%20Alpha%20&period_year=2026&per_page=1')->assertOk()
            ->assertJsonPath('filters.q', 'Alpha')->assertJsonPath('meta.total', 3)->assertJsonCount(1, 'data');
        parse_str(parse_url($filtered->json('links.next'), PHP_URL_QUERY), $parameters);
        $this->assertSame(['q' => 'Alpha', 'period_year' => '2026', 'report_status' => 'recorded', 'per_page' => '1', 'page' => '2'], $parameters);
        $this->get($filtered->json('links.next'))->assertJsonPath('data.0.company_profile_id', $a2->id);
        $this->get(self::URL.'?page=999')->assertOk()->assertJsonCount(0, 'data')->assertJsonPath('meta.total', 5);
        $this->get(self::URL.'?q=absent')->assertOk()->assertJsonCount(0, 'data')->assertJsonPath('meta.total', 0);
    }

    public function test_search_treats_wildcards_literally_and_binds_parameters(): void
    {
        $this->admin();
        $literal = CompanyProfile::factory()->create(['company_name' => 'Literal %_!']);
        $other = CompanyProfile::factory()->create(['company_name' => 'Literal ABC!']);
        foreach ([$literal, $other] as $company) {
            $this->report($company, $this->worker($company));
        }
        $this->get(self::URL.'?'.http_build_query(['q' => ' %_! ']))
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.company_profile_id', $literal->id);
        $this->get(self::URL.'?'.http_build_query(['q' => "' OR 1=1 --"]))
            ->assertOk()->assertJsonCount(0, 'data');
        $this->get(self::URL.'?q=%20%20&period_month=&period_year=&report_status=')
            ->assertOk()->assertJsonPath('filters.q', null)->assertJsonPath('filters.report_status', 'recorded');
    }

    public function test_quality_flags_and_exact_response_allowlist(): void
    {
        $this->admin();
        $a = CompanyProfile::factory()->create(['company_name' => 'Alpha']);
        $b = CompanyProfile::factory()->create(['company_name' => 'Beta']);
        $c = CompanyProfile::factory()->create(['company_name' => 'Mismatch only']);
        $aWorker = $this->worker($a, '2026-12-01');
        $bWorker = $this->worker($b, '2026-11-30');
        $this->report($a, $aWorker, extra: ['worker_confirmation_status' => 'internal-raw-value']);
        $this->report($a, $aWorker);
        $this->report($b, $bWorker);
        $this->report($a, $bWorker);
        $this->report($c, $aWorker);
        foreach ([[2026, 0], [2026, 13], [2036, 11], [2019, 11], [2026, 11.5], [2026.5, 11]] as [$year, $month]) {
            $this->report($a, $aWorker, $year, $month);
        }
        $before = DB::table('salary_reports')->orderBy('id')->get()->toArray();

        $response = $this->get(self::URL)->assertOk()->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.1.recorded_report_count', 1)
            ->assertJsonPath('data.1.data_quality_flags', ['company_mismatch'])
            ->assertDontSee('internal-raw-value')->assertDontSee('payment_proof_file');
        $this->assertEquals([
            'company_profile_id' => $a->id,
            'company_name' => 'Alpha',
            'period_month' => 11,
            'period_year' => 2026,
            'period_label' => 'November 2026',
            'report_existence_status' => 'recorded',
            'recorded_report_count' => 2,
            'distinct_reported_worker_count' => 1,
            'expected_worker_count' => null,
            'covered_worker_count' => null,
            'missing_worker_count' => null,
            'reporting_completeness_status' => 'unavailable',
            'completeness_percentage' => null,
            'data_quality_flags' => ['company_mismatch', 'period_before_employment', 'unknown_confirmation', 'duplicate_worker_period'],
        ], $response->json('data.0'));
        $this->assertEquals($before, DB::table('salary_reports')->orderBy('id')->get()->toArray());
    }

    public function test_foreign_key_enforcement_and_legacy_orphan_use_only_isolated_database(): void
    {
        $this->admin();
        $company = CompanyProfile::factory()->create();
        $this->report($company, $this->worker($company));
        try {
            $this->report($company, 999999);
            $this->fail('SQLite accepted an orphan with foreign keys enabled.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('FOREIGN KEY constraint failed', $exception->getMessage());
        }

        Schema::withoutForeignKeyConstraints(fn () => $this->report($company, 999999));
        $this->assertSame(1, (int) DB::selectOne('PRAGMA foreign_keys')->foreign_keys);
        $this->get(self::URL)->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.recorded_report_count', 1)
            ->assertJsonPath('data.0.data_quality_flags', ['missing_worker_reference']);
    }

    public function test_exact_tuple_batch_and_fixed_query_count(): void
    {
        $this->admin();
        $z = CompanyProfile::factory()->create(['company_name' => 'Zulu']);
        $a = CompanyProfile::factory()->create(['company_name' => 'Alpha']);
        $zWorker = $this->worker($z);
        $first = $this->report($z, $zWorker, 2026, 12);
        $second = $this->report($a, $this->worker($a), 2026, 11);
        $outside = $this->report($z, $zWorker, 2026, 11);

        foreach ([1 => [$first], 2 => [$first, $second]] as $size => $ids) {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get(self::URL.'?per_page='.$size)->assertOk()->assertJsonCount($size, 'data')->assertJsonPath('meta.total', 3);
            $queries = collect(DB::getQueryLog())->filter(fn (array $query) => str_contains($query['query'], '"salary_reports"'))->values();
            DB::disableQueryLog();

            $this->assertCount(4, $queries);
            $batch = $queries->sole(fn (array $query) => str_contains($query['query'], '"reports"."id"'));
            $retrieved = array_column(DB::select($batch['query'], $batch['bindings']), 'id');
            sort($retrieved);
            $this->assertSame($ids, $retrieved);
            $this->assertNotContains($outside, $retrieved);
        }
    }

    public function test_query_failure_has_sanitized_json_even_in_debug_mode(): void
    {
        $this->admin();
        config(['app.debug' => true]);
        Schema::drop('salary_reports');

        $this->get(self::URL)->assertInternalServerError()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertHeader('Content-Type', 'application/json')
            ->assertExactJson(['message' => 'Data laporan gagal dimuat.', 'errors' => []])
            ->assertDontSee('salary_reports')->assertDontSee('trace');
    }

    public function test_named_route_has_middleware_and_only_read_methods(): void
    {
        $route = app('router')->getRoutes()->getByName('government.salary-report-monitoring.api.index');
        $this->assertSame(self::URL, route($route->getName(), [], false));
        $this->assertSame(['GET', 'HEAD'], $route->methods());
        $this->assertSame(['web', 'auth', 'can:access-government'], $route->gatherMiddleware());
        $this->admin();
        foreach (['POST', 'PATCH', 'PUT', 'DELETE'] as $method) {
            $this->call($method, self::URL)->assertMethodNotAllowed()->assertHeader('Allow', 'GET, HEAD');
        }
    }

    private function admin(): void
    {
        $this->actingAs(User::factory()->make(['role' => 'pemerintah', 'is_active' => true]));
    }

    private function worker(CompanyProfile $company, string $start = '2025-01-01'): int
    {
        return DB::table('hired_workers')->insertGetId([
            'company_profile_id' => $company->id,
            'jobseeker_profile_id' => JobseekerProfile::factory()->create()->id,
            'position' => 'Fixture',
            'agreed_salary' => 100,
            'start_date' => $start,
        ]);
    }

    private function report(CompanyProfile $company, int $worker, int|float $year = 2026, int|float $month = 11, array $extra = []): int
    {
        return DB::table('salary_reports')->insertGetId($extra + [
            'company_profile_id' => $company->id,
            'hired_worker_id' => $worker,
            'period_year' => $year,
            'period_month' => $month,
            'payment_date' => '2026-01-01',
            'reported_amount' => 100,
        ]);
    }
}
