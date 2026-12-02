<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\WorkerComplaintAccessPolicy;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Filesystem\FilesystemManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Mockery;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class GovernmentWorkerComplaintMonitoringApiTest extends TestCase
{
    use RefreshDatabase;

    private const PATH = '/pemerintah/api/pengaduan-pekerja';

    private int $company;
    private int $otherCompany;
    private int $reporter;
    private int $case;
    private int $otherCase;

    protected function setUp(): void
    {
        parent::setUp();

        $owner = User::factory()->create(['role' => 'perusahaan']);
        $other = User::factory()->create(['role' => 'perusahaan']);
        $reporter = User::factory()->create(['role' => 'pencari_kerja', 'name' => 'REPORTER-SENTINEL']);
        $this->company = DB::table('company_profiles')->insertGetId(['user_id' => $owner->id, 'company_name' => 'Perusahaan Sintetis']);
        $this->otherCompany = DB::table('company_profiles')->insertGetId(['user_id' => $other->id, 'company_name' => 'Perusahaan Sintetis Luar']);
        $this->reporter = DB::table('jobseeker_profiles')->insertGetId(['user_id' => $reporter->id, 'nik' => 'NIK-SENTINEL']);
        $this->case = $this->complaint('SYN-001');
        $this->otherCase = $this->complaint('SYN-002', ['company_profile_id' => $this->otherCompany]);

        Storage::swap(Mockery::mock(FilesystemManager::class));
    }

    #[DataProvider('accessDenials')]
    public function test_access_is_denied_before_validation_or_schema_queries(?string $role, bool $active, bool $enabled, int $status): void
    {
        $this->assertFalse(config('worker_complaint_monitoring.enabled'));
        config(['worker_complaint_monitoring.enabled' => $enabled]);
        if ($role !== null) {
            $this->actingAs(User::factory()->make(['role' => $role, 'is_active' => $active]));
        }

        foreach ([self::PATH, self::PATH.'/malformed'] as $path) {
            $this->rejectWithoutQueries(fn () => $this->get($path.'?unused=PRIVATE-INPUT', ['Accept' => 'text/html']), $status)
                ->assertDontSee('PRIVATE-INPUT');
        }
    }

    public static function accessDenials(): array
    {
        return [
            'guest' => [null, false, true, 401],
            'company' => ['perusahaan', true, true, 403],
            'jobseeker' => ['pencari_kerja', true, true, 403],
            'inactive' => ['pemerintah', false, true, 403],
            'disabled' => ['pemerintah', true, false, 503],
            'default deny' => ['pemerintah', true, true, 403],
        ];
    }

    public function test_http_input_cannot_supply_a_grant_or_override_filters(): void
    {
        $this->government();
        $spoof = ['company_ids' => [$this->company], 'capabilities' => ['read_list', 'read_detail']];
        $this->withSession(['grant' => $spoof]);

        foreach ([self::PATH, self::PATH.'/'.$this->case] as $path) {
            $this->assertSafe($this->call('GET', $path.'?capabilities[]=read_detail&company_ids[]=1', [], [], [], [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_COMPLAINT_GRANT' => json_encode($spoof),
            ], json_encode($spoof)), 403);
        }

        $this->grant(['read_list']);
        $this->assertSafe($this->call('GET', self::PATH, [], [], [], ['CONTENT_TYPE' => 'application/json'],
            json_encode(['q' => 'no-match', 'company_ids' => [$this->otherCompany]])), 200)
            ->assertJsonPath('meta.total', 1);
    }

    #[DataProvider('invalidGrants')]
    public function test_grant_contract_is_validated_for_both_endpoints(array $grant, int $status): void
    {
        $this->government();
        $this->bindGrant($grant);

        $this->rejectWithoutQueries(fn () => $this->get(self::PATH), $status);
        $this->rejectWithoutQueries(fn () => $this->get(self::PATH.'/'.$this->case), $status);
    }

    public static function invalidGrants(): array
    {
        $caps = ['capabilities' => ['read_list', 'read_detail']];

        return [
            'missing scope' => [$caps, 500],
            'missing capability key' => [['company_ids' => [1]], 500],
            'empty company' => [$caps + ['company_ids' => [], 'complaint_ids' => [1]], 403],
            'empty complaint' => [$caps + ['complaint_ids' => []], 403],
            'missing endpoint capability' => [['capabilities' => ['read_history'], 'company_ids' => [1]], 403],
            'unknown capability' => [['capabilities' => ['unknown'], 'company_ids' => [1]], 500],
            'extra field' => [$caps + ['company_ids' => [1], 'extra' => true], 500],
            'malformed second scope' => [$caps + ['company_ids' => [], 'complaint_ids' => null], 500],
            'associative scope' => [$caps + ['company_ids' => ['id' => 1]], 500],
            'boolean ID' => [$caps + ['company_ids' => [true]], 500],
            'float ID' => [$caps + ['company_ids' => [1.0]], 500],
            'string ID' => [$caps + ['company_ids' => ['1']], 500],
            'nested ID' => [$caps + ['company_ids' => [[1]]], 500],
            'null ID' => [$caps + ['company_ids' => [null]], 500],
            'zero ID' => [$caps + ['company_ids' => [0]], 500],
            'negative ID' => [$caps + ['company_ids' => [-1]], 500],
            'too many unique IDs' => [$caps + ['company_ids' => range(1, 501)], 500],
            'too many raw IDs' => [$caps + ['company_ids' => array_fill(0, 1001, 1)], 500],
        ];
    }

    public function test_scopes_are_applied_before_search_count_pagination_and_detail_lookup(): void
    {
        $this->government();
        $this->grant(['read_list', 'read_detail'], ['company_ids' => [$this->company, $this->company]]);
        $this->assertSafe($this->get(self::PATH.'?q=Sintetis&status=masuk&complaint_type=lainnya&per_page=1'), 200)
            ->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.ticket_number', 'SYN-001')
            ->assertJsonPath('data.0.detail_url', self::PATH.'/'.$this->case);
        $this->assertSafe($this->get(self::PATH.'/'.$this->case), 200);
        $outside = $this->assertSafe($this->get(self::PATH.'/'.$this->otherCase), 404);
        $missing = $this->assertSafe($this->get(self::PATH.'/999999'), 404);
        $outside->assertExactJson($missing->json());

        $this->grant(['read_list', 'read_detail'], ['complaint_ids' => [$this->otherCase]]);
        $this->assertSafe($this->get(self::PATH), 200)->assertJsonPath('data.0.ticket_number', 'SYN-002');
        $this->assertSafe($this->get(self::PATH.'/'.$this->otherCase), 200);
        $this->assertSafe($this->get(self::PATH.'/'.$this->case), 404);

        $this->grant(['read_list', 'read_detail'], [
            'company_ids' => [$this->company], 'complaint_ids' => [$this->case, $this->otherCase],
        ]);
        $this->assertSafe($this->get(self::PATH), 200)->assertJsonPath('meta.total', 1);
        $this->assertSafe($this->get(self::PATH.'/'.$this->otherCase), 404);

        $this->grant(['read_list', 'read_detail'], [
            'company_ids' => [$this->company], 'complaint_ids' => [$this->otherCase],
        ]);
        $this->assertSafe($this->get(self::PATH), 200)->assertJsonPath('meta.total', 0)->assertJsonPath('data', []);
        $this->assertSafe($this->get(self::PATH.'/'.$this->otherCase), 404);

        $this->grant(['read_list']);
        $this->assertSafe($this->get(self::PATH), 200)->assertJsonMissingPath('data.0.detail_url');
        $this->assertSafe($this->get(self::PATH.'/'.$this->case), 403);
    }

    public function test_invalid_filters_and_identifiers_have_safe_errors_and_no_domain_queries(): void
    {
        $this->government();
        $this->grant(['read_list', 'read_detail', 'read_history']);

        foreach ([
            'q='.str_repeat('S', 101), 'q%5B%5D=PRIVATE', 'status=PRIVATE', 'complaint_type=PRIVATE',
            'status=', 'complaint_type=', 'status=%20masuk', 'page=', 'per_page=', 'page=0', 'page=10001',
            'page=1e2', 'per_page=1.5', 'per_page=51', 'per_page=true', 'page%5B%5D=1', 'PRIVATE=secret',
        ] as $query) {
            $this->rejectWithoutQueries(fn () => $this->get(self::PATH.'?'.$query), 422)->assertDontSee('PRIVATE');
        }

        foreach (['0', '01', '-1', '%2B1', '%201', '1e2', '1.5', PHP_INT_MAX.'0'] as $id) {
            $this->rejectWithoutQueries(fn () => $this->get(self::PATH.'/'.$id), 404);
        }

        foreach (['history_page=0', 'history_page=10001', 'history_page%5B%5D=1', 'unsupported=PRIVATE'] as $query) {
            $this->rejectWithoutQueries(fn () => $this->get(self::PATH.'/'.$this->case.'?'.$query), 422)->assertDontSee('PRIVATE');
        }

        $this->grant(['read_detail']);
        $this->rejectWithoutQueries(fn () => $this->get(self::PATH.'/'.$this->case.'?history_page=1'), 403);
    }

    public function test_list_uses_narrow_sql_stable_sorting_literal_search_and_scoped_metadata(): void
    {
        $this->government();
        $this->grant(['read_list', 'read_detail']);
        $olderId = $this->complaint('LITERAL!%_', ['created_at' => '2026-12-02 09:00:00']);
        $newerId = $this->complaint('LITERALXYZ', [
            'created_at' => '2026-12-02 09:00:00', 'status' => 'STATUS-SENTINEL', 'complaint_type' => 'TYPE-SENTINEL',
        ]);
        foreach ([1, 15, 50] as $size) {
            [$response, $queries] = $this->observe(fn () => $this->get(self::PATH.'?per_page='.$size));
            $this->assertSafe($response, 200)->assertJsonPath('meta.total', 3)->assertJsonPath('data.0.ticket_number', 'LITERALXYZ')
                ->assertJsonPath('data.0.status', null)->assertJsonPath('data.0.complaint_type', null)
                ->assertJsonPath('data.0.submitted_at', '2026-12-02T09:00:00Z')
                ->assertJsonPath('data.0.detail_url', self::PATH.'/'.$newerId);
            $this->assertSame([
                'ticket_number', 'company_name', 'status', 'status_label', 'complaint_type',
                'complaint_type_label', 'submitted_at', 'detail_url',
            ], array_keys($response->json('data.0')));
            $response->assertDontSee('STATUS-SENTINEL')->assertDontSee('TYPE-SENTINEL')->assertDontSee('TITLE-SENTINEL');
            $this->assertQueryBudget($queries, 2, 4);
            $sql = implode("\n", $queries);
            foreach (['title', 'description', 'handling_notes', 'evidence_file', 'jobseeker_profiles', 'worker_complaint_histories'] as $private) {
                $this->assertStringNotContainsString($private, $sql);
            }
        }

        $this->assertSafe($this->get(self::PATH.'?page=2&per_page=1'), 200)->assertJsonPath('data.0.detail_url', self::PATH.'/'.$olderId);
        $this->assertSafe($this->get(self::PATH.'?page=0002&per_page=01'), 200)->assertJsonPath('data.0.detail_url', self::PATH.'/'.$olderId);
        $this->assertSafe($this->get(self::PATH.'?page=3&per_page=1'), 200)->assertJsonPath('data.0.submitted_at', null)
            ->assertJsonPath('data.0.ticket_number', 'SYN-001');
        $this->assertSafe($this->get(self::PATH.'?q='.rawurlencode('!%_')), 200)->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.ticket_number', 'LITERAL!%_');
        $this->assertSafe($this->get(self::PATH.'?q=TITLE-SENTINEL'), 200)->assertJsonPath('meta.total', 0)->assertJsonPath('data', []);
        foreach (['q=', 'q=%20%20'] as $query) {
            $this->assertSafe($this->get(self::PATH.'?'.$query), 200)->assertJsonPath('meta.total', 3);
        }
        $this->assertSafe($this->get(self::PATH.'?page=99'), 200)->assertJsonPath('data', [])->assertJsonPath('meta.total', 3);
    }

    #[DataProvider('fieldCapabilities')]
    public function test_detail_selects_private_columns_only_for_the_corresponding_capability(array $extra): void
    {
        $this->government();
        $this->grant(['read_detail', ...$extra]);
        [$response, $queries] = $this->observe(fn () => $this->get(self::PATH.'/'.$this->case));
        $this->assertSafe($response, 200);
        $expected = [
            'ticket_number' => 'SYN-001', 'company_name' => 'Perusahaan Sintetis', 'status' => 'masuk',
            'status_label' => 'Masuk', 'complaint_type' => 'lainnya', 'complaint_type_label' => 'Lainnya', 'submitted_at' => null,
        ];
        $optional = [
            'read_description' => ['title' => 'TITLE-SENTINEL', 'description' => 'DESCRIPTION-SENTINEL'],
            'read_reporter_identity' => ['reporter' => ['display_name' => 'REPORTER-SENTINEL']],
            'read_history' => ['history' => ['data' => [], 'meta' => ['page' => 1, 'per_page' => 20, 'total' => 0, 'last_page' => 1]]],
            'download_evidence' => ['evidence' => ['state' => 'recorded_unverified']],
        ];
        foreach ($extra as $permission) {
            $expected += $optional[$permission];
        }
        $response->assertExactJson(['data' => $expected]);
        $history = in_array('read_history', $extra, true);
        $identity = in_array('read_reporter_identity', $extra, true);
        $this->assertQueryBudget($queries, $history ? 3 : 1, 4 + ($history ? 2 : 0) + ($identity ? 4 : 0));
        $sql = implode("\n", $queries);
        foreach ([
            'read_description' => 'complaint"."description',
            'read_reporter_identity' => 'jobseeker_profiles',
            'read_history' => 'worker_complaint_histories',
            'download_evidence' => 'complaint.evidence_file',
        ] as $permission => $column) {
            $this->assertSame(in_array($permission, $extra, true), str_contains($sql, $column));
        }
        foreach (['handling_note', 'actor_id', 'handled_by', 'NIK-SENTINEL', '"email"', '"phone"', '"address"', '"password"'] as $private) {
            $this->assertStringNotContainsString($private, $sql);
        }
    }

    public static function fieldCapabilities(): array
    {
        $permissions = ['read_description', 'read_reporter_identity', 'read_history', 'download_evidence'];

        return [
            'base' => [[]],
            'all' => [$permissions],
            ...array_combine($permissions, array_map(fn ($permission) => [[$permission]], $permissions)),
        ];
    }

    public function test_history_is_paginated_and_old_codes_and_deleted_actors_are_safe(): void
    {
        $this->government();
        $this->grant(['read_detail', 'read_history']);
        $actor = User::factory()->create();
        DB::table('worker_complaints')->where('id', $this->case)->update(['version' => 22]);
        foreach (range(2, 22) as $version) {
            $this->event($version, ['actor_id' => $actor->id, 'occurred_at' => sprintf('2026-12-02 09:00:%02d', $version)]);
        }
        DB::table('worker_complaint_histories')->where('resulting_version', 2)->update([
            'action_type' => 'ACTION-SENTINEL', 'previous_status' => 'PREVIOUS-SENTINEL', 'new_status' => 'NEW-SENTINEL',
        ]);
        $actor->delete();

        $this->assertSafe($this->get(self::PATH.'/'.$this->case), 200)->assertJsonCount(20, 'data.history.data')
            ->assertJsonPath('data.history.data.0.occurred_at', '2026-12-02T09:00:22Z')
            ->assertJsonPath('data.history.data.19.occurred_at', '2026-12-02T09:00:03Z')
            ->assertJsonPath('data.history.meta.total', 21)->assertJsonPath('data.history.meta.last_page', 2);
        $this->assertSafe($this->get(self::PATH.'/'.$this->case.'?history_page=2'), 200)->assertJsonCount(1, 'data.history.data')
            ->assertJsonPath('data.history.data.0', [
                'action_type' => null, 'previous_status' => null, 'new_status' => null, 'occurred_at' => '2026-12-02T09:00:02Z',
            ])->assertDontSee('SENTINEL');
        $this->assertSafe($this->get(self::PATH.'/'.$this->case.'?history_page=3'), 200)->assertJsonPath('data.history.data', []);
    }

    #[DataProvider('historyAnomalies')]
    public function test_structural_history_anomalies_fail_even_outside_the_requested_page(mixed $version, array $versions): void
    {
        $this->government();
        $this->grant(['read_detail', 'read_history']);
        DB::table('worker_complaints')->where('id', $this->case)->update(['version' => $version]);
        foreach ($versions as $eventVersion) {
            $this->event($eventVersion);
        }

        $this->assertSafe($this->get(self::PATH.'/'.$this->case), 500)->assertJsonMissingPath('data');
    }

    public static function historyAnomalies(): array
    {
        return [
            'invalid current type' => ['VERSION-SENTINEL', []],
            'zero current' => [0, []],
            'overflow current' => [4294967296, []],
            'history beyond current' => [2, [3]],
            'no history' => [2, []],
            'history below current' => [3, [2]],
            'invalid event version' => [2, [0]],
            'gap' => [4, [2, 4]],
            'malformed off page with matching count and bounds' => [23, [2, 2.5, ...range(4, 23)]],
        ];
    }

    public function test_evidence_projection_is_presence_only_and_get_preserves_domain_snapshots(): void
    {
        $this->government();
        $this->grant(['read_list', 'read_detail', 'read_history', 'download_evidence']);
        $ids = [];
        foreach ([null, '', " \t\r\n\v\f", 'private/evidence', 'public/synthetic', 'C:/synthetic', '../synthetic'] as $index => $value) {
            $ids[] = $this->complaint('SYN-EVIDENCE-'.$index, ['evidence_file' => $value]);
        }
        DB::table('worker_complaints')->where('id', $this->case)->update(['version' => 2]);
        $this->event(2);
        $before = $this->snapshot();

        $this->assertSafe($this->get(self::PATH), 200);
        $this->assertSafe($this->get(self::PATH.'/'.$this->case), 200)->assertJsonCount(1, 'data.history.data');
        foreach ($ids as $index => $id) {
            $this->assertSafe($this->get(self::PATH.'/'.$id), 200)
                ->assertJsonPath('data.evidence', ['state' => $index < 3 ? 'absent' : 'recorded_unverified']);
        }

        $this->assertSame($before, $this->snapshot());
    }

    public function test_missing_schema_is_unavailable_only_for_requested_fields(): void
    {
        $this->government();
        $this->grant(['read_list', 'read_detail']);
        Schema::drop('worker_complaint_histories');
        $this->assertSafe($this->get(self::PATH.'/'.$this->case), 200);

        $this->grant(['read_detail', 'read_history']);
        $this->assertSafe($this->get(self::PATH.'/'.$this->case), 503);
        $this->grant(['read_list', 'read_detail']);
        Schema::table('worker_complaints', fn (Blueprint $table) => $table->dropColumn('title'));
        $this->assertSafe($this->get(self::PATH), 200);
        $this->grant(['read_detail', 'read_description']);
        $this->assertSafe($this->get(self::PATH.'/'.$this->case), 503);
        Schema::drop('worker_complaints');
        $this->assertSafe($this->get(self::PATH.'/'.$this->case), 503);
    }

    public function test_debug_logging_and_routing_errors_use_safe_json(): void
    {
        $this->government();
        $this->grant(['read_list', 'read_detail']);
        config(['app.debug' => true]);
        Log::spy();
        DB::listen(function ($event): void {
            if (str_contains($event->sql, 'AS missing_company')) {
                throw new RuntimeException('EXCEPTION-SENTINEL');
            }
        });
        $this->assertSafe($this->get(self::PATH), 500)->assertDontSee('EXCEPTION-SENTINEL')->assertJsonMissingPath('trace');
        Log::shouldHaveReceived('error')->once()->with('worker_complaint_monitoring_failed', ['category' => 'internal']);

        $this->assertSafe($this->patch(self::PATH.'/'.$this->case), 405)->assertHeader('Allow', 'GET, HEAD');
        $this->assertSafe($this->get(self::PATH.'/'.$this->case.'/penanganan'), 405)->assertHeader('Allow', 'PATCH');
        $this->assertSafe($this->get(self::PATH.'/'.$this->case.'/bukti'), 404);
        $unrelated = $this->get(self::PATH.'-unrelated')->assertNotFound();
        $this->assertStringStartsWith('text/html', $unrelated->headers->get('Content-Type'));
    }

    public function test_recognized_database_connection_failure_is_classified_as_unavailable(): void
    {
        $this->government();
        $this->grant(['read_detail']);
        DB::listen(function ($event): void {
            if (str_starts_with($event->sql, 'select') && str_contains($event->sql, 'worker_complaints')) {
                $error = new PDOException('CONNECTION-SENTINEL');
                $error->errorInfo = ['08006', 0, 'CONNECTION-SENTINEL'];
                throw $error;
            }
        });
        $this->assertSafe($this->get(self::PATH.'/'.$this->case), 503)->assertDontSee('CONNECTION-SENTINEL');
    }

    public function test_malformed_legacy_timestamp_fails_safely(): void
    {
        $this->government();
        $this->grant(['read_detail']);
        DB::table('worker_complaints')->where('id', $this->case)->update(['created_at' => 'DATE-SENTINEL']);
        $this->assertSafe($this->get(self::PATH.'/'.$this->case), 500)->assertDontSee('DATE-SENTINEL');
    }

    public function test_legacy_submission_uses_application_timezone_and_history_uses_utc(): void
    {
        $this->government();
        $this->grant(['read_detail', 'read_history']);
        config(['app.timezone' => 'Asia/Jakarta']);
        DB::table('worker_complaints')->where('id', $this->case)->update([
            'created_at' => '2026-12-02 09:00:00', 'version' => 2,
        ]);
        $this->event(2);

        $this->assertSafe($this->get(self::PATH.'/'.$this->case), 200)
            ->assertJsonPath('data.submitted_at', '2026-12-02T02:00:00Z')
            ->assertJsonPath('data.history.data.0.occurred_at', '2026-12-02T09:00:00Z');
    }

    private function government(): void
    {
        config(['worker_complaint_monitoring.enabled' => true]);
        $this->actingAs(User::factory()->make(['role' => 'pemerintah', 'is_active' => true]));
    }

    private function grant(array $capabilities, ?array $scope = null): void
    {
        $this->bindGrant(['capabilities' => $capabilities] + ($scope ?? ['company_ids' => [$this->company]]));
    }

    private function bindGrant(array $grant): void
    {
        $policy = Mockery::mock(WorkerComplaintAccessPolicy::class)->makePartial();
        $policy->shouldReceive('grant')->with(Mockery::on(fn (User $actor) => $actor === auth()->user()))->andReturn($grant);
        $this->app->instance(WorkerComplaintAccessPolicy::class, $policy);
    }

    private function assertSafe(TestResponse $response, int $status): TestResponse
    {
        $response->assertStatus($status)->assertHeader('Content-Type', 'application/json');
        foreach (['private', 'no-store'] as $directive) {
            $this->assertTrue($response->headers->hasCacheControlDirective($directive));
        }
        if ($status >= 400) {
            $this->assertSame(['message', 'errors'], array_keys($response->json()));
        }

        return $response;
    }

    private function observe(callable $request): array
    {
        $connection = DB::connection();
        $connection->flushQueryLog();
        $connection->enableQueryLog();
        try {
            $response = $request();

            return [$response, array_column($connection->getQueryLog(), 'query')];
        } finally {
            $connection->disableQueryLog();
        }
    }

    private function rejectWithoutQueries(callable $request, int $status): TestResponse
    {
        [$response, $queries] = $this->observe($request);
        $this->assertQueryBudget($queries, 0, 0);

        return $this->assertSafe($response, $status);
    }

    private function assertQueryBudget(array $queries, int $domain, int $metadata): void
    {
        $schema = array_filter($queries, fn ($sql) => str_contains($sql, 'pragma_table_xinfo') || str_contains($sql, '.sqlite_master'));
        $data = array_filter(array_diff($queries, $schema), fn ($sql) => str_contains($sql, 'worker_complaint'));
        $this->assertCount($metadata, $schema, implode("\n", $queries));
        $this->assertCount($domain, $data, implode("\n", $queries));
    }

    private function complaint(string $ticket, array $attributes = []): int
    {
        return DB::table('worker_complaints')->insertGetId($attributes + [
            'ticket_number' => $ticket, 'company_profile_id' => $this->company, 'jobseeker_profile_id' => $this->reporter,
            'complaint_type' => 'lainnya', 'title' => 'TITLE-SENTINEL', 'description' => 'DESCRIPTION-SENTINEL',
            'evidence_file' => 'EVIDENCE-SENTINEL', 'handling_notes' => 'NOTES-SENTINEL',
        ]);
    }

    private function event(mixed $version, array $attributes = []): void
    {
        DB::table('worker_complaint_histories')->insert($attributes + [
            'worker_complaint_id' => $this->case, 'resulting_version' => $version, 'action_type' => 'status_changed',
            'previous_status' => 'masuk', 'new_status' => 'diverifikasi', 'occurred_at' => '2026-12-02 09:00:00',
            'handling_note' => 'HISTORY-NOTE-SENTINEL',
        ]);
    }

    private function snapshot(): array
    {
        return array_map(fn ($table) => DB::table($table)->orderBy('id')->get()->map(fn ($row) => (array) $row)->all(),
            ['worker_complaints', 'worker_complaint_histories']);
    }
}
