<?php

namespace Tests\Feature;

use App\Models\WorkerComplaint;
use App\Models\WorkerComplaintHistory;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\MassAssignmentException;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Filesystem\FilesystemManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class WorkerComplaintStorageTest extends TestCase
{
    private const CONNECTION = 'worker_complaint_testing';

    private const COMPLAINTS = 'worker_complaints';

    private const HISTORIES = 'worker_complaint_histories';

    private Migration $versionMigration;

    private Migration $historyMigration;

    private int $reporter;

    private int $reporterAccount;

    private int $company;

    private int $companyAccount;

    private int $actor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertTrue($this->app->environment('testing'));
        $this->assertFalse($this->app->configurationIsCached());
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertEmpty(config('database.connections.sqlite.url'));
        $this->assertSame('array', config('session.driver'));
        $this->assertSame('array', config('cache.default'));
        $this->assertFalse(config('salary_compliance_monitoring.enabled'));
        $this->assertFalse(config('salary_report_monitoring.snapshot_enabled'));
        $this->assertFalse(config('salary_report_monitoring.review_indicator_enabled'));

        config([
            'database.default' => self::CONNECTION,
            'database.connections.'.self::CONNECTION => [
                'driver' => 'sqlite',
                'database' => ':memory:',
                'foreign_key_constraints' => true,
            ],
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
            '2026_11_17_000001_create_company_inspections_table.php',
        ] as $file) {
            (require database_path('migrations/'.$file))->up();
        }

        $this->versionMigration = require database_path('migrations/2026_12_02_000002_add_version_to_worker_complaints_table.php');
        $this->historyMigration = require database_path('migrations/2026_12_02_000003_create_worker_complaint_histories_table.php');

        $this->reporterAccount = $this->createUser('pencari_kerja');
        $this->companyAccount = $this->createUser('perusahaan');
        $this->actor = $this->createUser('pemerintah');
        $this->reporter = DB::table('jobseeker_profiles')->insertGetId(['user_id' => $this->reporterAccount]);
        $this->company = DB::table('company_profiles')->insertGetId([
            'user_id' => $this->companyAccount,
            'company_name' => 'Synthetic company',
        ]);
    }

    public function test_upgrade_rollback_and_upgrade_preserve_all_legacy_columns_and_constraints(): void
    {
        $known = $this->createComplaint('KNOWN', [
            'status' => 'mediasi', 'handled_by' => $this->actor, 'created_at' => '2026-11-20 09:00:00',
        ]);
        $this->createComplaint('LEGACY', [
            'status' => 'legacy_status', 'complaint_type' => 'legacy_type', 'handled_by' => null,
        ]);
        $columns = Schema::getColumnListing(self::COMPLAINTS);
        $original = $this->complaintSnapshot($columns);

        $this->migrateFoundation();
        $this->assertSame(array_merge($columns, ['version']), Schema::getColumnListing(self::COMPLAINTS));
        $this->assertSame($original, $this->complaintSnapshot($columns));
        $this->assertSame([1, 1], DB::table(self::COMPLAINTS)->orderBy('id')->pluck('version')->all());
        $this->assertDatabaseCount(self::HISTORIES, 0);
        $this->assertExistingConstraints();
        $this->createHistory($known);

        $this->historyMigration->down();
        $this->versionMigration->down();
        $this->assertFalse(Schema::hasTable(self::HISTORIES));
        $this->assertSame($columns, Schema::getColumnListing(self::COMPLAINTS));
        $this->assertSame($original, $this->complaintSnapshot($columns));
        $this->assertExistingConstraints();

        $this->migrateFoundation();
        $this->assertSame(array_merge($columns, ['version']), Schema::getColumnListing(self::COMPLAINTS));
        $this->assertSame($original, $this->complaintSnapshot($columns));
        $this->assertSame([1, 1], DB::table(self::COMPLAINTS)->orderBy('id')->pluck('version')->all());
        $this->assertDatabaseCount(self::HISTORIES, 0);
    }

    public function test_version_defaults_and_history_indexes_and_foreign_keys_are_enforced(): void
    {
        $this->migrateFoundation();
        $first = $this->createComplaint('FIRST');
        $second = $this->createComplaint('SECOND');
        $this->assertSame(1, WorkerComplaint::findOrFail($first)->version);
        $this->assertConstraintViolation(
            fn () => $this->createComplaint('NULL-VERSION', ['version' => null]),
            'NOT NULL constraint failed: worker_complaints.version'
        );

        $indexes = collect(Schema::getIndexes(self::HISTORIES))->keyBy('name');
        $this->assertCount(3, $indexes);
        $this->assertTrue($indexes['wch_complaint_version_unique']['unique']);
        $this->assertSame(['worker_complaint_id', 'resulting_version'], $indexes['wch_complaint_version_unique']['columns']);
        $this->assertFalse($indexes['wch_actor_index']['unique']);
        $this->assertSame(['actor_id'], $indexes['wch_actor_index']['columns']);

        $foreignKeys = collect(Schema::getForeignKeys(self::HISTORIES))->keyBy(fn ($key) => $key['columns'][0]);
        $this->assertCount(2, $foreignKeys);
        foreach ([
            'worker_complaint_id' => ['worker_complaints', 'cascade'],
            'actor_id' => ['users', 'set null'],
        ] as $column => [$parent, $onDelete]) {
            $this->assertSame($parent, $foreignKeys[$column]['foreign_table']);
            $this->assertSame(['id'], $foreignKeys[$column]['foreign_columns']);
            $this->assertSame($onDelete, $foreignKeys[$column]['on_delete']);
        }

        $this->createHistory($first);
        $this->createHistory($second, ['actor_id' => null]);
        $this->assertConstraintViolation(
            fn () => $this->createHistory($first),
            'UNIQUE constraint failed: worker_complaint_histories.worker_complaint_id, worker_complaint_histories.resulting_version'
        );
        $this->assertConstraintViolation(fn () => $this->createHistory(PHP_INT_MAX), 'FOREIGN KEY constraint failed');
        $this->assertConstraintViolation(
            fn () => $this->createHistory($first, ['actor_id' => PHP_INT_MAX, 'resulting_version' => 3]),
            'FOREIGN KEY constraint failed'
        );
        $this->assertDatabaseCount(self::HISTORIES, 2);
    }

    public function test_deleting_handler_and_actor_preserves_complaint_and_event_contents(): void
    {
        $this->migrateFoundation();
        $handler = $this->createUser('pemerintah', 'handler');
        $complaint = $this->createComplaint('ATTRIBUTION', ['handled_by' => $handler]);
        $history = $this->createHistory($complaint);
        $original = (array) DB::table(self::HISTORIES)->find($history);

        DB::table('users')->delete($handler);
        $this->assertDatabaseHas(self::COMPLAINTS, ['id' => $complaint, 'handled_by' => null]);
        $this->assertSame($original, (array) DB::table(self::HISTORIES)->find($history));

        DB::table('users')->delete($this->actor);
        $this->assertSame(array_replace($original, ['actor_id' => null]), (array) DB::table(self::HISTORIES)->find($history));
        $this->assertDatabaseHas(self::COMPLAINTS, ['id' => $complaint, 'version' => 1]);
    }

    #[DataProvider('cascadePaths')]
    public function test_complaint_history_cascades_along_existing_delete_paths(string $table, string $key): void
    {
        $this->migrateFoundation();
        $complaint = $this->createComplaint('CASCADE');
        $history = $this->createHistory($complaint);
        $otherReporter = DB::table('jobseeker_profiles')->insertGetId(['user_id' => $this->createUser('pencari_kerja', 'other-reporter')]);
        $otherCompany = DB::table('company_profiles')->insertGetId([
            'user_id' => $this->createUser('perusahaan', 'other-company'),
            'company_name' => 'Other synthetic company',
        ]);
        $other = $this->createComplaint('UNRELATED', ['jobseeker_profile_id' => $otherReporter, 'company_profile_id' => $otherCompany]);
        $otherHistory = $this->createHistory($other);

        DB::table($table)->delete($key === 'complaint' ? $complaint : $this->{$key});

        $this->assertDatabaseMissing(self::COMPLAINTS, ['id' => $complaint]);
        $this->assertDatabaseMissing(self::HISTORIES, ['id' => $history]);
        $this->assertDatabaseHas(self::COMPLAINTS, ['id' => $other]);
        $this->assertDatabaseHas(self::HISTORIES, ['id' => $otherHistory]);
    }

    public static function cascadePaths(): array
    {
        return [
            'complaint' => [self::COMPLAINTS, 'complaint'],
            'reporter profile' => ['jobseeker_profiles', 'reporter'],
            'reporter account' => ['users', 'reporterAccount'],
            'company profile' => ['company_profiles', 'company'],
            'company account' => ['users', 'companyAccount'],
        ];
    }

    public function test_existing_inspection_restricts_deletion_of_company_profile_and_account(): void
    {
        $this->migrateFoundation();
        $complaint = $this->createComplaint('RESTRICTED');
        $history = $this->createHistory($complaint);
        DB::table('company_inspections')->insert([
            'company_profile_id' => $this->company,
            'notes' => 'Synthetic inspection',
            'checked_on' => '2026-11-20',
            'company_snapshot' => '{}',
        ]);

        $this->assertConstraintViolation(fn () => DB::table('company_profiles')->delete($this->company), 'FOREIGN KEY constraint failed');
        $this->assertConstraintViolation(fn () => DB::table('users')->delete($this->companyAccount), 'FOREIGN KEY constraint failed');
        $this->assertDatabaseHas(self::COMPLAINTS, ['id' => $complaint]);
        $this->assertDatabaseHas(self::HISTORIES, ['id' => $history]);
    }

    public function test_models_load_only_their_related_records_without_database_writes_or_storage_access(): void
    {
        $this->migrateFoundation();
        $first = $this->createComplaint('ASSIGNED', ['handled_by' => $this->actor]);
        $second = $this->createComplaint('UNASSIGNED');
        $historyId = $this->createHistory($first);
        $otherHistoryId = $this->createHistory($second, ['actor_id' => null]);
        $original = $this->complaintSnapshot(Schema::getColumnListing(self::COMPLAINTS));
        $events = DB::table(self::HISTORIES)->orderBy('id')->get()->all();
        Storage::swap(Mockery::mock(FilesystemManager::class));

        $connection = DB::connection();
        $connection->enableQueryLog();
        try {
            $complaint = WorkerComplaint::with(['jobseeker', 'company', 'handler', 'histories.actor'])->findOrFail($first);
            $history = $complaint->histories->sole();
            $unassigned = WorkerComplaint::with(['handler', 'histories.actor'])->findOrFail($second);

            $this->assertSame($this->reporter, $complaint->jobseeker->id);
            $this->assertSame($this->company, $complaint->company->id);
            $this->assertSame($this->actor, $complaint->handler->id);
            $this->assertSame($historyId, $history->id);
            $this->assertSame($first, $history->complaint->id);
            $this->assertSame($this->actor, $history->actor->id);
            $this->assertNull($unassigned->handler);
            $this->assertSame($otherHistoryId, $unassigned->histories->sole()->id);
            $this->assertNull($unassigned->histories->sole()->actor);

            $queries = $connection->getQueryLog();
            $this->assertNotEmpty($queries);
            foreach ($queries as $query) {
                $this->assertMatchesRegularExpression('/^select\b/i', $query['query']);
            }
        } finally {
            $connection->disableQueryLog();
        }

        $this->assertSame($original, $this->complaintSnapshot(Schema::getColumnListing(self::COMPLAINTS)));
        $this->assertEquals($events, DB::table(self::HISTORIES)->orderBy('id')->get()->all());
    }

    public function test_models_cast_values_and_preserve_known_and_unknown_strings(): void
    {
        $this->migrateFoundation();
        $statuses = ['masuk', 'diverifikasi', 'mediasi', 'tindak_lanjut', 'selesai', 'ditolak'];
        $types = ['gaji_di_bawah_umr', 'keterlambatan_gaji', 'jam_kerja_berlebih', 'pemutusan_sepihak', 'pelecehan_diskriminasi', 'lainnya'];
        $this->assertSame($statuses, WorkerComplaint::STATUSES);
        $this->assertSame($types, WorkerComplaint::COMPLAINT_TYPES);
        $this->assertSame('status_changed', WorkerComplaintHistory::ACTION_STATUS_CHANGED);
        $this->assertSame('note_added', WorkerComplaintHistory::ACTION_NOTE_ADDED);

        foreach ($statuses as $index => $status) {
            $id = $this->createComplaint('KNOWN-'.$index, ['status' => $status, 'complaint_type' => $types[$index]]);
            $model = WorkerComplaint::findOrFail($id);
            $this->assertSame($status, $model->status);
            $this->assertSame($types[$index], $model->complaint_type);
        }

        $id = $this->createComplaint('UNKNOWN', ['status' => 'legacy_status', 'complaint_type' => 'legacy_type', 'version' => '1']);
        $complaint = WorkerComplaint::findOrFail($id);
        $complaint->title = 'Updated synthetic title';
        $complaint->save();
        $complaint->refresh();
        $this->assertSame('legacy_status', $complaint->status);
        $this->assertSame('legacy_type', $complaint->complaint_type);
        $this->assertSame(1, $complaint->version);
        $this->assertTrue($complaint->usesTimestamps());
        $this->assertNotNull($complaint->updated_at);
        $this->assertDatabaseCount(self::HISTORIES, 0);

        $history = new WorkerComplaintHistory;
        $history->worker_complaint_id = $id;
        $history->actor_id = $this->actor;
        $history->action_type = WorkerComplaintHistory::ACTION_NOTE_ADDED;
        $history->previous_status = 'legacy_status';
        $history->new_status = 'legacy_status';
        $history->resulting_version = '2';
        $history->occurred_at = '2026-12-02 09:10:11';
        $history->save();
        $history->refresh();

        $this->assertSame(2, $history->resulting_version);
        $this->assertInstanceOf(CarbonImmutable::class, $history->occurred_at);
        $this->assertSame('2026-12-02 09:10:11', $history->occurred_at->format('Y-m-d H:i:s'));
        $this->assertFalse($history->usesTimestamps());
        $this->assertArrayNotHasKey('created_at', $history->getAttributes());
        $this->assertArrayNotHasKey('updated_at', $history->getAttributes());
    }

    public function test_models_reject_mass_assignment_and_hide_sensitive_fields_from_serialization(): void
    {
        $this->migrateFoundation();
        $complaint = WorkerComplaint::findOrFail($this->createComplaint('PRIVATE'));
        $history = WorkerComplaintHistory::findOrFail($this->createHistory($complaint->id));

        foreach ([
            [$complaint, ['id', 'jobseeker_profile_id', 'company_profile_id', 'handled_by', 'ticket_number', 'complaint_type',
                'title', 'description', 'evidence_file', 'status', 'handling_notes', 'version', 'created_at', 'updated_at']],
            [$history, array_keys($history->getAttributes())],
        ] as [$model, $attributes]) {
            $this->assertSame(['*'], $model->getGuarded());
            foreach ($attributes as $attribute) {
                try {
                    $model->fill([$attribute => 'untrusted-value']);
                    $this->fail("Unexpected mass assignment of {$attribute}");
                } catch (MassAssignmentException $exception) {
                    $this->assertStringContainsString($attribute, $exception->getMessage());
                }
            }
            $this->assertFalse($model->isDirty());
        }

        foreach ([
            [$complaint, ['description' => 'private-description', 'handling_notes' => 'private-legacy-note', 'evidence_file' => 'private-reference']],
            [$history, ['handling_note' => 'private-event-note']],
        ] as [$model, $hidden]) {
            foreach ($hidden as $field => $value) {
                $this->assertSame($value, $model->{$field});
                $this->assertArrayNotHasKey($field, $model->toArray());
                $this->assertStringNotContainsString($value, $model->toJson());
            }
        }
    }

    private function migrateFoundation(): void
    {
        $this->versionMigration->up();
        $this->historyMigration->up();
    }

    private function complaintSnapshot(array $columns): array
    {
        return DB::table(self::COMPLAINTS)->orderBy('id')->get($columns)->map(fn ($row) => (array) $row)->all();
    }

    private function assertExistingConstraints(): void
    {
        $this->assertConstraintViolation(fn () => $this->createComplaint('KNOWN'), 'UNIQUE constraint failed: worker_complaints.ticket_number');
        foreach (['jobseeker_profile_id', 'company_profile_id', 'handled_by'] as $column) {
            $this->assertConstraintViolation(
                fn () => $this->createComplaint('INVALID-FK', [$column => PHP_INT_MAX]),
                'FOREIGN KEY constraint failed'
            );
        }
    }

    private function assertConstraintViolation(callable $operation, string $message): void
    {
        try {
            $operation();
            $this->fail("Expected constraint violation: {$message}");
        } catch (QueryException $exception) {
            $this->assertSame('23000', $exception->errorInfo[0]);
            $this->assertStringContainsString($message, $exception->errorInfo[2]);
        }
    }

    private function createUser(string $role, ?string $label = null): int
    {
        return DB::table('users')->insertGetId([
            'name' => 'Synthetic user',
            'email' => ($label ?? $role).'@example.test',
            'password' => 'synthetic-fixture',
            'role' => $role,
        ]);
    }

    private function createComplaint(string $ticket, array $overrides = []): int
    {
        return DB::table(self::COMPLAINTS)->insertGetId(array_replace([
            'jobseeker_profile_id' => $this->reporter,
            'company_profile_id' => $this->company,
            'ticket_number' => $ticket,
            'complaint_type' => 'lainnya',
            'title' => 'Synthetic complaint',
            'description' => 'private-description',
            'evidence_file' => 'private-reference',
            'handling_notes' => 'private-legacy-note',
        ], $overrides));
    }

    private function createHistory(int $complaint, array $overrides = []): int
    {
        return DB::table(self::HISTORIES)->insertGetId(array_replace([
            'worker_complaint_id' => $complaint,
            'actor_id' => $this->actor,
            'action_type' => WorkerComplaintHistory::ACTION_STATUS_CHANGED,
            'previous_status' => 'masuk',
            'new_status' => 'diverifikasi',
            'handling_note' => 'private-event-note',
            'resulting_version' => 2,
            'occurred_at' => '2026-12-02 09:10:11',
        ], $overrides));
    }
}
