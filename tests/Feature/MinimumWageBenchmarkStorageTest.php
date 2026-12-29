<?php

namespace Tests\Feature;

use App\Models\CompanyProfile;
use App\Models\HiredWorker;
use App\Models\JobseekerProfile;
use App\Models\MinimumWageBenchmark;
use App\Models\SalaryReport;
use App\Services\MinimumWageResolver;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\Support\MinimumWageFixture as Fixture;
use Tests\TestCase;

class MinimumWageBenchmarkStorageTest extends TestCase
{
    private const TABLE = 'minimum_wage_benchmarks';

    private const CONNECTION = 'minimum_wage_testing';

    private Migration $migration;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        if (! $this->app->environment('testing') || $this->app->configurationIsCached()) {
            throw new \RuntimeException('Benchmark migration requires uncached testing configuration.');
        }

        config([
            'database.default' => self::CONNECTION,
            'database.connections.'.self::CONNECTION => [
                'driver' => 'sqlite', 'database' => ':memory:', 'foreign_key_constraints' => true,
            ],
            'session.driver' => 'array',
            'cache.default' => 'array',
        ]);

        $connection = DB::connection();
        $this->assertSame(self::CONNECTION, $connection->getName());
        $this->assertSame('sqlite', $connection->getDriverName());
        $this->assertSame(':memory:', $connection->getDatabaseName());
        $this->assertEmpty($connection->getConfig('url'));
        $this->beforeApplicationDestroyed(fn () => DB::purge(self::CONNECTION));
        $this->migration = require database_path('migrations/2026_12_02_000001_create_minimum_wage_benchmarks_table.php');
    }

    public function test_schema_and_null_city_unique_constraint(): void
    {
        $this->migration->up();
        $this->assertTrue(Schema::hasColumns(self::TABLE, [
            ...array_keys(Fixture::row()), 'id', 'supersedes_id', 'created_at', 'updated_at',
        ]));
        $this->assertSame(['id'], collect(Schema::getIndexes(self::TABLE))->firstWhere('primary', true)['columns']);
        $this->assertTrue(Schema::hasIndex(self::TABLE, ['wage_type', 'region_key', 'effective_from', 'version'], 'unique'));

        $id = $this->insert(Fixture::province());
        $this->assertNull(MinimumWageBenchmark::findOrFail($id)->city_code);
        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('UNIQUE constraint failed');
        $this->insert(Fixture::province());
    }

    public function test_versions_foreign_key_and_default_verification(): void
    {
        $this->migration->up();
        $umpId = $this->insert(Fixture::province());
        $first = $this->insert(['effective_until' => '2026-07-01']);
        $this->insert(['version' => 2]); // Same start is representable.
        $second = MinimumWageBenchmark::create(array_diff_key(Fixture::row([
            'effective_from' => '2026-07-01', 'version' => 2, 'supersedes_id' => $first,
        ]), array_flip(['verification_status', 'verified_at', 'verified_by'])))->refresh();

        $this->assertSame('UMP', MinimumWageBenchmark::findOrFail($umpId)->wage_type);
        $this->assertSame(2, $second->version);
        $this->assertSame($first, $second->supersedes->id);
        $this->assertSame('2026-07-01', $second->effective_from->toDateString());
        $this->assertSame('1234.56', $second->amount);
        $this->assertSame('unverified', $second->verification_status);
        $this->assertNull($second->verified_at);
        $this->assertNull($second->verified_by);
        $this->assertFalse($second->isFillable('verification_status'));
        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('FOREIGN KEY constraint failed');
        MinimumWageBenchmark::findOrFail($first)->delete();
    }

    public function test_exact_lookup_keeps_conflicts_and_validates_raw_amount_before_cast(): void
    {
        $this->migration->up();
        $first = $this->insert();
        $this->insert(Fixture::province());
        $this->insert(['region_key' => 'regency:TEST-01:TEST-001', 'administrative_region_type' => 'regency']);
        $future = $this->insert(['year' => 2027, 'effective_from' => '2027-01-01', 'effective_until' => '2028-01-01']);
        $past = $this->insert(['year' => 2025, 'effective_from' => '2025-01-01', 'effective_until' => '2026-01-01']);
        $resolver = new MinimumWageResolver;
        $query = $resolver->candidates('UMK', Fixture::KEY, 2026);
        $rows = $query->get();
        $this->assertEqualsCanonicalizing([$first, $future, $past], $rows->modelKeys());
        $this->assertSame('1234.56', $resolver->resolve(Fixture::location(), 6, 2026, 'UMK', $rows)['amount']);

        DB::table(self::TABLE)->where('id', $first)->update(['amount' => '1234.567']);
        $rows = $query->get();
        $this->assertSame('1234.57', $rows->find($first)->amount);
        $this->assertSame(['invalid_minimum_wage'], $resolver->resolve(
            Fixture::location(), 6, 2026, 'UMK', $rows,
        )['reason_codes']);

        DB::table(self::TABLE)->where('id', $first)->update(['amount' => '1234.56']);
        $this->insert(['version' => 2, 'amount' => '1337.89', 'verification_status' => 'unverified']);
        $rows = $query->get();
        $before = $rows->map->getRawOriginal()->all();
        $this->assertSame(['ambiguous_minimum_wage'], $resolver->resolve(
            Fixture::location(), 6, 2026, 'UMK', $rows,
        )['reason_codes']);
        $this->assertSame($before, $query->get()->map->getRawOriginal()->all());
    }

    public function test_retrieval_retains_conflicts_with_incorrect_year_and_invalid_effective_dates(): void
    {
        $this->migration->up();
        $this->insert();
        $conflict = $this->insert(['year' => 2025, 'version' => 2, 'verification_status' => 'unverified']);
        $resolver = new MinimumWageResolver;
        $query = $resolver->candidates('UMK', Fixture::KEY, 2026);

        foreach ([
            ['effective_from' => '2026-01-01', 'effective_until' => '2027-01-01'],
            ['effective_from' => '2025-02-30', 'effective_until' => '2026-01-01'],
            ['effective_from' => '2025-01-01', 'effective_until' => null],
        ] as $changes) {
            DB::table(self::TABLE)->where('id', $conflict)->update($changes);
            $rows = $query->get();
            $this->assertContains($conflict, $rows->modelKeys());
            $this->assertSame(['invalid_minimum_wage'], $resolver->resolve(
                Fixture::location(), 6, 2026, 'UMK', $rows,
            )['reason_codes']);
        }
    }

    public function test_legacy_rows_and_company_snapshot_are_isolated_across_forward_and_rollback(): void
    {
        foreach (['0001_01_01_000000_create_users_table.php', '2026_11_06_073058_create_sikerja_table.php'] as $file) {
            (require database_path('migrations/'.$file))->up();
        }

        $owner = CompanyProfile::factory()->create([
            'province' => 'Synthetic Province', 'city' => 'Synthetic City',
        ]);
        $worker = HiredWorker::create([
            'company_profile_id' => $owner->id,
            'jobseeker_profile_id' => JobseekerProfile::factory()->create()->id,
            'position' => 'Synthetic position',
            'agreed_salary' => '2000.00',
            'start_date' => '2026-01-01',
            'employment_status' => HiredWorker::STATUS_AKTIF,
        ]);
        DB::table('regional_minimum_wages')->insert([
            'province' => $owner->province, 'city' => $owner->city, 'year' => 2026, 'amount' => '987.65',
        ]);
        $legacyBefore = (array) DB::table('regional_minimum_wages')->sole();
        $this->submitSalary($owner, $worker, 5);
        $before = SalaryReport::query()->sole();
        $this->assertSame('987.65', $before->minimum_wage_snapshot);

        $this->migration->up();
        $this->assertSame($legacyBefore, (array) DB::table('regional_minimum_wages')->sole());
        $resolver = new MinimumWageResolver;
        $query = $resolver->candidates('UMK', Fixture::KEY, 2026);
        $this->assertSame(['minimum_wage_not_found'], $resolver->resolve(
            Fixture::location(), 5, 2026, 'UMK', $query->get(),
        )['reason_codes']);
        $benchmark = $this->insert(['effective_until' => '2026-07-01']);
        $this->insert(['effective_from' => '2026-07-01', 'version' => 2, 'supersedes_id' => $benchmark]);
        $this->assertSame('1234.56', $resolver->resolve(Fixture::location(), 5, 2026, 'UMK', $query->get())['amount']);

        $this->submitSalary($owner, $worker, 6);
        $this->assertSame('987.65', SalaryReport::where('period_month', 6)->sole()->minimum_wage_snapshot);
        $reports = SalaryReport::orderBy('id')->get()->map->getRawOriginal()->all();

        $this->migration->down();
        $this->assertFalse(Schema::hasTable(self::TABLE));
        $this->assertSame($legacyBefore, (array) DB::table('regional_minimum_wages')->sole());
        $this->assertSame($before->getRawOriginal(), $before->fresh()->getRawOriginal());
        $this->assertSame($reports, SalaryReport::orderBy('id')->get()->map->getRawOriginal()->all());
    }

    public function test_database_failure_propagates_to_caller(): void
    {
        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('no such table: minimum_wage_benchmarks');
        (new MinimumWageResolver)->candidates('UMK', Fixture::KEY, 2026)->get();
    }

    private function insert(array $overrides = []): int
    {
        return DB::table(self::TABLE)->insertGetId(Fixture::row($overrides));
    }

    private function submitSalary(CompanyProfile $owner, HiredWorker $worker, int $month): void
    {
        $this->actingAs($owner->user)->post(route('company.salaries.store'), [
            'hired_worker_id' => $worker->id,
            'period_year' => 2026,
            'period_month' => $month,
            'reported_amount' => '2000.00',
            'payment_date' => '2020-01-01',
            'payment_proof_file' => UploadedFile::fake()->create('bukti-gaji.pdf', 8, 'application/pdf'),
        ])->assertRedirect(route('company.salaries.index'))->assertSessionHasNoErrors();
    }
}
