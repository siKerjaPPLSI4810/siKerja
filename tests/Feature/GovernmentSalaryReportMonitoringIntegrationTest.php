<?php

namespace Tests\Feature;

use App\Models\CompanyProfile;
use App\Models\HiredWorker;
use App\Models\JobApplication;
use App\Models\JobPosting;
use App\Models\JobseekerProfile;
use App\Models\SalaryReport;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Tests\TestCase;

class GovernmentSalaryReportMonitoringIntegrationTest extends TestCase
{
    private const API = 'government.salary-report-monitoring.api.index';

    private const WEB = 'government.salary-report-monitoring.index';

    private const CONNECTION = 'salary_monitoring_integration_testing';

    private User $admin;

    private CarbonImmutable $asOf;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        if (! $this->app->environment('testing') || $this->app->configurationIsCached()) {
            throw new RuntimeException('Salary integration tests require uncached testing configuration.');
        }

        config([
            'database.default' => self::CONNECTION,
            'database.connections.'.self::CONNECTION => [
                'driver' => 'sqlite',
                'database' => ':memory:',
                'prefix' => '',
                'foreign_key_constraints' => true,
            ],
            'session.driver' => 'array',
            'cache.default' => 'array',
            'salary_report_monitoring.snapshot_enabled' => true,
            'salary_report_monitoring.review_indicator_enabled' => false,
        ]);
        $connection = DB::connection();
        $this->assertSame(self::CONNECTION, $connection->getName());
        $this->assertSame('sqlite', $connection->getDriverName());
        $this->assertSame(':memory:', $connection->getDatabaseName());
        $this->assertNull($connection->getConfig('url'));
        $this->beforeApplicationDestroyed(fn () => DB::purge(self::CONNECTION));

        foreach (['0001_01_01_000000_create_users_table.php', '2026_11_06_073058_create_sikerja_table.php'] as $file) {
            (require database_path('migrations/'.$file))->up();
        }

        $this->asOf = CarbonImmutable::parse('2026-12-05 10:00:00', 'Asia/Jakarta');
        $this->travelTo($this->asOf);
        $this->admin = User::factory()->make(['role' => 'pemerintah', 'is_active' => true]);
    }

    protected function tearDown(): void
    {
        $this->travelBack();
        parent::tearDown();
    }

    public function test_company_submission_changes_snapshot_and_preserves_the_report_period_on_both_surfaces(): void
    {
        $owner = CompanyProfile::factory()->create(['company_name' => 'Producer integration fixture']);
        $other = CompanyProfile::factory()->create();
        $otherWorker = $this->registerWorker($other);
        $otherReport = $this->reportFixture($other, $otherWorker, ['period_month' => $this->asOf->subMonth()->month])->refresh();
        $application = $this->acceptedApplication($owner);
        $worker = $this->registerWorker($owner, $application);
        $this->assertDatabaseHas('hired_workers', [
            'id' => $worker->id,
            'company_profile_id' => $owner->id,
            'job_application_id' => $application->id,
            'jobseeker_profile_id' => $application->jobseeker_profile_id,
            // Posisi dikunci ke judul lowongan, bukan ke isian yang dikirim perusahaan.
            'position' => $application->jobPosting->title,
            'employment_status' => HiredWorker::STATUS_AKTIF,
        ]);
        $this->assertSame($this->asOf->subMonths(2)->toDateString(), $worker->start_date->toDateString());
        $this->assertDatabaseCount('hired_workers', 2);

        $filters = $this->snapshot(['q' => $owner->company_name, 'report_status' => 'all']);
        $this->actingAs($this->admin);
        $this->assertParity($filters, 'Laporan belum tercatat')->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0', $this->expectedGroup($owner, 'not_recorded', [0, 0, 1, 0, 1], 'none', 0));
        $this->get(route(self::API, array_replace($filters, ['report_status' => 'not_recorded'])))
            ->assertOk()->assertJsonPath('data.0.company_profile_id', $owner->id);
        $this->get(route(self::WEB, $filters))
            ->assertSeeText('Snapshot record kerja aktif yang tercatat per 05/12/2026 WIB.')
            ->assertSeeText('Penilaian terbatas pada record kerja aktif yang tercatat dalam sistem.')
            ->assertDontSeeText('Perusahaan belum membayar gaji');

        $payload = $this->reportInput($worker);
        $this->actingAs($owner->user)->post(route('company.salaries.store'), $payload)
            ->assertRedirect(route('company.salaries.index'))->assertSessionHas('status')->assertSessionHasNoErrors();
        $report = SalaryReport::query()->where('hired_worker_id', $worker->id)->sole();
        $this->assertDatabaseHas('salary_reports', [
            'id' => $report->id, 'hired_worker_id' => $worker->id, 'company_profile_id' => $owner->id,
            'period_month' => $payload['period_month'], 'period_year' => $payload['period_year'],
            'reported_amount' => $payload['reported_amount'],
            'worker_confirmation_status' => SalaryReport::CONFIRM_PENDING,
        ]);
        $this->assertNotNull($worker->contract_file);
        $this->assertNotNull($report->payment_proof_file);
        Storage::disk('local')->assertExists([$worker->contract_file, $report->payment_proof_file]);
        $this->assertSame($payload['payment_date'], $report->payment_date->toDateString());
        $this->assertNotSame($report->period_month, $report->payment_date->month);
        $this->assertDatabaseCount('salary_reports', 2);
        $this->assertSame($otherReport->getRawOriginal(), $otherReport->fresh()->getRawOriginal());

        $before = $this->domainRows();
        $this->actingAs($this->admin);
        $this->assertParity($filters, 'Laporan tercatat')->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0', $this->expectedGroup($owner, 'recorded', [1, 1, 1, 1, 0], 'complete', 100));
        $this->assertParity(array_replace($filters, ['report_status' => 'not_recorded']))->assertJsonCount(0, 'data')->assertJsonPath('meta.total', 0);
        $this->assertParity(array_replace($filters, ['report_status' => 'recorded']))->assertJsonPath('data.0.company_profile_id', $owner->id);
        $this->assertParity(['q' => $owner->company_name], 'Laporan tercatat')
            ->assertJsonPath('data.0.period_month', $payload['period_month'])
            ->assertJsonPath('data.0.expected_worker_count', null)
            ->assertJsonPath('scope.population_basis', 'existing_reports');
        $this->assertSame($before, $this->domainRows());
    }

    public function test_cross_company_writes_and_sequential_duplicate_submission_leave_domain_rows_unchanged(): void
    {
        $owner = CompanyProfile::factory()->create(['company_name' => 'Owner private marker']);
        $other = CompanyProfile::factory()->create();
        $application = $this->acceptedApplication($owner);
        $worker = $this->registerWorker($owner, $application);
        $payload = $this->reportInput($worker);
        $before = $this->domainRows();

        $this->actingAs($other->user)->postJson(route('company.workers.store'), $this->workerInput($application))
            ->assertForbidden()->assertDontSee('Owner private marker')->assertDontSee('Worker private marker');
        $this->postJson(route('company.salaries.store'), $payload)->assertNotFound()
            ->assertDontSee('Owner private marker')->assertDontSee('Worker private marker');
        $this->assertSame($before, $this->domainRows());
        $this->actingAs($this->admin);
        $this->assertParity([])->assertJsonPath('meta.total', 0);

        $this->actingAs($owner->user)->post(route('company.salaries.store'), $payload)
            ->assertRedirect(route('company.salaries.index'))->assertSessionHasNoErrors();
        $beforeDuplicate = $this->domainRows();
        $this->from(route('company.salaries.index'))->post(route('company.salaries.store'), $payload)
            ->assertRedirect(route('company.salaries.index'))
            ->assertSessionHas('error', fn (string $message) => str_contains($message, 'sudah pernah dikirim'));
        $this->assertSame($beforeDuplicate, $this->domainRows());
        $this->actingAs($this->admin);
        $this->assertParity([], 'Laporan tercatat')->assertJsonPath('data.0.recorded_report_count', 1)
            ->assertJsonPath('data.0.distinct_reported_worker_count', 1)->assertJsonPath('data.0.data_quality_flags', []);
    }

    public function test_company_status_update_changes_only_snapshot_coverage_and_keeps_historical_period(): void
    {
        $company = CompanyProfile::factory()->create();
        $worker = $this->registerWorker($company);
        $this->post(route('company.salaries.store'), $this->reportInput($worker))->assertRedirect(route('company.salaries.index'));
        $historical = $this->asOf->subMonth();
        $historicalInput = array_replace($this->reportInput($worker), [
            'period_month' => $historical->month, 'period_year' => $historical->year,
            'payment_date' => $this->asOf->toDateString(),
        ]);
        $this->post(route('company.salaries.store'), $historicalInput)->assertRedirect(route('company.salaries.index'));
        $this->assertDatabaseCount('salary_reports', 2);

        $this->actingAs($this->admin);
        $this->assertParity($this->snapshot())->assertJsonPath('data.0.expected_worker_count', 1)
            ->assertJsonPath('data.0.covered_worker_count', 1)->assertJsonPath('data.0.reporting_completeness_status', 'complete');
        $this->actingAs($company->user)->patch(route('company.workers.status.update', $worker), ['employment_status' => HiredWorker::STATUS_CUTI])
            ->assertRedirect(route('company.workers.index'))->assertSessionHas('status');
        $this->assertDatabaseHas('hired_workers', ['id' => $worker->id, 'company_profile_id' => $company->id, 'employment_status' => HiredWorker::STATUS_CUTI]);
        $before = $this->domainRows();

        $this->actingAs($this->admin);
        $this->assertParity($this->snapshot(), 'Tidak ada anggota dalam cakupan snapshot aktif.')
            ->assertJsonPath('data.0.report_existence_status', 'recorded')->assertJsonPath('data.0.recorded_report_count', 1)
            ->assertJsonPath('data.0.expected_worker_count', 0)->assertJsonPath('data.0.covered_worker_count', 0)
            ->assertJsonPath('data.0.reporting_completeness_status', 'not_required')->assertJsonPath('data.0.completeness_percentage', null);
        $this->assertParity(['period_month' => $historical->month, 'period_year' => $historical->year], 'November 2026')
            ->assertJsonPath('data.0.period_month', $historical->month)->assertJsonPath('data.0.recorded_report_count', 1)
            ->assertJsonPath('data.0.report_existence_status', 'recorded')->assertJsonPath('data.0.expected_worker_count', null)
            ->assertJsonPath('data.0.reporting_completeness_status', 'unavailable');
        $this->assertSame($before, $this->domainRows());
    }

    public function test_api_and_blade_match_on_later_pages_with_mixed_statuses_and_private_fixture_data(): void
    {
        $companies = [];
        foreach (['A recorded', 'B missing', 'C missing', 'D partial', 'E missing', 'F blocked', 'ZZ excluded'] as $name) {
            $companies[$name] = CompanyProfile::factory()->create(['company_name' => $name]);
        }
        $workers = [];
        foreach ($companies as $name => $company) {
            $workers[$name] = $this->registerWorker($company);
        }
        $this->reportFixture($companies['A recorded'], $workers['A recorded']);
        $this->registerWorker($companies['D partial']);
        $this->reportFixture($companies['D partial'], $workers['D partial']);
        $this->reportFixture($companies['D partial'], $workers['D partial']);
        $workers['ZZ excluded']->update(['employment_status' => HiredWorker::STATUS_CUTI]);
        $this->reportFixture($companies['F blocked'], $workers['ZZ excluded']);

        $this->actingAs($this->admin);
        $filters = $this->snapshot(['report_status' => 'all', 'page' => 2, 'per_page' => 3, 'unvalidated' => 'omit-marker']);
        $api = $this->assertParity($filters, 'Laporan tercatat')
            ->assertJsonPath('meta.total', 6)->assertJsonPath('meta.current_page', 2)
            ->assertJsonPath('data.0.company_name', 'D partial')->assertJsonPath('data.0.reporting_completeness_status', 'partial')
            ->assertJsonPath('data.0.data_quality_flags', ['duplicate_worker_period'])
            ->assertJsonPath('data.1.report_existence_status', 'not_recorded')
            ->assertJsonPath('data.2.report_existence_status', 'unavailable')->assertJsonPath('data.2.data_quality_flags', ['company_mismatch']);
        $web = $this->get(route(self::WEB, $filters))->assertOk()->assertSeeText('Laporan belum tercatat')->assertSeeText('Status tidak tersedia');
        $privateProfile = $workers['D partial']->jobseeker;
        $privateUser = $privateProfile->user;
        foreach ([$api, $web] as $response) {
            foreach ([$privateUser->name, $privateProfile->nik, $privateUser->email, $privateUser->phone,
                'Private worker address', '48123679', 'Staff private note', 'private-payroll-marker.pdf',
                'UnpublishedPasswordFixture', $privateUser->getRawOriginal('password'), 'unpublished-token-fixture',
                'ZZ excluded', 'omit-marker'] as $secret) {
                $response->assertDontSee($secret);
            }
        }
        foreach ($api->json('data') as $group) {
            $this->assertEqualsCanonicalizing(array_keys($this->expectedGroup($companies['D partial'], 'recorded', [1, 1, 1, 1, 0], 'complete', 100)), array_keys($group));
        }
        $web->assertDontSee('data-hired-worker-id', false)->assertDontSee('data-salary-report-id', false);
        $this->assertParity($this->snapshot(['report_status' => 'not_recorded', 'page' => 2, 'per_page' => 1]), 'Laporan belum tercatat')
            ->assertJsonPath('meta.total', 3)->assertJsonPath('data.0.company_name', 'C missing');
    }

    private function acceptedApplication(CompanyProfile $company): JobApplication
    {
        $profile = JobseekerProfile::factory()->for(User::factory()->state([
            'name' => 'Worker private marker',
            'email' => 'worker-'.User::query()->count().'-worker-private@example.test',
            'phone' => '081299443322',
            'password' => 'UnpublishedPasswordFixture',
            'remember_token' => 'unpublished-token-fixture',
        ]), 'user')->create([
            'nik' => (string) (8090123401234567 + JobseekerProfile::query()->count()),
            'address' => 'Private worker address',
        ]);

        return JobApplication::factory()->create([
            'job_posting_id' => JobPosting::factory()->published()->for($company, 'company')->create()->id,
            'jobseeker_profile_id' => $profile->id,
            'status' => JobApplication::STATUS_DITERIMA,
        ]);
    }

    private function workerInput(JobApplication $application): array
    {
        return [
            'job_application_id' => $application->id,
            'position' => 'Integration position',
            'agreed_salary' => 48123679,
            'start_date' => $this->asOf->subMonths(2)->toDateString(),
            'employment_status' => HiredWorker::STATUS_AKTIF,
            'contract_file' => UploadedFile::fake()->create('kontrak-kerja.pdf', 8, 'application/pdf'),
        ];
    }

    private function registerWorker(CompanyProfile $company, ?JobApplication $application = null): HiredWorker
    {
        $application ??= $this->acceptedApplication($company);
        $this->actingAs($company->user)->post(route('company.workers.store'), $this->workerInput($application))
            ->assertRedirect(route('company.workers.index'))->assertSessionHas('status')->assertSessionHasNoErrors();

        return HiredWorker::query()->where('job_application_id', $application->id)->sole();
    }

    private function reportInput(HiredWorker $worker): array
    {
        return [
            'hired_worker_id' => $worker->id,
            'period_month' => $this->asOf->month,
            'period_year' => $this->asOf->year,
            'reported_amount' => 48123679,
            'payment_date' => $this->asOf->subMonth()->endOfMonth()->toDateString(),
            'payment_proof_file' => UploadedFile::fake()->create('bukti-gaji.pdf', 8, 'application/pdf'),
        ];
    }

    private function reportFixture(CompanyProfile $company, HiredWorker $worker, array $overrides = []): SalaryReport
    {
        return SalaryReport::create($overrides + [
            'company_profile_id' => $company->id,
            'worker_confirmation_notes' => 'Staff private note',
            'payment_proof_file' => 'salary_proofs/private-payroll-marker.pdf',
        ] + $this->reportInput($worker));
    }

    private function snapshot(array $filters = []): array
    {
        return $filters + [
            'population_scope' => 'current_snapshot', 'period_month' => $this->asOf->month,
            'period_year' => $this->asOf->year, 'report_status' => 'all',
        ];
    }

    private function assertParity(array $filters, ?string $htmlText = null): TestResponse
    {
        $api = $this->get(route(self::API, $filters))->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $web = $this->get(route(self::WEB, $filters))->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $paginator = $web->viewData('groups');
        $this->assertSame($paginator->total(), $api->json('meta.total'));
        $this->assertSame($paginator->currentPage(), $api->json('meta.current_page'));
        $this->assertSame($paginator->perPage(), $api->json('meta.per_page'));
        $this->assertSame($web->viewData('scope'), $api->json('scope'));
        $this->assertSame($web->viewData('filters'), $api->json('filters'));
        $apiItems = $api->json('data');
        $webItems = $paginator->items();
        $this->assertCount(count($webItems), $apiItems);
        foreach ($webItems as $index => $item) {
            if (is_float($item['completeness_percentage']) && fmod($item['completeness_percentage'], 1.0) === 0.0) {
                $item['completeness_percentage'] = (int) $item['completeness_percentage'];
            }
            $jsonItem = $apiItems[$index];
            ksort($item);
            ksort($jsonItem);
            $this->assertSame($item, $jsonItem);
        }
        if (($filters['population_scope'] ?? null) === 'current_snapshot') {
            $api->assertJsonPath('scope.as_of', $this->asOf->toIso8601String());
        }
        $apiLink = $api->json('links.prev') ?? $api->json('links.next');
        $webLink = $paginator->previousPageUrl() ?? $paginator->nextPageUrl();
        if ($apiLink !== null) {
            $this->assertSame(route(self::API, [], false), parse_url($apiLink, PHP_URL_PATH));
            $this->assertSame(route(self::WEB, [], false), parse_url($webLink, PHP_URL_PATH));
            parse_str(parse_url($apiLink, PHP_URL_QUERY), $apiParameters);
            parse_str(parse_url($webLink, PHP_URL_QUERY), $webParameters);
            $this->assertSame($apiParameters, $webParameters);
            $this->assertEmpty(array_diff(array_keys($apiParameters), ['q', 'period_month', 'period_year', 'report_status', 'population_scope', 'page', 'per_page']));
        }
        if ($htmlText !== null) {
            $web->assertSeeText($htmlText);
        }

        return $api;
    }

    private function expectedGroup(CompanyProfile $company, string $status, array $counts, string $completeness, int $percent): array
    {
        [$recorded, $distinct, $expected, $covered, $missing] = $counts;

        return [
            'company_profile_id' => $company->id,
            'company_name' => $company->company_name,
            'period_month' => $this->asOf->month,
            'period_year' => $this->asOf->year,
            'period_label' => 'Desember 2026',
            'report_existence_status' => $status,
            'recorded_report_count' => $recorded,
            'distinct_reported_worker_count' => $distinct,
            'expected_worker_count' => $expected,
            'covered_worker_count' => $covered,
            'missing_worker_count' => $missing,
            'reporting_completeness_status' => $completeness,
            'completeness_percentage' => $percent,
            'data_quality_flags' => [],
        ];
    }

    private function domainRows(): array
    {
        return collect(['hired_workers', 'salary_reports'])->mapWithKeys(fn (string $table) => [
            $table => DB::table($table)->orderBy('id')->get()->map(fn (object $row) => (array) $row)->all(),
        ])->all();
    }
}
