<?php

namespace Tests\Feature;

use App\Models\CompanyProfile;
use App\Models\HiredWorker;
use App\Models\JobApplication;
use App\Models\JobPosting;
use App\Models\JobseekerProfile;
use App\Models\SalaryReport;
use App\Models\User;
use App\Services\SalaryComplianceAccessPolicy;
use App\Services\SalaryComplianceComparisonContextPolicy;
use App\Services\SalaryComplianceLocationProvider;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Tests\Support\MinimumWageFixture;
use Tests\TestCase;

class GovernmentSalaryComplianceMonitoringIntegrationTest extends TestCase
{
    private const CONNECTION = 'salary_compliance_integration_testing';

    private const COMPLIANCE = 'government.salary-compliance-monitoring';

    private const REPORTING = 'government.salary-report-monitoring';

    private const PERIOD = ['period_year' => 2025, 'period_month' => 12];

    private const LEGACY = '3141592.65';

    private const PRIVATE_NAME = 'Private Producer Worker Sentinel';

    private const PRIVATE_EMAIL = 'private-producer-worker@example.test';

    private const PRIVATE_NIK = '1009008007006005';

    private const PRIVATE_PHONE = '081290080070';

    protected function setUp(): void
    {
        parent::setUp();
        if (! $this->app->environment('testing') || $this->app->configurationIsCached()) {
            throw new RuntimeException('Salary compliance integration requires uncached testing configuration.');
        }

        config([
            'database.default' => self::CONNECTION,
            'database.connections.'.self::CONNECTION => [
                'driver' => 'sqlite', 'database' => ':memory:', 'foreign_key_constraints' => true,
            ],
            'session.driver' => 'array',
            'cache.default' => 'array',
            'salary_compliance_monitoring.enabled' => true,
            'salary_report_monitoring.snapshot_enabled' => false,
            'salary_report_monitoring.review_indicator_enabled' => false,
        ]);
        $connection = DB::connection();
        $this->assertSame(self::CONNECTION, $connection->getName());
        $this->assertSame('sqlite', $connection->getDriverName());
        $this->assertSame(':memory:', $connection->getDatabaseName());
        $this->assertEmpty($connection->getConfig('url'));
        $this->assertSame(1, (int) $connection->selectOne('PRAGMA foreign_keys')->foreign_keys);
        $this->beforeApplicationDestroyed(fn () => DB::purge(self::CONNECTION));

        foreach ([
            '0001_01_01_000000_create_users_table.php',
            '2026_11_06_073058_create_sikerja_table.php',
            '2026_12_02_000001_create_minimum_wage_benchmarks_table.php',
        ] as $file) {
            (require database_path('migrations/'.$file))->up();
        }

        $this->travelTo(CarbonImmutable::parse('2026-01-15 10:00:00', 'Asia/Jakarta'));
    }

    protected function tearDown(): void
    {
        try {
            $this->travelBack();
        } finally {
            parent::tearDown();
        }
    }

    public function test_company_posts_reach_both_surfaces_with_exact_comparison_for_the_reported_period(): void
    {
        Storage::fake('local');
        $owner = $this->company();
        $outside = $this->company('Outside Company Sentinel');
        $outside->update(['city' => 'Other Synthetic City', 'province' => 'Other Synthetic Province']);
        $this->legacy($owner);
        $workers = [];
        $reports = [];
        foreach (['4500000.00', '5000000.00', '5500000.00'] as $index => $amount) {
            $worker = $this->registerWorker($owner, $index === 0);
            $workers[] = $worker;
            $reports[] = $this->submit($owner, $worker, $amount, $index === 0, self::LEGACY);
        }
        $this->assertNotNull($workers[0]->contract_file);
        $this->assertNotNull($reports[0]->payment_proof_file);
        Storage::disk('local')->assertExists([$workers[0]->contract_file, $reports[0]->payment_proof_file]);

        $this->submit($outside, $this->registerWorker($outside), '8765432.10');
        $this->actingAs($owner->user)->patch(route('company.workers.status.update', $workers[0]), [
            'employment_status' => HiredWorker::STATUS_SELESAI,
        ])->assertRedirect(route('company.workers.index'))->assertSessionHas('status');
        $this->assertSame(HiredWorker::STATUS_SELESAI, $workers[0]->fresh()->employment_status);

        $this->benchmark();
        $this->benchmark([
            'year' => 2026, 'effective_from' => '2026-01-01', 'effective_until' => '2027-01-01',
            'amount' => '6000000.00', 'source_document_number' => 'SYNTHETIC-JANUARY-DOCUMENT',
        ]);
        $this->government($owner);
        $this->locations(...$workers);
        $this->approve([$owner->id, $outside->id]);

        $before = $this->domainRows();
        [$api, $web] = $this->readCompliance();
        $api->assertJsonPath('meta.total', 3);
        foreach ([
            ['4500000.00', 'below_standard', '-500000.00'],
            ['5000000.00', 'equal_to_standard', '0.00'],
            ['5500000.00', 'above_standard', '500000.00'],
        ] as $index => [$reported, $status, $difference]) {
            $api->assertJsonPath("data.$index.company_name", $owner->company_name)
                ->assertJsonPath("data.$index.period_month", 12)->assertJsonPath("data.$index.period_year", 2025)
                ->assertJsonPath("data.$index.period_label", 'Desember 2025')
                ->assertJsonPath("data.$index.reported_amount", $reported)->assertJsonPath("data.$index.currency", 'IDR')
                ->assertJsonPath("data.$index.report_data_status", 'available')->assertJsonPath("data.$index.recorded_report_count", 1)
                ->assertJsonPath("data.$index.comparison_location.region_key", MinimumWageFixture::KEY)
                ->assertJsonPath("data.$index.location_resolution_status", 'verified')->assertJsonPath("data.$index.wage_type", 'UMK')
                ->assertJsonPath("data.$index.minimum_wage_amount", '5000000.00')
                ->assertJsonPath("data.$index.standard_effective_period", ['from' => '2025-12-01', 'until' => '2026-01-01'])
                ->assertJsonPath("data.$index.standard_source_reference.document_number", 'SYNTHETIC-DECEMBER-DOCUMENT')
                ->assertJsonPath("data.$index.standard_source_reference.issuer", 'Synthetic test fixture')
                ->assertJsonPath("data.$index.comparison_status", $status)->assertJsonPath("data.$index.difference_amount", $difference)
                ->assertJsonPath("data.$index.reason_codes", []);
        }
        $web->assertSeeTextInOrder(['−Rp500.000,00', 'Rp0,00', '+Rp500.000,00'])
            ->assertSeeText('Indikasi di bawah standar')->assertSeeText('Nominal sama dengan standar')
            ->assertSeeText('Nominal di atas standar')->assertSeeText('Hasil bukan keputusan pelanggaran.');
        foreach ([$api, $web] as $response) {
            $this->assertPrivateProjection($response, [$workers[0]->contract_file, $reports[0]->payment_proof_file]);
            $response->assertDontSee('SYNTHETIC-JANUARY-DOCUMENT');
        }
        $this->assertSame($before, $this->domainRows());

        $this->newSession($outside->user);
        $this->getJson(route(self::COMPLIANCE.'.api.index'))->assertForbidden()->assertDontSee('4500000.00');
        $this->get(route(self::COMPLIANCE.'.index'))->assertForbidden()->assertDontSeeText('Rp4.500.000,00');
        $this->assertSame($before, $this->domainRows());
    }

    public function test_unavailable_comparison_and_approval_changes_leave_the_same_report_recorded_in_pbi_343(): void
    {
        $owner = $this->company();
        $this->legacy($owner);
        $worker = $this->registerWorker($owner);
        $this->submit($owner, $worker, '4500000.00', legacySnapshot: self::LEGACY);
        $this->government($owner);
        $this->locations($worker);
        $this->approve([$owner->id]);

        $before = $this->domainRows();
        [$api, $web] = $this->readCompliance();
        $api->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.reported_amount', '4500000.00')
            ->assertJsonPath('data.0.minimum_wage_amount', null)->assertJsonPath('data.0.comparison_status', 'unavailable')
            ->assertJsonPath('data.0.difference_amount', null)->assertJsonPath('data.0.reason_codes', ['minimum_wage_not_found']);
        $web->assertSeeText('Tidak dapat dibandingkan')->assertSeeText('Standar pembanding belum tersedia')
            ->assertSeeText('Hasil bukan keputusan pelanggaran.')->assertDontSeeText('Rp3.141.592,65');
        $this->assertSame(2, substr_count($web->getContent(), 'aria-hidden="true">—</span>'));
        $recorded = $this->readRecorded($owner);
        $this->assertSame($before, $this->domainRows());

        $this->benchmark();
        $this->locations();
        $before = $this->domainRows();
        [$api, $web] = $this->readCompliance();
        $api->assertJsonPath('data.0.comparison_location', null)->assertJsonPath('data.0.minimum_wage_amount', null)
            ->assertJsonPath('data.0.comparison_status', 'unavailable')->assertJsonPath('data.0.difference_amount', null)
            ->assertJsonPath('data.0.reason_codes', ['missing_work_location']);
        $web->assertSeeText('Lokasi kerja belum tersedia')->assertDontSeeText($owner->city)
            ->assertDontSeeText('Synthetic Posting Location')->assertDontSeeText('Synthetic Worker Domicile');
        $this->assertSame($recorded, $this->readRecorded($owner));

        $this->locations($worker);
        [$api] = $this->readCompliance();
        $api->assertJsonPath('data.0.comparison_status', 'below_standard')
            ->assertJsonPath('data.0.difference_amount', '-500000.00');
        $this->assertSame($recorded, $this->readRecorded($owner));

        $this->approve(null);
        [$api, $web] = $this->readCompliance();
        $api->assertJsonPath('data.0.minimum_wage_amount', '5000000.00')->assertJsonPath('data.0.comparison_status', 'unavailable')
            ->assertJsonPath('data.0.difference_amount', null)->assertJsonPath('data.0.reason_codes', ['comparison_context_not_approved']);
        $web->assertSeeText('Konteks perbandingan belum disetujui')->assertDontSeeText('−Rp500.000,00');
        $this->assertSame($recorded, $this->readRecorded($owner));
        $this->assertSame($before, $this->domainRows());
    }

    public function test_producer_rejects_invalid_submissions_and_duplicate_without_changing_consumer_population(): void
    {
        $owner = $this->company();
        $worker = $this->registerWorker($owner);
        $this->submit($owner, $worker, '4500000.00');
        $before = $this->domainRows();

        foreach ([
            [['reported_amount' => '0.99', 'period_month' => 11], 'reported_amount'],
            [['reported_amount' => 'not-a-number', 'period_month' => 11], 'reported_amount'],
            [['period_month' => 13], 'period_month'],
        ] as [$overrides, $invalidField]) {
            $this->postJson(route('company.salaries.store'), $overrides + $this->salaryInput($worker, '100.00'))
                ->assertUnprocessable()->assertJsonValidationErrors([$invalidField]);
        }
        $this->from(route('company.salaries.index'))->post(route('company.salaries.store'), $this->salaryInput($worker, '9800000.00'))
            ->assertRedirect(route('company.salaries.index'))->assertSessionHas('error');
        $this->assertSame($before, $this->domainRows());

        $this->government($owner);
        [$api] = $this->readCompliance([]);
        $api->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.reported_amount', '4500000.00')
            ->assertJsonPath('data.0.recorded_report_count', 1)->assertJsonPath('data.0.period_month', 12);
        $this->readRecorded($owner, []);
        $this->assertSame($before, $this->domainRows());
    }

    public function test_producer_persists_one_cent_and_blade_renders_the_exact_difference(): void
    {
        $owner = $this->company();
        $worker = $this->registerWorker($owner);
        $report = $this->submit($owner, $worker, '5000000.01');
        $this->assertSame('5000000.01', $report->reported_amount);
        $this->benchmark();
        $this->government($owner);
        $this->locations($worker);
        $this->approve([$owner->id]);
        $before = $this->domainRows();

        [$api, $web] = $this->readCompliance();
        $api->assertJsonPath('data.0.reported_amount', '5000000.01')
            ->assertJsonPath('data.0.minimum_wage_amount', '5000000.00')
            ->assertJsonPath('data.0.comparison_status', 'above_standard')->assertJsonPath('data.0.difference_amount', '0.01');
        $web->assertSeeText('Rp5.000.000,01')->assertSeeText('+Rp0,01');
        $this->assertSame($before, $this->domainRows());
    }

    private function company(string $name = 'Synthetic Producer Company'): CompanyProfile
    {
        return CompanyProfile::factory()->create([
            'company_name' => $name, 'province' => 'Synthetic Company Province', 'city' => 'Synthetic Company City',
        ]);
    }

    private function registerWorker(CompanyProfile $company, bool $privateFiles = false): HiredWorker
    {
        $jobseeker = JobseekerProfile::factory()->create([
            'address' => 'Synthetic Worker Domicile',
            ...($privateFiles ? [
                'nik' => self::PRIVATE_NIK,
                'user_id' => User::factory()->create([
                    'role' => 'pencari_kerja', 'name' => self::PRIVATE_NAME, 'email' => self::PRIVATE_EMAIL, 'phone' => self::PRIVATE_PHONE,
                ])->id,
            ] : []),
        ]);
        $application = JobApplication::factory()->create([
            'job_posting_id' => JobPosting::factory()->published()->for($company, 'company')
                ->create(['location' => 'Synthetic Posting Location'])->id,
            'jobseeker_profile_id' => $jobseeker->id, 'status' => JobApplication::STATUS_DITERIMA,
        ]);
        $this->actingAs($company->user)->post(route('company.workers.store'), [
            'job_application_id' => $application->id, 'position' => 'PRIVATE-POSITION-SENTINEL',
            'agreed_salary' => '8800000.00', 'start_date' => '2025-11-01', 'employment_status' => HiredWorker::STATUS_AKTIF,
            ...($privateFiles ? ['contract_file' => UploadedFile::fake()->create('private-contract.pdf', 8, 'application/pdf')] : []),
        ])->assertRedirect(route('company.workers.index'))->assertSessionHas('status')->assertSessionHasNoErrors();
        $worker = HiredWorker::where('job_application_id', $application->id)->sole();
        $this->assertEquals($company->id, $worker->company_profile_id);
        $this->assertEquals($application->id, $worker->job_application_id);
        $this->assertEquals($jobseeker->id, $worker->jobseeker_profile_id);

        return $worker;
    }

    private function submit(
        CompanyProfile $owner,
        HiredWorker $worker,
        string $amount,
        bool $proof = false,
        ?string $legacySnapshot = null,
    ): SalaryReport
    {
        $response = $this->actingAs($owner->user)->post(route('company.salaries.store'), $this->salaryInput($worker, $amount) + (
            $proof ? ['payment_proof_file' => UploadedFile::fake()->create('private-proof.pdf', 8, 'application/pdf')] : []
        ))->assertRedirect(route('company.salaries.index'))->assertSessionHas('status')->assertSessionHasNoErrors();

        if ($proof) {
            $response->assertSessionHas('status', fn ($flash) => str_contains($flash, self::PRIVATE_NAME));
        }
        $report = SalaryReport::where('hired_worker_id', $worker->id)->sole();
        $this->assertEquals($owner->id, $report->company_profile_id);
        $this->assertEquals($worker->id, $report->hired_worker_id);
        $this->assertSame(self::PERIOD['period_year'], $report->period_year);
        $this->assertSame(self::PERIOD['period_month'], $report->period_month);
        $this->assertSame($amount, $report->reported_amount);
        $this->assertSame('2026-01-09', $report->payment_date->toDateString());
        $this->assertSame('2026-01', $report->created_at->format('Y-m'));
        $this->assertSame($legacySnapshot, $report->minimum_wage_snapshot);

        return $report;
    }

    private function salaryInput(HiredWorker $worker, string $amount): array
    {
        return self::PERIOD + ['hired_worker_id' => $worker->id, 'reported_amount' => $amount, 'payment_date' => '2026-01-09'];
    }

    private function legacy(CompanyProfile $owner): void
    {
        DB::table('regional_minimum_wages')->insert([
            'province' => $owner->province, 'city' => $owner->city, 'year' => 2025, 'amount' => self::LEGACY,
        ]);
    }

    private function benchmark(array $overrides = []): void
    {
        DB::table('minimum_wage_benchmarks')->insert(MinimumWageFixture::row($overrides + [
            'year' => 2025, 'effective_from' => '2025-12-01', 'effective_until' => '2026-01-01', 'amount' => '5000000.00',
            'source_document_number' => 'SYNTHETIC-DECEMBER-DOCUMENT', 'verified_by' => 'PRIVATE-VERIFIER-SENTINEL',
        ]));
    }

    private function government(CompanyProfile $scope): void
    {
        $this->newSession(User::factory()->make(['role' => 'pemerintah', 'is_active' => true]));
        $this->mock(SalaryComplianceAccessPolicy::class)->shouldReceive('grant')->andReturn([
            'company_ids' => [$scope->id], 'wage_type' => 'UMK', 'report_currency' => 'IDR',
        ]);
    }

    private function newSession(User $user): void
    {
        $session = $this->app['session']->driver();
        $oldId = $session->getId();
        $session->invalidate();
        $this->assertNotSame($oldId, $session->getId());
        $this->assertFalse($session->has('status'));
        $this->assertFalse($session->has('error'));
        $this->app['auth']->forgetGuards();
        $this->actingAs($user);
    }

    private function locations(HiredWorker ...$workers): void
    {
        $contexts = [];
        foreach ($workers as $worker) {
            $contexts[$worker->id.':2025:12'] = [MinimumWageFixture::location([
                'location_evidence_reference' => 'PRIVATE-LOCATION-EVIDENCE-SENTINEL',
            ])];
        }
        $this->mock(SalaryComplianceLocationProvider::class)->shouldReceive('forGroups')
            ->andReturnUsing(fn (array $groups) => array_intersect_key($contexts, $groups));
    }

    private function approve(?array $companies): void
    {
        $this->mock(SalaryComplianceComparisonContextPolicy::class)->shouldReceive('approval')->andReturn(
            $companies === null ? null : [
                'mode' => 'general_numeric', 'report_basis' => 'reported_paid_amount',
                'benchmark_basis' => 'monthly_general_benchmark', 'currency' => 'IDR',
                'wage_types' => ['UMK'], 'company_ids' => $companies, 'period_from' => '2025-12',
                'period_until' => '2025-12', 'can_view_derived' => true,
            ],
        );
    }

    private function readCompliance(array $filters = self::PERIOD): array
    {
        $api = $this->getJson(route(self::COMPLIANCE.'.api.index', $filters))->assertOk();
        $web = $this->get(route(self::COMPLIANCE.'.index', $filters))->assertOk();
        $groups = $web->viewData('groups');
        $this->assertSame($api->json('meta.total'), $groups->total());
        $this->assertSame($api->json('data'), $groups->items());
        $this->assertStringContainsString('no-store', $api->headers->get('Cache-Control'));
        $this->assertStringContainsString('no-store', $web->headers->get('Cache-Control'));

        return [$api, $web];
    }

    private function readRecorded(CompanyProfile $owner, array $period = self::PERIOD): array
    {
        $filters = $period + ['q' => $owner->company_name];
        $api = $this->getJson(route(self::REPORTING.'.api.index', $filters))->assertOk()
            ->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.report_existence_status', 'recorded')
            ->assertJsonPath('data.0.recorded_report_count', 1)->assertJsonMissingPath('data.0.comparison_status');
        $this->get(route(self::REPORTING.'.index', $filters))->assertOk()->assertSeeText($owner->company_name)
            ->assertSeeText('Laporan tercatat');

        return $api->json('data.0');
    }

    private function assertPrivateProjection(TestResponse $response, array $privatePaths): void
    {
        foreach ([
            self::PRIVATE_NAME, self::PRIVATE_NIK, self::PRIVATE_EMAIL, self::PRIVATE_PHONE, 'PRIVATE-POSITION-SENTINEL',
            'PRIVATE-LOCATION-EVIDENCE-SENTINEL', 'PRIVATE-VERIFIER-SENTINEL', 'Outside Company Sentinel',
            '8765432.10', 'Rp8.765.432,10', self::LEGACY, 'Rp3.141.592,65', 'hired_worker_id', 'salary_report_id',
            'company_ids', 'can_view_derived', 'verified_by', 'minimum_wage_snapshot', 'legal_compliance', 'sanction',
            ...$privatePaths,
        ] as $secret) {
            $response->assertDontSee($secret);
        }
    }

    private function domainRows(): array
    {
        return array_map(static fn (string $table) => DB::table($table)->orderBy('id')->get()
            ->map(static fn (object $row) => (array) $row)->all(), [
                'salary_reports', 'hired_workers', 'minimum_wage_benchmarks', 'regional_minimum_wages',
            ]);
    }
}
