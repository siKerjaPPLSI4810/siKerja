<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\WorkerComplaintAccessPolicy;
use App\Services\WorkerComplaintEvidenceProvenanceProvider;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Testing\TestResponse;
use Mockery;
use Tests\TestCase;

class GovernmentWorkerComplaintIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private const WEB = '/pemerintah/pengaduan-pekerja';

    private const API = '/pemerintah/api/pengaduan-pekerja';

    private const TOKEN = 'synthetic-integration-token';

    private const PDF = "%PDF-1.4\nSynthetic integration fixture\n%%EOF\n";

    private string $root;

    private User $actor;

    private int $handler;

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertTrue($this->app->environment('testing'));
        $base = realpath(sys_get_temp_dir());
        $this->assertNotFalse($base);
        $this->root = $base.DIRECTORY_SEPARATOR.'complaint-integration-'.bin2hex(random_bytes(12));
        $this->assertTrue(mkdir($this->root, 0700));
        $this->beforeApplicationDestroyed(fn () => File::deleteDirectory($this->root));
        config([
            'filesystems.disks.complaint_evidence.root' => $this->root,
            'worker_complaint_monitoring.enabled' => true,
        ]);

        $this->actor = User::factory()->create(['role' => 'pemerintah', 'is_active' => true]);
        $this->handler = User::factory()->create(['role' => 'pemerintah'])->id;
        $this->actingAs($this->actor)->withSession(['_token' => self::TOKEN]);

        $this->app->bind(PreventRequestForgery::class, fn ($app) => new class($app, $app['encrypter']) extends PreventRequestForgery
        {
            protected function runningUnitTests(): bool
            {
                return false;
            }
        });
    }

    public function test_complaint_lifecycle_is_consistent_across_web_api_and_private_evidence(): void
    {
        $case = $this->complaint('MATCH-LIFECYCLE', 'LIFECYCLE');
        $id = $case['id'];
        $this->provenance($case);
        $caps = ['read_list', 'read_detail', 'read_description', 'read_reporter_identity',
            'read_history', 'read_history_notes', 'download_evidence', 'add_note', 'change_status'];
        $this->grant($caps, [$case['company']], [$id]);

        $initial = $this->snapshot($id);
        $this->assertSame('masuk', $initial['case']['status']);
        $this->assertSame(1, $initial['case']['version']);
        $this->assertSame([], $initial['history']);

        $list = $this->safe($this->get(self::WEB), 200)->assertSee('MATCH-LIFECYCLE')->assertSee('Masuk')
            ->assertSee(self::WEB.'/'.$id)->assertDontSee($case['key'])->assertDontSee('PRIVATE-TITLE-LIFECYCLE')
            ->assertDontSee('PRIVATE-DESCRIPTION-LIFECYCLE')->assertDontSee('PRIVATE-REPORTER-LIFECYCLE');
        $this->assertSame(1, $list->viewData('items')->total());
        $this->safe($this->getJson(self::API), 200)->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.ticket_number', 'MATCH-LIFECYCLE')->assertJsonPath('data.0.status', 'masuk')
            ->assertJsonPath('data.0.detail_url', self::API.'/'.$id)->assertDontSee($case['key'])
            ->assertJsonMissingPath('data.0.title')->assertJsonMissingPath('data.0.description')->assertJsonMissingPath('data.0.reporter');

        $this->safe($this->get(self::WEB.'/'.$id), 200)->assertSee('Masuk')
            ->assertSee('Belum ada riwayat penanganan yang tercatat')->assertSee('Periksa dan unduh bukti')
            ->assertSee('name="expected_version" value="1"', false)->assertSee('value="diverifikasi"', false)
            ->assertSee('value="note_added"', false)->assertDontSee($case['key']);
        $this->safe($this->getJson(self::API.'/'.$id), 200)->assertJsonPath('data.status', 'masuk')
            ->assertJsonPath('data.history.data', [])->assertJsonPath('data.actions.expected_version', 1)
            ->assertJsonPath('data.actions.allowed_next_statuses', ['diverifikasi'])->assertJsonPath('data.actions.can_add_note', true)
            ->assertJsonPath('data.evidence.state', 'recorded_unverified')->assertDontSee($case['key']);
        $this->attachment($case);
        $this->assertSame($initial, $this->snapshot($id));

        $steps = [
            ['api', 'status_changed', 'masuk', 'diverifikasi', 'Synthetic verification'],
            ['web', 'note_added', 'diverifikasi', 'diverifikasi', '<script>PRIVATE-EVENT-SENTINEL</script>'],
            ['api', 'status_changed', 'diverifikasi', 'mediasi', 'Synthetic mediation'],
            ['web', 'status_changed', 'mediasi', 'tindak_lanjut', 'Synthetic follow-up'],
            ['api', 'status_changed', 'tindak_lanjut', 'selesai', 'Synthetic completion'],
        ];
        $expectedEvents = [];
        foreach ($steps as $index => [$transport, $action, $previous, $status, $note]) {
            $expected = $index + 1;
            $this->travelTo(\Illuminate\Support\Carbon::parse("2026-12-02 09:00:0{$expected}", 'UTC'));
            $request = ['action' => $action, 'expected_version' => $expected, 'handling_note' => $note];
            if ($action === 'status_changed') {
                $request['new_status'] = $status;
            }
            if ($transport === 'api') {
                $this->safe($this->write('api', $id, $request), 200)->assertExactJson(['data' => [
                    'action' => $action, 'previous_status' => $previous, 'status' => $status,
                    'version' => $expected + 1, 'occurred_at' => "2026-12-02T09:00:0{$expected}Z",
                ]]);
            } else {
                $this->safe($this->write('web', $id, $request), 303)->assertRedirect(route('government.worker-complaints.show', $id))
                    ->assertSessionHas('status', 'Penanganan pengaduan berhasil disimpan.')
                    ->assertSessionMissing('_old_input')->assertDontSee($note);
            }

            $state = $this->snapshot($id);
            $this->assertSame($status, $state['case']['status']);
            $this->assertSame($expected + 1, $state['case']['version']);
            $this->assertSame($note, $state['case']['handling_notes']);
            $this->assertSame($this->handler, $state['case']['handled_by']);
            $this->assertSame($case['key'], $state['case']['evidence_file']);
            $expectedEvents[] = [
                'actor_id' => $this->actor->id, 'action_type' => $action, 'previous_status' => $previous,
                'new_status' => $status, 'handling_note' => $note, 'resulting_version' => $expected + 1,
                'occurred_at' => "2026-12-02 09:00:0{$expected}",
            ];
            $this->assertCount($expected, $state['history']);
            $this->assertSame($expectedEvents, array_map(
                fn (array $event) => array_intersect_key($event, $expectedEvents[0]), $state['history']
            ));
        }

        $final = $this->snapshot($id);
        $this->assertSame(6, $final['case']['version']);
        $this->assertSame([2, 3, 4, 5, 6], array_column($final['history'], 'resulting_version'));
        $web = $this->safe($this->get(self::WEB.'/'.$id), 200)->assertSee('Selesai')->assertSee('Pengaduan telah mencapai status akhir')
            ->assertSee('<script>PRIVATE-EVENT-SENTINEL</script>')->assertDontSee('<script>PRIVATE-EVENT-SENTINEL</script>', false)
            ->assertSeeInOrder(['Synthetic completion', 'Synthetic follow-up', 'Synthetic mediation', 'PRIVATE-EVENT-SENTINEL', 'Synthetic verification'])
            ->assertDontSee('name="expected_version"', false)->assertDontSee('/penanganan')->assertDontSee('reopening');
        $this->assertArrayNotHasKey('actions', $web->viewData('complaint'));
        $api = $this->safe($this->getJson(self::API.'/'.$id), 200)->assertJsonPath('data.status', 'selesai')
            ->assertJsonCount(5, 'data.history.data')->assertJsonMissingPath('data.actions')
            ->assertJsonMissingPath('data.history.data.0.actor_id')->assertDontSee($case['key']);
        $this->assertSame(array_reverse(array_column($expectedEvents, 'handling_note')), array_column($api->json('data.history.data'), 'handling_note'));

        $this->attachment($case);
        $this->assertSame($final, $this->snapshot($id));
        $this->safe($this->write('web', $id, ['action' => 'note_added', 'expected_version' => 6, 'handling_note' => 'PRIVATE-REJECTED']), 422)
            ->assertSessionMissing('_old_input')->assertDontSee('PRIVATE-REJECTED');
        $this->safe($this->write('api', $id, [
            'action' => 'status_changed', 'new_status' => 'diverifikasi', 'expected_version' => 1, 'handling_note' => 'PRIVATE-REPLAY',
        ]), 409)->assertJsonMissingPath('data')->assertDontSee('PRIVATE-REPLAY');

        $this->grant(array_values(array_diff($caps, ['read_history_notes'])), [$case['company']], [$id]);
        DB::enableQueryLog();
        DB::flushQueryLog();
        try {
            $this->safe($this->get(self::WEB.'/'.$id), 200)->assertSee('Catatan ditambahkan')->assertDontSee('PRIVATE-EVENT-SENTINEL');
            $this->safe($this->getJson(self::API.'/'.$id), 200)->assertJsonCount(5, 'data.history.data')
                ->assertJsonPath('data.history.data.3.action_type', 'note_added')->assertDontSee('PRIVATE-EVENT-SENTINEL')
                ->assertJsonMissingPath('data.history.data.3.handling_note');
            foreach (DB::getQueryLog() as $entry) {
                $this->assertStringNotContainsString('"handling_note"', $entry['query']);
            }
        } finally {
            DB::disableQueryLog();
        }
        $this->assertSame($final, $this->snapshot($id));
    }

    public function test_complaint_access_is_isolated_across_scope_and_capabilities(): void
    {
        $a = $this->complaint('MATCH-ALLOWED', 'ALLOWED');
        $b = $this->complaint('MATCH-OUTSIDE', 'OUTSIDE');
        $this->provenance($a, $b);
        $id = $a['id'];
        $outside = $b['id'];
        $companies = [$a['company']];
        $cases = [$id, $outside];
        DB::table('worker_complaints')->where('id', $id)->update(['version' => 2]);
        DB::table('worker_complaint_histories')->insert([
            'worker_complaint_id' => $id, 'actor_id' => $this->actor->id, 'action_type' => 'note_added',
            'previous_status' => 'masuk', 'new_status' => 'masuk', 'handling_note' => 'PRIVATE-SCOPED-HISTORY',
            'resulting_version' => 2, 'occurred_at' => '2026-12-02 09:00:00',
        ]);
        $beforeA = $this->snapshot($id);
        $beforeB = $this->snapshot($outside);
        $this->grant(['read_list', 'read_detail', 'read_description', 'read_reporter_identity', 'read_history',
            'read_history_notes', 'download_evidence', 'change_status', 'add_note'], $companies, $cases);

        DB::enableQueryLog();
        DB::flushQueryLog();
        try {
            $web = $this->safe($this->get(self::WEB.'?q=MATCH&per_page=1'), 200)->assertSee('MATCH-ALLOWED')
                ->assertDontSee('MATCH-OUTSIDE')->assertDontSee('PRIVATE-TITLE-ALLOWED')->assertDontSee('PRIVATE-DESCRIPTION-ALLOWED');
            $this->assertSame(1, $web->viewData('items')->total());
            $this->assertSame(1, $web->viewData('items')->lastPage());
            $this->safe($this->getJson(self::API.'?q=MATCH&per_page=1'), 200)->assertJsonPath('meta.total', 1)
                ->assertJsonPath('meta.last_page', 1)->assertJsonPath('data.0.ticket_number', 'MATCH-ALLOWED')
                ->assertJsonMissingPath('data.0.title')->assertJsonMissingPath('data.0.description')->assertDontSee('MATCH-OUTSIDE');
            $this->safe($this->getJson(self::API.'?q=PRIVATE-TITLE-OUTSIDE'), 200)->assertJsonPath('meta.total', 0);
            $this->safe($this->getJson(self::API.'?q=PRIVATE-TITLE-ALLOWED'), 200)->assertJsonPath('meta.total', 0);
            foreach (DB::getQueryLog() as $entry) {
                $this->assertDoesNotMatchRegularExpression('/"title"|"description"/', $entry['query']);
            }
        } finally {
            DB::disableQueryLog();
        }

        $missing = 999999;
        $input = ['action' => 'status_changed', 'new_status' => 'diverifikasi', 'expected_version' => 1, 'handling_note' => 'PRIVATE-DENIED-NOTE'];
        foreach ([
            fn (int $case) => $this->get(self::WEB.'/'.$case),
            fn (int $case) => $this->getJson(self::API.'/'.$case),
            fn (int $case) => $this->get(self::WEB.'/'.$case.'/bukti'),
            fn (int $case) => $this->write('web', $case, $input),
            fn (int $case) => $this->write('api', $case, $input),
        ] as $request) {
            $denied = $this->safe($request($outside), 404)->assertDontSee('OUTSIDE')->assertDontSee($b['key']);
            $this->assertSame($this->safe($request($missing), 404)->getContent(), $denied->getContent());
        }

        $this->safe($this->getJson(self::API.'/'.$id), 200)->assertJsonPath('data.reporter.display_name', 'PRIVATE-REPORTER-ALLOWED');
        $this->grant(['read_list', 'read_detail', 'read_history'], $companies, $cases);
        $this->safe($this->get(self::WEB.'?q=MATCH'), 200)->assertSee('MATCH-ALLOWED');
        $this->safe($this->get(self::WEB.'/'.$id), 200)->assertSee('Catatan ditambahkan')->assertDontSee('PRIVATE-SCOPED-HISTORY')
            ->assertDontSee('PRIVATE-REPORTER-ALLOWED')->assertDontSee('name="expected_version"', false)->assertDontSee('/penanganan');
        $this->safe($this->getJson(self::API.'/'.$id), 200)->assertJsonPath('data.history.data.0.action_type', 'note_added')
            ->assertJsonMissingPath('data.history.data.0.handling_note')->assertJsonMissingPath('data.actions')
            ->assertJsonMissingPath('data.reporter')->assertDontSee($a['key'])->assertDontSee('company_ids');
        $this->safe($this->get(self::WEB.'/'.$id.'/bukti'), 403);
        $this->safe($this->write('api', $id, $input), 403);

        $this->grant(['read_detail', 'download_evidence'], $companies, $cases);
        $this->attachment($a);
        $this->safe($this->get(self::WEB.'/'.$outside.'/bukti'), 404);
        $this->safe($this->write('web', $id, $input), 403);
        $this->grant(['read_detail', 'add_note'], $companies, $cases);
        $this->safe($this->write('api', $id, $input), 403);
        $this->grant(['read_detail', 'change_status'], $companies, $cases);
        $this->safe($this->write('web', $id, ['action' => 'note_added', 'expected_version' => 2, 'handling_note' => 'Synthetic denied']), 403);

        $this->instance(WorkerComplaintAccessPolicy::class, new WorkerComplaintAccessPolicy);
        $this->actingAs(User::factory()->make(['role' => 'pemerintah', 'is_active' => false]));
        $this->safe($this->get(self::WEB), 403);
        $this->safe($this->getJson(self::API.'/'.$id), 403);
        $this->safe($this->get(self::WEB.'/'.$id.'/bukti'), 403);
        $this->safe($this->write('api', $id, $input), 403);
        $this->assertSame($beforeA, $this->snapshot($id));
        $this->assertSame($beforeB, $this->snapshot($outside));
    }

    private function complaint(string $ticket, string $sentinel): array
    {
        $reporter = DB::table('jobseeker_profiles')->insertGetId([
            'user_id' => User::factory()->create(['role' => 'pencari_kerja', 'name' => 'PRIVATE-REPORTER-'.$sentinel])->id,
        ]);
        $company = DB::table('company_profiles')->insertGetId([
            'user_id' => User::factory()->create(['role' => 'perusahaan'])->id,
            'company_name' => 'Synthetic company '.$sentinel,
        ]);
        $id = DB::table('worker_complaints')->insertGetId([
            'ticket_number' => $ticket, 'jobseeker_profile_id' => $reporter, 'company_profile_id' => $company,
            'complaint_type' => 'lainnya', 'title' => 'PRIVATE-TITLE-'.$sentinel, 'description' => 'PRIVATE-DESCRIPTION-'.$sentinel,
            'handled_by' => $this->handler,
        ]);

        $key = 'v1/'.$id.'/'.bin2hex(random_bytes(16)).'.pdf';
        DB::table('worker_complaints')->where('id', $id)->update(['evidence_file' => $key]);
        $path = $this->root.DIRECTORY_SEPARATOR.$key;
        $this->assertTrue(mkdir(dirname($path), 0700, true));
        $this->assertSame(strlen(self::PDF), file_put_contents($path, self::PDF));
        $hash = hash_file('sha256', $path);
        $this->assertSame(hash('sha256', self::PDF), $hash);

        return compact('id', 'company', 'key', 'path', 'hash');
    }

    private function grant(array $capabilities, array $companies, array $cases): void
    {
        $policy = Mockery::mock(WorkerComplaintAccessPolicy::class)->makePartial();
        $policy->shouldReceive('grant')->with($this->actor)->andReturn([
            'capabilities' => $capabilities, 'company_ids' => $companies, 'complaint_ids' => $cases,
        ]);
        $this->instance(WorkerComplaintAccessPolicy::class, $policy);
    }

    private function provenance(array ...$cases): void
    {
        $provider = Mockery::mock(WorkerComplaintEvidenceProvenanceProvider::class);
        foreach ($cases as $case) {
            $provider->shouldReceive('verifies')->with($case['id'], $case['key'])->andReturnTrue();
        }
        $this->instance(WorkerComplaintEvidenceProvenanceProvider::class, $provider);
    }

    private function write(string $transport, int $id, array $payload): TestResponse
    {
        if ($transport === 'api') {
            return $this->patchJson(self::API.'/'.$id.'/penanganan', $payload, ['X-CSRF-TOKEN' => self::TOKEN]);
        }

        $payload['expected_version'] = (string) $payload['expected_version'];

        return $this->post(self::WEB.'/'.$id.'/penanganan', ['_method' => 'PATCH', '_token' => self::TOKEN] + $payload);
    }

    private function attachment(array $case): void
    {
        $response = $this->safe($this->get(self::WEB.'/'.$case['id'].'/bukti'), 200)
            ->assertHeader('Content-Type', 'application/pdf')->assertHeader('Content-Length', (string) strlen(self::PDF))
            ->assertHeader('Content-Disposition', 'attachment; filename=bukti-pengaduan.pdf')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertSame(self::PDF, $response->getContent());
        $this->assertStringNotContainsString($case['key'], json_encode($response->headers->all(), JSON_THROW_ON_ERROR));
        $this->assertFileExists($case['path']);
        $this->assertSame($case['hash'], hash_file('sha256', $case['path']));
    }

    private function snapshot(int $id): array
    {
        return [
            'case' => (array) DB::table('worker_complaints')->find($id),
            'history' => DB::table('worker_complaint_histories')->where('worker_complaint_id', $id)->orderBy('resulting_version')
                ->get()->map(fn ($row) => (array) $row)->all(),
        ];
    }

    private function safe(TestResponse $response, int $status): TestResponse
    {
        $response->assertStatus($status);
        $this->assertTrue($response->headers->hasCacheControlDirective('private'));
        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));

        return $response;
    }
}
