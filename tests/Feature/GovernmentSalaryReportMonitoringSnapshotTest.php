<?php

namespace Tests\Feature;

use App\Models\CompanyProfile;
use App\Models\JobseekerProfile;
use App\Models\User;
use App\Services\SalaryReportIndicatorEvaluator;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class GovernmentSalaryReportMonitoringSnapshotTest extends TestCase
{
    private const API = 'government.salary-report-monitoring.api.index';

    private const WEB = 'government.salary-report-monitoring.index';

    private const CONNECTION = 'salary_snapshot_testing';

    private const SNAPSHOT = ['population_scope' => 'current_snapshot', 'period_year' => 2026, 'period_month' => 12];

    protected function setUp(): void
    {
        parent::setUp();
        if (! $this->app->environment('testing')) {
            throw new RuntimeException('Snapshot tests require the testing environment.');
        }
        config([
            'database.default' => self::CONNECTION,
            'database.connections.'.self::CONNECTION => [
                'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true,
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
        CarbonImmutable::setTestNow('2026-11-30 17:00:00 UTC');
        $this->actingAs(User::factory()->make(['role' => 'pemerintah', 'is_active' => true]));
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_capabilities_are_disabled_by_default_and_can_be_enabled_independently(): void
    {
        $this->assertFalse(config('salary_report_monitoring.snapshot_enabled'));
        $this->assertFalse(config('salary_report_monitoring.review_indicator_enabled'));
        $company = $this->company('Alpha');
        $worker = $this->worker($company);
        $this->salaryReport($company, $worker);
        $this->salaryReport($company, $worker);

        $this->get(route(self::WEB))->assertOk()->assertSee('Laporan ganda')->assertDontSee('name="population_scope"', false)
            ->assertDontSeeText('Perlu ditinjau');
        $this->get(route(self::API, self::SNAPSHOT + ['snapshot_enabled' => 1]))
            ->assertUnprocessable()->assertJsonValidationErrors('population_scope');
        $this->get(route(self::API))->assertOk()->assertJsonPath('data.0.expected_worker_count', null)
            ->assertJsonPath('scope.population_basis', 'existing_reports');

        config(['salary_report_monitoring.review_indicator_enabled' => true]);
        $this->get(route(self::WEB))->assertOk()->assertSeeText('Perlu ditinjau')->assertDontSee('name="population_scope"', false);
        $this->get(route(self::API, self::SNAPSHOT))->assertUnprocessable();
        config(['salary_report_monitoring.snapshot_enabled' => true, 'salary_report_monitoring.review_indicator_enabled' => false]);
        $this->get(route(self::WEB, self::SNAPSHOT))->assertOk()->assertSee('name="population_scope"', false)
            ->assertDontSeeText('Perlu ditinjau');
    }

    public function test_jakarta_boundary_controls_population_and_metadata(): void
    {
        $this->enable();
        $company = $this->company('Alpha');
        $this->worker($company, start: '2026-11-30');
        $this->worker($company, start: '2026-12-01');
        $this->worker($company, start: '2026-12-02');
        foreach (['cuti', 'selesai', 'phk'] as $status) {
            $this->worker($company, $status);
        }
        $this->company('No roster');

        $this->get(route(self::API, self::SNAPSHOT))->assertOk()->assertJsonCount(0, 'data')->assertJsonPath('filters.report_status', 'recorded');
        $this->get(route(self::API, self::SNAPSHOT + ['report_status' => 'not_recorded']))->assertOk()
            ->assertJsonPath('scope.as_of', '2026-12-01T00:00:00+07:00')
            ->assertJsonPath('scope.scope_period.period_month', 12)
            ->assertJsonPath('scope.obligation_assessment_available', false)
            ->assertJsonPath('scope.snapshot_assessment_available', true)
            ->assertJsonPath('data.0.expected_worker_count', 2)
            ->assertJsonPath('data.0.recorded_report_count', 0)
            ->assertJsonPath('data.0.covered_worker_count', 0)
            ->assertJsonPath('data.0.missing_worker_count', 2)
            ->assertJsonPath('data.0.report_existence_status', 'not_recorded')
            ->assertJsonPath('data.0.reporting_completeness_status', 'none')
            ->assertJsonCount(1, 'data');

        CarbonImmutable::setTestNow('2026-12-31 17:00:00 UTC');
        $this->get(route(self::API, self::SNAPSHOT))->assertUnprocessable();
        $this->get(route(self::API, array_replace(self::SNAPSHOT, ['period_year' => 2027, 'period_month' => 1])))
            ->assertOk()->assertJsonPath('scope.as_of', '2027-01-01T00:00:00+07:00');
    }

    #[DataProvider('invalidScopes')]
    public function test_scope_is_validated_without_falling_back(array $overrides, string $field): void
    {
        $this->enable();
        $parameters = array_replace(self::SNAPSHOT, $overrides);
        $this->get(route(self::API, $parameters))->assertUnprocessable()->assertJsonValidationErrors($field);
        $web = route(self::WEB, $parameters);
        $this->from($web)->get($web)->assertUnprocessable()->assertHeaderMissing('Location')
            ->assertViewHas('groups', null);
        $this->getJson($web)->assertUnprocessable()->assertJsonValidationErrors($field);
    }

    public static function invalidScopes(): array
    {
        return [
            'missing month' => [['period_month' => null], 'population_scope'],
            'missing year' => [['period_year' => null], 'population_scope'],
            'historical' => [['period_month' => 11], 'population_scope'],
            'future' => [['period_year' => 2027], 'population_scope'],
            'invalid period' => [['period_month' => 13], 'period_month'],
            'unknown scope' => [['population_scope' => 'other'], 'population_scope'],
            'array scope' => [['population_scope' => ['current_snapshot']], 'population_scope'],
            'array status' => [['report_status' => ['all']], 'report_status'],
            'unknown status' => [['report_status' => 'other'], 'report_status'],
            'all on existing' => [['population_scope' => 'existing_reports', 'report_status' => 'all'], 'report_status'],
        ];
    }

    public function test_counts_and_parity_for_complete_partial_empty_and_ambiguous_population(): void
    {
        $this->enable();
        foreach (['Complete', 'Partial', 'Empty', 'Outside', 'Unknown', 'Bad date'] as $name) {
            $company = $this->company($name);
            if ($name === 'Bad date') {
                $this->worker($company, start: '2026-02-30');
                continue;
            }
            if ($name === 'Unknown') {
                $this->salaryReport($company, $this->worker($company, 'other'));
                continue;
            }
            if ($name !== 'Empty') {
                $worker = $this->worker($company);
            }
            if ($name === 'Complete' || $name === 'Partial') {
                $this->salaryReport($company, $worker);
                $this->salaryReport($company, $worker);
                if ($name === 'Partial') {
                    $this->worker($company);
                }
                continue;
            }
            $this->salaryReport($company, $this->worker($company, 'cuti'));
        }

        $response = $this->get(route(self::API, self::SNAPSHOT + ['report_status' => 'all']))->assertOk()
            ->assertJsonPath('meta.total', 6)->assertDontSee('hired_worker_id')->assertDontSee('private-proof');
        $groups = collect($response->json('data'))->keyBy('company_name');
        $keys = ['expected_worker_count', 'recorded_report_count', 'distinct_reported_worker_count', 'covered_worker_count',
            'missing_worker_count', 'report_existence_status', 'reporting_completeness_status'];
        foreach ([
            'Complete' => [1, 2, 1, 1, 0, 'recorded', 'complete'],
            'Partial' => [2, 2, 1, 1, 1, 'recorded', 'partial'],
            'Empty' => [0, 1, 1, 0, 0, 'recorded', 'not_required'],
            'Outside' => [1, 1, 1, 0, 1, 'recorded', 'none'],
            'Unknown' => [null, 1, 1, null, null, 'recorded', 'unavailable'],
            'Bad date' => [null, 0, 0, null, null, 'unavailable', 'unavailable'],
        ] as $name => $expected) {
            $this->assertSame($expected, array_map(fn ($key) => $groups[$name][$key], $keys), $name);
        }
        $this->assertSame(['duplicate_worker_period'], $groups['Complete']['data_quality_flags']);
    }

    public function test_blockers_hold_negative_status_for_both_attributions_and_relevant_invalid_periods(): void
    {
        $this->enable();
        $a = $this->company('A mismatch');
        $b = $this->company('B mismatch');
        $aWorker = $this->worker($a);
        $this->salaryReport($a, $this->worker($b), month: 13);
        $this->salaryReport($a, $aWorker);
        $orphan = $this->company('Orphan');
        $this->worker($orphan);
        Schema::withoutForeignKeyConstraints(fn () => $this->salaryReport($orphan, 999999));
        $this->assertSame(1, (int) DB::selectOne('PRAGMA foreign_keys')->foreign_keys);

        foreach (['Bad month' => [13, 2026], 'Bad year' => [12, 2036], 'Other month' => [11, 2036],
            'Other year' => [13, 2025], 'Fractional' => [11.5, 2026]] as $name => [$month, $year]) {
            $company = $this->company($name);
            $this->salaryReport($company, $this->worker($company), $month, $year);
        }
        $this->get(route(self::API, self::SNAPSHOT + ['report_status' => 'not_recorded']))
            ->assertOk()->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.company_name', 'Other month')->assertJsonPath('data.1.company_name', 'Other year');
        $unavailable = $this->get(route(self::API, self::SNAPSHOT + ['report_status' => 'unavailable']))
            ->assertOk()->assertJsonPath('meta.total', 5);
        $rows = collect($unavailable->json('data'))->keyBy('company_name');
        $this->assertEqualsCanonicalizing(['company_mismatch', 'invalid_period'], $rows['B mismatch']['data_quality_flags']);
        $this->assertSame(['missing_worker_reference'], $rows['Orphan']['data_quality_flags']);
        foreach (['Bad month', 'Bad year', 'Fractional'] as $name) {
            $this->assertSame(['invalid_period'], $rows[$name]['data_quality_flags']);
            $this->assertSame('unavailable', $rows[$name]['report_existence_status']);
            $this->assertNull($rows[$name]['covered_worker_count']);
        }
        $this->get(route(self::API, self::SNAPSHOT))->assertOk()->assertJsonPath('data.0.report_existence_status', 'recorded')
            ->assertJsonPath('data.0.reporting_completeness_status', 'unavailable');
    }

    public function test_status_filter_runs_before_pagination_and_query_count_is_constant(): void
    {
        $this->enable();
        $a = $this->company('Alpha');
        $worker = $this->worker($a);
        $this->salaryReport($a, $worker);
        $this->salaryReport($a, $worker, month: 11);
        $first = $this->company('Missing');
        $second = $this->company('Missing');
        $this->worker($first);
        $this->worker($second);
        $blocked = $this->company('Restricted by blocker');
        $this->worker($blocked);
        $this->salaryReport($blocked, $worker);

        foreach ([1, 2, 4] as $size) {
            foreach (['all' => 4, 'not_recorded' => 2, 'unavailable' => 1] as $status => $total) {
                DB::flushQueryLog();
                DB::enableQueryLog();
                $response = $this->get(route(self::API, self::SNAPSHOT + ['report_status' => $status, 'per_page' => $size]))
                    ->assertOk()->assertJsonPath('meta.total', $total)->assertJsonCount(min($total, $size), 'data');
                $queries = collect(DB::getQueryLog())->filter(fn ($entry) => preg_match('/"(salary_reports|hired_workers)"/', $entry['query']));
                DB::disableQueryLog();
                $this->assertCount(4, $queries);
                $batch = $queries->sole(fn ($entry) => str_contains($entry['query'], '"reports"."id"'));
                $reports = DB::select($batch['query'], $batch['bindings']);
                $this->assertSame($status === 'all' ? [12] : [], array_column($reports, 'period_month'));
                if ($status === 'all') {
                    $response->assertJsonPath('data.0.recorded_report_count', 1);
                }
            }
        }
        $response = $this->get(route(self::API, self::SNAPSHOT + ['q' => 'Missing', 'report_status' => 'not_recorded', 'per_page' => 1]))
            ->assertOk()->assertJsonPath('meta.total', 2)->assertJsonPath('data.0.company_profile_id', $first);
        $link = $response->json('links.next');
        $this->assertSame(route(self::API, [], false), parse_url($link, PHP_URL_PATH));
        parse_str(parse_url($link, PHP_URL_QUERY), $parameters);
        $this->assertSame(self::SNAPSHOT['population_scope'], $parameters['population_scope']);
        $this->assertSame('not_recorded', $parameters['report_status']);
        $this->get($link)->assertOk()->assertJsonPath('data.0.company_profile_id', $second);
        $this->get(route(self::API, self::SNAPSHOT + ['report_status' => 'not_recorded', 'page' => 5]))
            ->assertOk()->assertJsonPath('meta.total', 2)->assertJsonCount(0, 'data');
    }

    public function test_web_scope_and_review_render_without_exposing_raw_flags(): void
    {
        $this->enable();
        config(['salary_report_monitoring.review_indicator_enabled' => true]);
        $actual = $this->company('Alpha actual');
        $missing = $this->company('Beta missing');
        $blocked = $this->company('Gamma blocked');
        $worker = $this->worker($actual, start: '2027-01-01');
        $this->salaryReport($actual, $worker, confirmation: 'confidential-raw-value');
        $this->salaryReport($actual, $worker);
        $this->worker($missing);
        $this->worker($blocked);
        Schema::withoutForeignKeyConstraints(fn () => $this->salaryReport($blocked, 999999, month: 13));
        $this->salaryReport($blocked, $worker);
        $before = DB::table('salary_reports')->orderBy('id')->get()->map(fn ($row) => (array) $row)->all();
        $this->get(route(self::WEB))->assertOk()->assertSee('name="population_scope"', false)
            ->assertDontSee('name="report_status"', false);
        $filtered = $this->get(route(self::WEB, self::SNAPSHOT + ['report_status' => 'all']))->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertSeeText('Snapshot record kerja aktif yang tercatat per 01/12/2026 WIB.')
            ->assertSeeText('Laporan tercatat')->assertSeeText('Laporan belum tercatat')->assertSeeText('Status tidak tersedia')
            ->assertSeeText('0 dari 1 record kerja dalam snapshot tercakup.')
            ->assertSeeText('1 record kerja belum tercakup.')
            ->assertSeeText('Kelengkapan snapshot belum dapat dinilai.')
            ->assertSeeText('Perlu ditinjau')->assertSeeText('Laporan ganda')
            ->assertSeeText('Status konfirmasi tidak dikenali')->assertSeeText('Periode laporan sebelum pekerja mulai bekerja')
            ->assertSeeText('Periode laporan tidak valid dan dapat memengaruhi penilaian snapshot')
            ->assertSeeText('Referensi pekerja tidak tersedia')->assertSeeText('Ketidaksesuaian relasi perusahaan')
            ->assertDontSee('confidential-raw-value')->assertDontSee('company_mismatch')->assertDontSee('private-proof')
            ->assertSee('name="report_status"', false)->assertSee('scope="row"', false)->assertSee('table-responsive');
        $this->assertSame(2, substr_count($filtered->getContent(), '>Perlu ditinjau</span>'));
        $this->assertSame($before, DB::table('salary_reports')->orderBy('id')->get()->map(fn ($row) => (array) $row)->all());
        $response = $this->get(route(self::WEB, self::SNAPSHOT + ['report_status' => 'all', 'per_page' => 1]))->assertOk();
        $nextLink = $response->viewData('groups')->nextPageUrl();
        $this->assertSame(route(self::WEB, [], false), parse_url($nextLink, PHP_URL_PATH));
        $this->get($nextLink)->assertOk()->assertSeeText('Beta missing');
        $this->get(route(self::WEB))->assertOk()->assertDontSeeText('01/12/2026 WIB.');
    }

    public function test_projection_disagreement_returns_generic_errors(): void
    {
        $this->enable();
        config(['app.debug' => true]);
        $this->worker($this->company('Missing'));
        $this->mock(SalaryReportIndicatorEvaluator::class)->shouldReceive('evaluate')->twice()
            ->andReturn(['report_existence_status' => 'recorded']);
        $this->get(route(self::API, self::SNAPSHOT + ['report_status' => 'all']))->assertInternalServerError()
            ->assertExactJson(['message' => 'Data laporan gagal dimuat.', 'errors' => []]);
        $this->get(route(self::WEB, self::SNAPSHOT + ['report_status' => 'all']))->assertInternalServerError()
            ->assertHeader('Cache-Control', 'no-store, private')->assertSeeText('Data laporan gagal dimuat.')
            ->assertDontSee('disagrees')->assertDontSeeText('0 kelompok');
    }

    public function test_enabled_snapshot_still_requires_active_government_access(): void
    {
        $this->enable();
        $this->app['auth']->guard()->forgetUser();
        $this->get(route(self::API, self::SNAPSHOT))->assertUnauthorized();
        $this->get(route(self::WEB, self::SNAPSHOT))->assertRedirect(route('login'));

        foreach ([['perusahaan', true], ['pencari_kerja', true], ['pemerintah', false]] as [$role, $active]) {
            $this->actingAs(User::factory()->make(['role' => $role, 'is_active' => $active]));
            $this->get(route(self::API, self::SNAPSHOT))->assertForbidden()->assertHeader('Cache-Control', 'no-store, private');
            $this->get(route(self::WEB, self::SNAPSHOT))->assertForbidden();
        }
    }

    private function enable(): void
    {
        config(['salary_report_monitoring.snapshot_enabled' => true]);
    }

    private function company(string $name): int
    {
        return CompanyProfile::factory()->create(['company_name' => $name])->id;
    }

    private function worker(int $company, string $status = 'aktif', string $start = '2026-11-01'): int
    {
        return DB::table('hired_workers')->insertGetId([
            'company_profile_id' => $company,
            'jobseeker_profile_id' => JobseekerProfile::factory()->create()->id,
            'position' => 'Fixture',
            'agreed_salary' => 100,
            'start_date' => $start,
            'employment_status' => $status,
        ]);
    }

    private function salaryReport(int $company, int $worker, int|float $month = 12, int $year = 2026, string $confirmation = 'pending'): void
    {
        DB::table('salary_reports')->insert([
            'company_profile_id' => $company,
            'hired_worker_id' => $worker,
            'period_month' => $month,
            'period_year' => $year,
            'reported_amount' => 100,
            'payment_date' => '2026-12-01',
            'worker_confirmation_status' => $confirmation,
            'payment_proof_file' => 'salary_proofs/private-proof.pdf',
        ]);
    }
}
