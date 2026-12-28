<?php

namespace Tests\Feature;

use App\Models\CompanyProfile;
use App\Models\JobseekerProfile;
use App\Models\User;
use App\Services\SalaryReportMonitoringQuery;
use DOMDocument;
use DOMXPath;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class GovernmentSalaryReportMonitoringWebTest extends TestCase
{
    private const ROUTE = 'government.salary-report-monitoring.index';

    private const CONNECTION = 'salary_monitoring_web_testing';

    protected function setUp(): void
    {
        parent::setUp();
        if (! $this->app->environment('testing')) {
            throw new RuntimeException('Monitoring web tests require the testing environment.');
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
    }

    public function test_named_route_uses_government_middleware(): void
    {
        $route = Route::getRoutes()->getByName(self::ROUTE);

        $this->assertNotNull($route);
        $this->assertSame('/pemerintah/monitoring-laporan-gaji', route(self::ROUTE, [], false));
        $this->assertContains('auth', $route->gatherMiddleware());
        $this->assertContains('can:access-government', $route->gatherMiddleware());
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route(self::ROUTE))->assertRedirect(route('login'));
    }

    #[DataProvider('deniedAccounts')]
    public function test_unqualified_account_is_forbidden(string $role, bool $active): void
    {
        $this->actingAs(User::factory()->make(['role' => $role, 'is_active' => $active]))
            ->get(route(self::ROUTE))
            ->assertForbidden();
    }

    public static function deniedAccounts(): array
    {
        return [
            'company' => ['perusahaan', true],
            'jobseeker' => ['pencari_kerja', true],
            'inactive government' => ['pemerintah', false],
        ];
    }

    public function test_active_government_sees_actual_groups_and_accessible_markup(): void
    {
        $this->admin();
        $name = '<script>alert(1)</script> Alpha';
        $company = CompanyProfile::factory()->create(['company_name' => $name]);
        $sameName = CompanyProfile::factory()->create(['company_name' => $name]);
        $worker = $this->worker($company, '2026-12-01');
        $this->salaryReport($company, $worker, extra: ['worker_confirmation_status' => 'raw-confirmation-fixture']);
        $this->salaryReport($company, $worker);
        $this->salaryReport($company, $this->worker($company));
        $this->salaryReport($sameName, $this->worker($sameName));
        $this->salaryReport($company, $worker, month: 10);
        $this->salaryReport($company, $this->worker($sameName));
        Schema::withoutForeignKeyConstraints(fn () => $this->salaryReport($company, 999999));
        $before = DB::table('salary_reports')->orderBy('id')->get()->map(fn ($row) => (array) $row)->all();

        $response = $this->get(route(self::ROUTE))
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertViewIs('government.salary-report-monitoring.index')
            ->assertViewHas('dataState', 'ready')
            ->assertSee('Pemantauan Laporan Pembayaran Gaji')
            ->assertSee('Navigasi pemerintah')
            ->assertSee('3 kelompok')
            ->assertSee($name)
            ->assertDontSee($name, false)
            ->assertSee('November 2026')
            ->assertSee('Oktober 2026')
            ->assertSee('Laporan tercatat')
            ->assertSee('Kelengkapan kewajiban pelaporan belum dapat dinilai karena cakupan pekerja yang diharapkan memiliki laporan belum tersedia.')
            ->assertSee('Ketidaksesuaian relasi perusahaan')
            ->assertSee('Referensi pekerja tidak tersedia')
            ->assertSee('Laporan ganda untuk pekerja dan periode yang sama')
            ->assertSee('Periode laporan sebelum pekerja mulai bekerja')
            ->assertSee('Status konfirmasi tidak dikenali')
            ->assertSee('3 laporan untuk 2 record kerja')
            ->assertDontSeeText('Data laporan belum terhubung.')
            ->assertDontSeeText('belum membayar gaji')
            ->assertDontSee('payment_proof_file')
            ->assertDontSee('hired_worker_id')
            ->assertDontSee('report_id')
            ->assertDontSee('storage/app')
            ->assertDontSee('raw-confirmation-fixture')
            ->assertDontSee('worker-only-fixture')
            ->assertDontSee('99123344')
            ->assertDontSee('private-proof-fixture');
        $groups = $response->viewData('groups');
        $this->assertSame([$company->id, $sameName->id, $company->id], array_column($groups->items(), 'company_profile_id'));
        $this->assertSame($before, DB::table('salary_reports')->orderBy('id')->get()->map(fn ($row) => (array) $row)->all());

        $page = $this->markup($response);
        $url = route(self::ROUTE);

        $this->assertSame(1, $page->query("//nav//a[@href='$url' and @aria-current='page']")->length);

        foreach (['q' => 'Nama perusahaan', 'period_month' => 'Bulan', 'period_year' => 'Tahun'] as $field => $label) {
            $control = $page->query("//form[@action='$url' and @method='GET']//*[@name='$field' and not(@disabled)]")->item(0);
            $this->assertNotNull($control);
            $id = $control->getAttribute('id');
            $this->assertSame($label, trim($page->evaluate("string(//label[@for='$id'])")));
        }

        $this->assertSame(0, $page->query("//*[@name='report_status']")->length);
        $this->assertSame(1, $page->query("//form[@action='$url']//button[@type='submit']")->length);
        $this->assertSame(0, $page->query("//form[@action='$url']//*[@name='page']")->length);
        $this->assertSame(1, $page->query("//form[@action='$url']//a[@href='$url' and normalize-space(.)='Reset filter']")->length);
        $this->assertSame(1, $page->query("//div[contains(@class, 'table-responsive') and @tabindex='0']/table/caption")->length);
        $this->assertSame(4, $page->query("//thead//th[@scope='col']")->length);
        $this->assertSame(3, $page->query("//tbody/tr/th[@scope='row']")->length);
        $this->assertSame(3, $page->query("//tbody//span[contains(@class, 'badge') and normalize-space(.)='Laporan tercatat']")->length);
        $this->assertSame(0, $page->query("//tbody//span[contains(@class, 'badge') and normalize-space(.)='Laporan belum tercatat']")->length);
        $this->assertSame(['3', '1', '1'], array_map(fn ($cell) => trim($cell->textContent), iterator_to_array($page->query('//tbody/tr/td[last()]'))));
    }

    public function test_filters_and_pagination_use_the_web_route_and_validated_parameters(): void
    {
        $this->admin();
        $alpha = CompanyProfile::factory()->create(['company_name' => 'Alpha %_!']);
        $beta = CompanyProfile::factory()->create(['company_name' => 'Alpha ABC']);
        $worker = $this->worker($alpha);
        $this->salaryReport($alpha, $worker, 2026, 11);
        $this->salaryReport($alpha, $worker, 2025, 11);
        $this->salaryReport($alpha, $worker, 2026, 10);
        $this->salaryReport($beta, $this->worker($beta), 2026, 11);

        foreach ([
            [['q' => '%_!'], 3],
            [['period_month' => 11], 3],
            [['period_year' => 2026], 3],
            [['q' => '%_!', 'period_month' => 11, 'period_year' => 2026], 1],
        ] as [$filters, $total]) {
            $result = $this->get(route(self::ROUTE, $filters))->assertOk();
            $this->assertSame($total, $result->viewData('groups')->total());
        }

        $response = $this->get(route(self::ROUTE, [
            'q' => ' %_! ', 'period_month' => 11, 'per_page' => 1, 'unexpected' => 'omit-me',
        ]))->assertOk()->assertSee('November 2026');
        $groups = $response->viewData('groups');
        $this->assertSame(2, $groups->total());
        $this->assertSame(1, $groups->currentPage());
        $this->assertSame(1, $groups->perPage());
        $this->assertSame(2, $groups->lastPage());
        $this->assertSame(route(self::ROUTE, [], false), parse_url($groups->nextPageUrl(), PHP_URL_PATH));
        parse_str(parse_url($groups->nextPageUrl(), PHP_URL_QUERY), $parameters);
        $this->assertSame(['q' => '%_!', 'period_month' => '11', 'report_status' => 'recorded', 'per_page' => '1', 'page' => '2'], $parameters);
        $this->assertGreaterThan(0, $this->markup($response)->query("//a[@href='".$groups->nextPageUrl()."']")->length);
        $this->assertSame(1, $this->markup($response)->query("//input[@name='q' and @value='%_!']")->length);
        $this->assertSame(1, $this->markup($response)->query("//select[@name='period_month']/option[@value='11' and @selected]")->length);
        $this->get($groups->nextPageUrl())->assertOk()->assertSee('November 2025');
        $year = $this->get(route(self::ROUTE, ['period_year' => 2026]));
        $this->assertSame(1, $this->markup($year)->query("//select[@name='period_year']/option[@value='2026' and @selected]")->length);
    }

    #[DataProvider('invalidFilters')]
    public function test_invalid_html_filter_renders_422_without_query_or_redirect(string $field, mixed $value): void
    {
        $this->admin();
        $this->mock(SalaryReportMonitoringQuery::class)->shouldNotReceive('paginate');
        $url = route(self::ROUTE, [$field => $value]);
        $response = $this->from($url)->get($url)
            ->assertUnprocessable()->assertHeaderMissing('Location')->assertHeader('Cache-Control', 'no-store, private')
            ->assertSee('validation-summary')->assertViewHas('dataState', 'invalid_filters')
            ->assertViewHas('groups', null)->assertDontSee('0 kelompok')->assertDontSee('Data laporan gagal dimuat.');
        $this->assertTrue($response->viewData('errors')->has($field));
        if (in_array($field, ['q', 'period_month', 'period_year'], true)) {
            $this->assertSame(1, $this->markup($response)->query("//*[@name='$field' and @aria-invalid='true' and @aria-describedby]")->length);
        }
    }

    public static function invalidFilters(): array
    {
        return [
            ['q', ['array']], ['q', str_repeat('x', 256)], ['period_month', 13], ['period_year', 2019],
            ['page', 0], ['per_page', 51], ['report_status', 'other'],
            ['report_status', 'not_recorded'], ['report_status', 'unavailable'],
        ];
    }

    public function test_invalid_filters_retain_safe_values_and_json_requests_keep_validation_contract(): void
    {
        $this->admin();
        $search = '"><script>invalidFixture()</script>';
        $webUrl = route(self::ROUTE, ['q' => $search, 'period_month' => 13, 'period_year' => 2026]);
        $this->get($webUrl)->assertUnprocessable()->assertSee($search)->assertDontSee($search, false);
        $this->getJson($webUrl)->assertUnprocessable()->assertJsonValidationErrors('period_month');
        $this->get(route('government.salary-report-monitoring.api.index', ['period_month' => 13]))
            ->assertUnprocessable()->assertHeader('Content-Type', 'application/json')
            ->assertJsonPath('message', 'Parameter permintaan tidak valid.')->assertJsonValidationErrors('period_month');
    }

    public function test_empty_filtered_and_out_of_range_states_keep_the_real_total(): void
    {
        $this->admin();
        $this->get(route(self::ROUTE, ['report_status' => 'recorded']))->assertOk()->assertViewHas('dataState', 'empty')
            ->assertSee('Belum ada laporan yang dapat diatribusikan dalam cakupan monitoring.')
            ->assertSee('Kelengkapan kewajiban pelaporan belum dapat dinilai');
        $this->get(route(self::ROUTE, ['page' => 25]))->assertOk()->assertViewHas('dataState', 'page_out_of_range')
            ->assertSee('0 kelompok')->assertSee('Kembali ke halaman pertama');

        $company = CompanyProfile::factory()->create(['company_name' => 'Alpha']);
        $this->salaryReport($company, $this->worker($company));
        $this->get(route(self::ROUTE, ['q' => 'absent']))->assertOk()->assertViewHas('dataState', 'no_results')
            ->assertSee('Tidak ada laporan yang cocok dengan filter.')->assertSee('Reset filter');
        $response = $this->get(route(self::ROUTE, ['q' => 'Alpha', 'page' => 2]))
            ->assertOk()->assertSee('1 kelompok')->assertSee('Halaman yang diminta tidak tersedia.');
        $this->assertSame(route(self::ROUTE, ['q' => 'Alpha', 'report_status' => 'recorded', 'per_page' => 15]), $response->viewData('firstPageUrl'));
        $this->get($response->viewData('firstPageUrl'))->assertOk()->assertViewHas('dataState', 'ready');
    }

    public function test_query_failure_is_sanitized_even_with_debug_enabled(): void
    {
        $this->admin();
        config(['app.debug' => true]);
        Schema::drop('salary_reports');

        $response = $this->get(route(self::ROUTE, ['q' => 'Alpha', 'page' => 2, 'unexpected' => 'omit-me']))
            ->assertInternalServerError()->assertHeader('Cache-Control', 'no-store, private')
            ->assertSee('Data laporan gagal dimuat.')->assertSee('Coba lagi')
            ->assertDontSee('SQLSTATE')->assertDontSee('salary_reports')->assertDontSee('Stack trace')
            ->assertDontSee('0 kelompok')->assertDontSee('Belum ada laporan yang dapat diatribusikan');
        $this->assertSame(route(self::ROUTE, ['q' => 'Alpha', 'report_status' => 'recorded', 'per_page' => 15, 'page' => 2]), $response->viewData('retryUrl'));
    }

    private function admin(): void
    {
        $this->actingAs(User::factory()->make(['role' => 'pemerintah', 'is_active' => true]));
    }

    private function markup(TestResponse $response): DOMXPath
    {
        $document = new DOMDocument;
        $document->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);

        return new DOMXPath($document);
    }

    private function worker(CompanyProfile $company, string $start = '2025-01-01'): int
    {
        $user = User::factory()->create(['name' => 'worker-only-fixture', 'email' => fake()->unique()->safeEmail()]);
        $profile = JobseekerProfile::factory()->create(['user_id' => $user->id, 'address' => 'worker-only-fixture-address']);

        return DB::table('hired_workers')->insertGetId([
            'company_profile_id' => $company->id,
            'jobseeker_profile_id' => $profile->id,
            'position' => 'worker-only-fixture-position',
            'agreed_salary' => 99123344,
            'start_date' => $start,
        ]);
    }

    private function salaryReport(CompanyProfile $company, int $worker, int $year = 2026, int $month = 11, array $extra = []): void
    {
        DB::table('salary_reports')->insert($extra + [
            'company_profile_id' => $company->id,
            'hired_worker_id' => $worker,
            'period_year' => $year,
            'period_month' => $month,
            'payment_date' => '2026-01-01',
            'reported_amount' => 99123344,
            'payment_proof_file' => 'salary_proofs/private-proof-fixture.pdf',
        ]);
    }
}
