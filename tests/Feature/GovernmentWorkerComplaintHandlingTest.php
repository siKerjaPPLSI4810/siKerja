<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\WorkerComplaintAccessPolicy;
use App\Services\WorkerComplaintMonitoringQuery;
use Illuminate\Database\Connection;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class GovernmentWorkerComplaintHandlingTest extends TestCase
{
    use RefreshDatabase;

    private const STATUSES = ['masuk', 'diverifikasi', 'mediasi', 'tindak_lanjut', 'selesai', 'ditolak'];

    private const EDGES = ['masuk>diverifikasi', 'diverifikasi>mediasi', 'diverifikasi>tindak_lanjut', 'mediasi>tindak_lanjut', 'tindak_lanjut>selesai'];

    private int $complaint;
    private int $company;
    private int $otherCompany;
    private int $handler;
    private User $actor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actor = User::factory()->create(['role' => 'pemerintah', 'is_active' => true]);
        $this->handler = User::factory()->create(['role' => 'pemerintah'])->id;
        $reporter = DB::table('jobseeker_profiles')->insertGetId([
            'user_id' => User::factory()->create(['role' => 'pencari_kerja', 'name' => 'PRIVATE-REPORTER'])->id,
        ]);
        $this->company = $this->company('Synthetic company');
        $this->otherCompany = $this->company('Outside company');
        $this->complaint = DB::table('worker_complaints')->insertGetId([
            'jobseeker_profile_id' => $reporter, 'company_profile_id' => $this->company, 'ticket_number' => 'SYN-WRITE',
            'complaint_type' => 'lainnya', 'title' => 'Synthetic', 'description' => 'PRIVATE-DESCRIPTION',
            'handling_notes' => 'PRIVATE-LEGACY', 'handled_by' => $this->handler,
            'evidence_file' => 'PRIVATE-EVIDENCE', 'updated_at' => '2025-01-02 03:04:05',
        ]);
    }

    #[DataProvider('transitions')]
    public function test_all_status_pairs_obey_the_workflow(string $from, string $to, bool $allowed): void
    {
        $this->enable(['change_status']);
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-02 09:10:11', 'UTC'));
        $this->setComplaint(['status' => $from]);
        $before = $this->snapshot();

        $response = $this->patchJson($this->api(), ['new_status' => $to] + $this->statusInput());
        if ($allowed) {
            $this->safe($response, 200)->assertExactJson(['data' => [
                'action' => 'status_changed', 'previous_status' => $from, 'status' => $to,
                'version' => 2, 'occurred_at' => '2026-12-02T09:10:11Z',
            ]]);
            $this->assertApplied($from, $to, 'status_changed', 'Synthetic note');
            $this->assertDatabaseHas('worker_complaints', ['id' => $this->complaint, 'updated_at' => '2026-12-02 09:10:11']);
            $this->assertDatabaseHas('worker_complaint_histories', ['occurred_at' => '2026-12-02 09:10:11']);
        } else {
            $this->safe($response, 422);
            $this->assertSame($before, $this->snapshot());
        }
    }

    public static function transitions(): iterable
    {
        foreach (self::STATUSES as $from) {
            foreach (self::STATUSES as $to) {
                $edge = $from.'>'.$to;
                yield $edge => [$from, $to, in_array($edge, self::EDGES, true)];
            }
        }
    }

    #[DataProvider('noteStates')]
    public function test_note_only_state_policy(string $status, int $http): void
    {
        $this->enable(['add_note']);
        $this->setComplaint(['status' => $status]);
        $before = $this->snapshot();
        $this->safe($this->patchJson($this->api(), $this->noteInput()), $http);
        if ($http === 200) {
            $this->assertApplied($status, $status, 'note_added', 'Synthetic note');
        } else {
            $this->assertSame($before, $this->snapshot());
        }
    }

    public static function noteStates(): iterable
    {
        foreach (self::STATUSES as $status) {
            yield $status => [$status, in_array($status, ['selesai', 'ditolak'], true) ? 422 : 200];
        }
        yield 'legacy' => ['unknown_status', 500];
    }

    public function test_authentication_default_deny_and_missing_permissions_cannot_reach_complaint_queries(): void
    {
        $this->safe($this->patchJson($this->api(), $this->statusInput()), 401);
        $this->safe($this->patch($this->web(), $this->webInput()), 302)->assertRedirect(route('login'));
        foreach ([['perusahaan', true], ['pencari_kerja', true], ['pemerintah', false]] as [$role, $active]) {
            $this->actingAs(User::factory()->make(['role' => $role, 'is_active' => $active]));
            $this->rejectBeforeQuery(fn () => $this->patchJson($this->api(), $this->statusInput()), 403);
            $this->rejectBeforeQuery(fn () => $this->patch($this->web(), $this->webInput()), 403);
        }

        $this->actingAs($this->actor);
        $this->rejectBeforeQuery(fn () => $this->patchJson($this->api(), $this->statusInput()), 503);
        config(['worker_complaint_monitoring.enabled' => true]);
        $this->rejectBeforeQuery(fn () => $this->patchJson($this->api(), $this->statusInput()), 403);

        $this->enable(['change_status'], includeRead: false);
        $this->rejectBeforeQuery(fn () => $this->patchJson($this->api(), $this->statusInput()), 403);
        $this->enable(['add_note']);
        $this->rejectBeforeQuery(fn () => $this->patchJson($this->api(), $this->statusInput()), 403);
        $this->enable(['change_status']);
        $this->rejectBeforeQuery(fn () => $this->patchJson($this->api(), $this->noteInput()), 403);
        $this->enable(['change_status'], ['company_ids' => ['not an integer']]);
        $this->rejectBeforeQuery(fn () => $this->patchJson($this->api(), $this->statusInput()), 500);
    }

    public function test_scope_intersection_and_missing_cases_are_indistinguishable(): void
    {
        $this->enable(['change_status'], ['company_ids' => [$this->otherCompany], 'complaint_ids' => [$this->complaint]]);
        $before = $this->snapshot();
        $outside = $this->safe($this->patchJson($this->api(), $this->statusInput()), 404);
        $missing = $this->safe($this->patchJson('/pemerintah/api/pengaduan-pekerja/999999/penanganan', $this->statusInput()), 404);
        $this->assertSame($missing->json(), $outside->json());
        $this->assertSame($before, $this->snapshot());

        $this->enable(['change_status'], ['complaint_ids' => [$this->complaint]]);
        $this->safe($this->patchJson($this->api(), $this->statusInput()), 200);
        $this->assertApplied('masuk', 'diverifikasi', 'status_changed', 'Synthetic note');
    }

    #[DataProvider('invalidApi')]
    public function test_invalid_api_payloads_fail_before_queries(array $replace, array $remove = []): void
    {
        $this->enable(['change_status', 'add_note']);
        $input = array_diff_key($replace + $this->statusInput(), array_flip($remove));
        $this->rejectBeforeQuery(fn () => $this->patchJson($this->api(), $input), 422)->assertDontSee('PRIVATE');
    }

    public static function invalidApi(): array
    {
        return [
            'invalid action' => [['action' => 'PRIVATE-ACTION']],
            'missing action' => [[], ['action']],
            'missing expected version' => [[], ['expected_version']],
            'zero' => [['expected_version' => 0]],
            'negative' => [['expected_version' => -1]],
            'fraction' => [['expected_version' => 1.5]],
            'boolean' => [['expected_version' => true]],
            'numeric string' => [['expected_version' => '1']],
            'overflow' => [['expected_version' => 4294967296]],
            'missing new status' => [[], ['new_status']],
            'invalid status' => [['new_status' => 'PRIVATE-STATUS']],
            'note with status' => [['action' => 'note_added']],
            'note with null status' => [['action' => 'note_added', 'new_status' => null]],
            'note with empty status' => [['action' => 'note_added', 'new_status' => '']],
            'missing note' => [[], ['handling_note']],
            'empty note' => [['handling_note' => '']],
            'whitespace note' => [['handling_note' => " \t\n\u{00a0}"]],
            'array note' => [['handling_note' => ['PRIVATE-ARRAY']]],
            'oversize note' => [['handling_note' => str_repeat('x', 2001)]],
            'unknown field' => [['unknown' => 'PRIVATE-INPUT']],
            'spoofed actor' => [['actor_id' => 99]],
            'spoofed resulting version' => [['resulting_version' => 2]],
            'spoofed scope' => [['scope' => [5]]],
            'spoofed capability' => [['capabilities' => ['change_status']]],
            'spoofed grant' => [['grant' => ['complaint_ids' => [1]]]],
        ];
    }

    public function test_query_parameter_scientific_notation_and_malformed_web_versions_are_rejected(): void
    {
        $this->enable(['change_status']);
        $this->rejectBeforeQuery(fn () => $this->patchJson($this->api().'?scope=99', $this->statusInput()), 422);
        $this->rejectBeforeQuery(fn () => $this->call('PATCH', $this->api(), [], [], [],
            ['CONTENT_TYPE' => 'application/json'], '{"action":"status_changed","expected_version":1e0,"new_status":"diverifikasi","handling_note":"note"}'), 422);

        foreach (['01', '+1', '1.0', '1e0', ' 1', '4294967296'] as $value) {
            $this->rejectBeforeQuery(fn () => $this->patch($this->web(), ['expected_version' => $value] + $this->webInput()), 422)
                ->assertSessionMissing('_old_input');
        }
    }

    public function test_replay_and_stale_terminal_form_do_not_add_history(): void
    {
        $this->enable(['change_status', 'add_note']);
        $this->setComplaint(['status' => 'tindak_lanjut']);
        $request = ['new_status' => 'selesai', 'handling_note' => str_repeat('x', 2000)] + $this->statusInput();
        $this->safe($this->patchJson($this->api(), $request), 200);
        $this->assertApplied('tindak_lanjut', 'selesai', 'status_changed', str_repeat('x', 2000));
        $before = $this->snapshot();
        $this->safe($this->patchJson($this->api(), $request), 409)->assertJsonMissingPath('data');
        $this->safe($this->patchJson($this->api(), $this->noteInput(2)), 422);
        $this->assertSame($before, $this->snapshot());
    }

    #[DataProvider('badHistory')]
    public function test_invalid_stored_versions_and_history_fail_closed(int|string $version, array $events, int $http): void
    {
        $this->enable(['add_note']);
        $this->setComplaint(['version' => $version]);
        foreach ($events as $eventVersion) {
            $this->event($eventVersion);
        }
        $before = $this->snapshot();
        $expected = is_int($version) && $version >= 1 && $version <= 4294967295 ? $version : 1;
        $this->safe($this->patchJson($this->api(), $this->noteInput($expected)), $http);
        $this->assertSame($before, $this->snapshot());
    }

    public static function badHistory(): array
    {
        return [
            'raw invalid' => ['BAD-VERSION', [], 500],
            'raw zero' => [0, [], 500],
            'raw outside range' => [4294967296, [], 500],
            'maximum' => [4294967295, [], 409],
            'missing event' => [2, [], 500],
            'gap' => [4, [2, 4], 500],
            'above current' => [2, [3], 500],
            'fraction' => [4, [2, '2.5', 4], 500],
        ];
    }

    #[DataProvider('historyInsertFailures')]
    public function test_real_history_insert_failure_rolls_back_the_preceding_update(string $raise, string $category): void
    {
        $this->enable(['change_status']);
        config(['app.debug' => true]);
        Log::spy();
        DB::unprepared("CREATE TRIGGER reject_complaint_history BEFORE INSERT ON worker_complaint_histories BEGIN SELECT RAISE({$raise}); END");
        $attempted = false;
        DB::listen(function ($query) use (&$attempted): void {
            if (str_starts_with($query->sql, 'update "worker_complaints"')) {
                $attempted = true;
            }
        });
        $before = $this->snapshot();
        $this->safe($this->patchJson($this->api(), $this->statusInput()), 500)
            ->assertDontSee('PRIVATE-SQL-FAILURE')->assertDontSee('Synthetic note')->assertJsonMissingPath('trace');
        $this->assertTrue($attempted);
        $this->assertSame($before, $this->snapshot());
        Log::shouldHaveReceived('error')->once()->with('worker_complaint_monitoring_failed', ['category' => $category]);
    }

    public static function historyInsertFailures(): array
    {
        return [
            'aborted insert' => ["ABORT, 'PRIVATE-SQL-FAILURE'", 'database'],
            'skipped insert' => ['IGNORE', 'internal'],
        ];
    }

    #[DataProvider('freshStates')]
    public function test_zero_row_update_uses_fresh_scoped_state(string $freshState, int $http): void
    {
        $this->enable(['change_status']);
        DB::unprepared('CREATE TRIGGER ignore_complaint_update BEFORE UPDATE ON worker_complaints BEGIN SELECT RAISE(IGNORE); END');
        $before = $this->snapshot();
        $query = Mockery::mock(WorkerComplaintMonitoringQuery::class)->makePartial();
        $query->shouldReceive('handlingCase')->once()->withArgs(fn ($db, $grant, $id, $check = true) => $check)
            ->passthru();
        $query->shouldReceive('handlingCase')->once()->withArgs(fn ($db, $grant, $id, $check = true) => ! $check)
            ->andReturnUsing(function (Connection $db) use ($freshState) {
                $scope = $freshState === 'out_of_scope' ? $this->otherCompany : $this->company;
                if ($freshState === 'changed') {
                    return $db->query()->fromSub(
                        $db->table('worker_complaints')->selectRaw('id, company_profile_id, version + 1 as version'), 'complaint'
                    )->where('complaint.id', $this->complaint)->where('complaint.company_profile_id', $scope);
                }

                return $db->table('worker_complaints as complaint')
                    ->where('complaint.id', $freshState === 'missing' ? 999999 : $this->complaint)
                    ->where('complaint.company_profile_id', $scope);
            });
        $this->instance(WorkerComplaintMonitoringQuery::class, $query);

        $this->safe($this->patchJson($this->api(), $this->statusInput()), $http);
        $this->assertSame($before, $this->snapshot());
    }

    public static function freshStates(): array
    {
        return [['missing', 404], ['out_of_scope', 404], ['changed', 409], ['same', 500]];
    }

    public function test_action_metadata_and_forms_follow_capability_and_state(): void
    {
        $this->enable([]);
        $this->get($this->detail())->assertOk()->assertDontSee('name="expected_version"', false);
        $this->get($this->apiDetail())->assertOk()->assertJsonMissingPath('data.actions');

        $this->enable(['add_note']);
        $this->get($this->detail())->assertOk()->assertSee('value="note_added"', false)
            ->assertDontSee('value="status_changed"', false)->assertDontSee('name="new_status"', false);
        $this->get($this->apiDetail())->assertOk()->assertJsonPath('data.actions', [
            'expected_version' => 1, 'can_add_note' => true, 'allowed_next_statuses' => [],
        ]);

        $this->enable(['change_status']);
        $this->get($this->detail())->assertOk()->assertSee('value="status_changed"', false)
            ->assertSee('value="diverifikasi"', false)->assertDontSee('value="note_added"', false)
            ->assertSee('name="_token"', false)->assertSee('name="_method" value="PATCH"', false);
        $this->enable(['change_status', 'add_note']);
        $this->get($this->detail())->assertOk()->assertSee('value="status_changed"', false)->assertSee('value="note_added"', false);

        foreach ([['status' => 'selesai'], ['status' => 'ditolak'], ['status' => 'legacy'], ['status' => 'masuk', 'version' => 4294967295]] as $state) {
            $this->setComplaint($state);
            $this->get($this->detail())->assertOk()->assertDontSee('name="expected_version"', false);
        }
    }

    public function test_web_submission_and_api_make_same_decisions_without_sensitive_flash(): void
    {
        $this->enable(['change_status', 'add_note']);
        $invalid = ['new_status' => 'selesai', 'handling_note' => 'PRIVATE-WEB'] + $this->webInput();
        $this->safe($this->patch($this->web(), $invalid), 422)->assertSessionMissing('_old_input')->assertDontSee('PRIVATE-WEB');
        $this->safe($this->patchJson($this->api(), ['new_status' => 'selesai'] + $this->statusInput()), 422);
        $this->safe($this->post($this->web(), ['_method' => 'PATCH', 'handling_note' => 'PRIVATE-WEB'] + $this->webInput()), 303)
            ->assertRedirect($this->detail())->assertSessionHas('status', 'Penanganan pengaduan berhasil disimpan.')
            ->assertSessionMissing('_old_input')->assertDontSee('PRIVATE-WEB');
        $this->assertApplied('masuk', 'diverifikasi', 'status_changed', 'PRIVATE-WEB');
        $before = $this->snapshot();
        $this->safe($this->patch($this->web(), $this->webInput(), ['Accept' => 'application/json']), 409)
            ->assertHeader('Content-Type', 'text/html; charset=UTF-8')->assertSee('Buka kembali detail pengaduan')
            ->assertSee($this->detail())->assertSessionMissing('_old_input')->assertDontSee('PRIVATE-WEB');
        $this->safe($this->patchJson($this->api(), $this->statusInput()), 409);
        $this->assertSame($before, $this->snapshot());
    }

    public function test_framework_enforces_csrf_tokens_on_both_write_routes(): void
    {
        $this->enable(['change_status', 'add_note']);
        $this->app->bind(PreventRequestForgery::class, fn ($app) => new class($app, $app['encrypter']) extends PreventRequestForgery
        {
            protected function runningUnitTests(): bool
            {
                return false;
            }
        });

        $this->withSession(['_token' => 'fixture-csrf']);
        $this->safe($this->patchJson($this->api(), $this->statusInput(), ['X-CSRF-TOKEN' => 'wrong']), 419);
        $this->safe($this->post($this->web(), ['_method' => 'PATCH', '_token' => 'wrong'] + $this->webInput()), 419);
        $this->assertDatabaseCount('worker_complaint_histories', 0);
        $this->safe($this->patchJson($this->api(), $this->statusInput(), ['X-CSRF-TOKEN' => 'fixture-csrf']), 200);
        $this->safe($this->post($this->web(), [
            '_method' => 'PATCH', '_token' => 'fixture-csrf', 'expected_version' => '2',
            'action' => 'note_added', 'handling_note' => 'Second action',
        ]), 303);
        $this->assertDatabaseCount('worker_complaint_histories', 2);
    }

    public function test_history_notes_are_projected_only_with_both_read_permissions_and_escaped(): void
    {
        $this->setComplaint(['version' => 22]);
        foreach (range(2, 22) as $version) {
            $this->event($version, $version === 2 ? '<script>PRIVATE-HISTORY</script>' : 'Synthetic history');
        }
        foreach ([[], ['read_history'], ['read_history_notes'], ['read_history', 'add_note'], ['read_history', 'change_status']] as $caps) {
            $this->enable($caps);
            DB::enableQueryLog();
            DB::flushQueryLog();
            $api = $this->get($this->apiDetail())->assertOk()->assertDontSee('PRIVATE-HISTORY')->assertJsonMissingPath('data.history.data.0.handling_note');
            $this->get($this->detail())->assertOk()->assertDontSee('PRIVATE-HISTORY');
            foreach (DB::getQueryLog() as $query) {
                $this->assertStringNotContainsString('"handling_note"', $query['query']);
            }
            DB::disableQueryLog();
            if (in_array('read_history', $caps, true)) {
                $api->assertJsonCount(20, 'data.history.data');
            }
        }

        $this->enable(['read_history', 'read_history_notes']);
        $api = $this->get($this->apiDetail().'?history_page=2')->assertOk()
            ->assertJsonPath('data.history.data.0.handling_note', '<script>PRIVATE-HISTORY</script>')
            ->assertJsonMissingPath('data.history.data.0.actor_id');
        $this->get($this->detail().'?history_page=2')->assertOk()->assertSee('<script>PRIVATE-HISTORY</script>')
            ->assertDontSee('<script>PRIVATE-HISTORY</script>', false);
        $this->assertSame(20, $api->json('data.history.meta.per_page'));
    }

    public function test_missing_write_schema_is_unavailable_without_a_partial_update(): void
    {
        $this->enable(['change_status']);
        $before = $this->snapshot()[0];
        Schema::drop('worker_complaint_histories');
        $this->safe($this->patchJson($this->api(), $this->statusInput()), 503);
        $this->assertSame($before, DB::table('worker_complaints')->get()->map(fn ($row) => (array) $row)->all());
    }

    private function enable(array $caps, ?array $scope = null, bool $includeRead = true): void
    {
        config(['worker_complaint_monitoring.enabled' => true]);
        $this->actingAs($this->actor);
        $mock = Mockery::mock(WorkerComplaintAccessPolicy::class)->makePartial();
        $mock->shouldReceive('grant')->with($this->actor)->andReturn(
            ['capabilities' => $includeRead ? ['read_detail', ...$caps] : $caps] + ($scope ?? ['company_ids' => [$this->company]])
        );
        $this->instance(WorkerComplaintAccessPolicy::class, $mock);
    }

    private function statusInput(): array
    {
        return ['action' => 'status_changed', 'expected_version' => 1, 'new_status' => 'diverifikasi', 'handling_note' => ' Synthetic note '];
    }

    private function webInput(): array
    {
        return ['expected_version' => '1'] + $this->statusInput();
    }

    private function noteInput(int $version = 1): array
    {
        return ['action' => 'note_added', 'expected_version' => $version, 'handling_note' => 'Synthetic note'];
    }

    private function api(): string
    {
        return $this->apiDetail().'/penanganan';
    }

    private function apiDetail(): string
    {
        return '/pemerintah/api/pengaduan-pekerja/'.$this->complaint;
    }

    private function detail(): string
    {
        return '/pemerintah/pengaduan-pekerja/'.$this->complaint;
    }

    private function web(): string
    {
        return $this->detail().'/penanganan';
    }

    private function setComplaint(array $values): void
    {
        DB::table('worker_complaints')->where('id', $this->complaint)->update($values);
    }

    private function event(int|string $version, string $note = 'Old synthetic note'): void
    {
        DB::table('worker_complaint_histories')->insert([
            'worker_complaint_id' => $this->complaint, 'actor_id' => $this->actor->id,
            'action_type' => 'note_added', 'previous_status' => 'masuk', 'new_status' => 'masuk',
            'handling_note' => $note, 'resulting_version' => $version, 'occurred_at' => '2026-12-01 01:00:00',
        ]);
    }

    private function company(string $name): int
    {
        return DB::table('company_profiles')->insertGetId([
            'user_id' => User::factory()->create(['role' => 'perusahaan'])->id, 'company_name' => $name,
        ]);
    }

    private function assertApplied(string $from, string $to, string $action, string $note): void
    {
        $this->assertDatabaseHas('worker_complaints', [
            'id' => $this->complaint, 'status' => $to, 'version' => 2, 'handled_by' => $this->handler,
            'handling_notes' => $note, 'evidence_file' => 'PRIVATE-EVIDENCE',
        ]);
        $this->assertDatabaseCount('worker_complaint_histories', 1);
        $this->assertDatabaseHas('worker_complaint_histories', [
            'worker_complaint_id' => $this->complaint, 'actor_id' => $this->actor->id, 'action_type' => $action,
            'previous_status' => $from, 'new_status' => $to, 'handling_note' => $note, 'resulting_version' => 2,
        ]);
    }

    private function snapshot(): array
    {
        return array_map(fn ($table) => DB::table($table)->orderBy('id')->get()->map(fn ($row) => (array) $row)->all(),
            ['worker_complaints', 'worker_complaint_histories']);
    }

    private function safe(TestResponse $response, int $status): TestResponse
    {
        $response->assertStatus($status);
        $this->assertTrue($response->headers->hasCacheControlDirective('private'));
        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));

        return $response;
    }

    private function rejectBeforeQuery(callable $request, int $status): TestResponse
    {
        $before = $this->snapshot();
        DB::enableQueryLog();
        DB::flushQueryLog();
        $response = $request();
        $queries = DB::getQueryLog();
        DB::disableQueryLog();
        foreach ($queries as $query) {
            $this->assertStringNotContainsString('worker_complaint', $query['query']);
        }
        $this->assertSame($before, $this->snapshot());

        return $this->safe($response, $status);
    }
}
