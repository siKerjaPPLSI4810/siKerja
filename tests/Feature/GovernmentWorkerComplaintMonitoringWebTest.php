<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\WorkerComplaintAccessPolicy;
use App\Services\WorkerComplaintEvidenceProvenanceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Mockery;
use Tests\TestCase;

class GovernmentWorkerComplaintMonitoringWebTest extends TestCase
{
    use RefreshDatabase;

    private const PATH = '/pemerintah/pengaduan-pekerja';
    private const API = '/pemerintah/api/pengaduan-pekerja';

    private int $company;
    private int $otherCompany;
    private int $reporter;
    private int $case;
    private int $outside;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = $this->company('Perusahaan Sintetis');
        $this->otherCompany = $this->company('Perusahaan Sintetis Luar');
        $actor = User::factory()->create(['role' => 'pencari_kerja', 'name' => 'REPORTER-SENTINEL']);
        $this->reporter = DB::table('jobseeker_profiles')->insertGetId(['user_id' => $actor->id]);
        $this->case = $this->complaint('CASE-001');
        $this->outside = $this->complaint('CASE-OUTSIDE', ['company_profile_id' => $this->otherCompany]);
    }

    public function test_guest_redirect_has_safe_intended_url_and_roles_are_rejected_before_queries(): void
    {
        config(['worker_complaint_monitoring.enabled' => true]);
        foreach ([self::PATH, $this->detail(), $this->detail().'/bukti'] as $path) {
            $this->safe($this->get($path.'?q=PRIVATE-INTENDED', ['Accept' => 'application/json']), 302)
                ->assertRedirect(route('login'))->assertSessionHas('url.intended', route('government.worker-complaints.index'));
        }

        foreach ([['perusahaan', true], ['pencari_kerja', true], ['pemerintah', false]] as [$role, $active]) {
            $this->actingAs(User::factory()->make(['role' => $role, 'is_active' => $active]));
            $this->assertNull(app(WorkerComplaintAccessPolicy::class)->grant(auth()->user()));
            foreach ([self::PATH, $this->detail(), $this->detail().'/bukti'] as $path) {
                $this->withoutSql($path, 403);
            }
        }
    }

    public function test_disabled_list_performs_no_policy_or_queries_and_invalid_scopes_are_rejected(): void
    {
        $this->government(false);
        $this->assertFalse(config('worker_complaint_monitoring.enabled'));
        $policy = Mockery::mock(WorkerComplaintAccessPolicy::class)->makePartial();
        $policy->shouldNotReceive('grant');
        $this->app->instance(WorkerComplaintAccessPolicy::class, $policy);
        $this->withoutSql(self::PATH.'?unsupported=secret', 200)->assertViewHas('state', 'disabled')
            ->assertSeeText('Data pengaduan belum terhubung.')->assertDontSee('CASE-001');
        $this->withoutSql($this->detail(), 503);
        $this->withoutSql($this->detail().'/bukti', 503);

        config(['worker_complaint_monitoring.enabled' => true]);
        $this->grant(['read_list'], ['company_ids' => []]);
        $this->withoutSql(self::PATH, 403);
        $this->withoutSql($this->detail(), 403);
        $this->grant(['read_list'], ['company_ids' => ['1']]);
        $this->withoutSql(self::PATH, 500);
    }

    public function test_active_government_can_open_the_complaint_menu_with_the_real_policy(): void
    {
        $this->government();
        $this->get(self::PATH)->assertOk()->assertSeeText('CASE-001')->assertSeeText('CASE-OUTSIDE')
            ->assertDontSeeText('Data pengaduan belum terhubung.');
    }

    public function test_real_grant_selects_the_first_500_company_ids_for_the_given_actor(): void
    {
        config(['worker_complaint_monitoring.enabled' => true]);
        $ids = [$this->company, $this->otherCompany];
        while (count($ids) < 501) {
            $ids[] = $this->company('Perusahaan '.count($ids));
        }

        $actor = User::factory()->make(['role' => 'pemerintah', 'is_active' => true]);
        $grant = app(WorkerComplaintAccessPolicy::class)->grant($actor);
        $this->assertSame(array_slice($ids, 0, 500), $grant['company_ids']);
        $this->assertEqualsCanonicalizing([
            'read_list', 'read_detail', 'read_description', 'read_reporter_identity', 'read_history',
            'read_history_notes', 'download_evidence', 'add_note', 'change_status',
        ], $grant['capabilities']);
    }

    public function test_scope_list_detail_and_api_projection_have_parity(): void
    {
        $this->government();
        $this->grant(['read_list', 'read_detail']);
        [$web, $queries] = $this->observe(fn () => $this->get(self::PATH.'?q=Sintetis'));
        $this->safe($web, 200)->assertSee('CASE-001')->assertDontSee('CASE-OUTSIDE')->assertDontSee('TITLE-SENTINEL');
        $this->budget($queries, 2, 4);
        $this->assertStringNotContainsString('complaint"."title', implode("\n", $queries));
        $api = $this->get(self::API.'?q=Sintetis')->assertOk()->json();
        $this->assertSame($api['meta']['total'], $web->viewData('items')->total());
        $webRow = $web->viewData('items')->items()[0];
        $this->assertSame($this->detail(), $webRow['detail_url']);
        unset($webRow['detail_url'], $api['data'][0]['detail_url']);
        $this->assertSame($api['data'][0], $webRow);

        $this->grant(['read_list', 'read_detail'], ['complaint_ids' => [$this->outside]]);
        $this->safe($this->get(self::PATH), 200)->assertSeeText('CASE-OUTSIDE')->assertDontSee('CASE-001');
        $this->grant(['read_list', 'read_detail'], ['company_ids' => [$this->company], 'complaint_ids' => [$this->outside]]);
        $this->safe($this->get(self::PATH), 200)->assertViewHas('state', 'empty');
        $this->grant(['read_list', 'read_detail'], ['company_ids' => [$this->company], 'complaint_ids' => [$this->case, $this->outside]]);
        $this->safe($this->get(self::PATH), 200)->assertSeeText('CASE-001')->assertDontSee('CASE-OUTSIDE');
        $outside = $this->safe($this->get(self::PATH.'/'.$this->outside), 404);
        $missing = $this->safe($this->get(self::PATH.'/999999'), 404);
        $this->assertSame($outside->getContent(), $missing->getContent());

        $this->grant(['read_list']);
        $this->safe($this->get(self::PATH), 200)->assertDontSee('Lihat detail');
        $this->withoutSql($this->detail(), 403);
        $this->grant(['read_detail']);
        $this->withoutSql(self::PATH, 403);
        [$detail, $queries] = $this->observe(fn () => $this->get($this->detail()));
        $this->safe($detail, 200)->assertDontSee('Kembali ke daftar');
        $this->budget($queries, 1, 4);
        $this->assertSame($this->get(self::API.'/'.$this->case)->assertOk()->json('data'), $detail->viewData('complaint'));
    }

    public function test_web_filters_validate_and_paginate_without_changing_api_rules(): void
    {
        $this->government();
        $this->grant(['read_list', 'read_detail']);
        $this->complaint('LITERAL!%_', ['created_at' => '2026-12-02 09:00:00']);
        $this->complaint('CASE-NEWEST', ['created_at' => '2026-12-02 09:00:00', 'status' => 'LEGACY-STATUS', 'complaint_type' => 'LEGACY-TYPE']);
        foreach ([1, 15, 50] as $size) {
            [$response, $queries] = $this->observe(fn () => $this->get(self::PATH.'?q=&status=&complaint_type=&per_page='.$size));
            $this->safe($response, 200)->assertSeeInOrder(['CASE-NEWEST', 'Status tidak dikenal'])
                ->assertDontSee('LEGACY-STATUS')->assertDontSee('LEGACY-TYPE');
            $this->assertSame('CASE-NEWEST', $response->viewData('items')->items()[0]['ticket_number']);
            $this->budget($queries, 2, 4);
        }
        $this->safe($this->get(self::PATH.'?per_page=1&page=2'), 200)->assertSeeText('LITERAL!%_')
            ->assertSee('per_page=1&amp;page=3', false);
        $this->safe($this->get(self::PATH.'?per_page=1&page=3'), 200)->assertSeeText('Tanggal belum tersedia');
        $this->safe($this->get(self::PATH.'?q='.rawurlencode('!%_').'&status=masuk&complaint_type=lainnya'), 200)
            ->assertSeeText('LITERAL!%_')->assertDontSee('CASE-001');
        $this->safe($this->get(self::PATH.'?page=100'), 200)->assertViewHas('state', 'out_of_range');
        $this->safe($this->get(self::PATH.'?q=TITLE-SENTINEL'), 200)->assertViewHas('state', 'filtered_empty');
        $this->get(self::API.'?status=&complaint_type=')->assertUnprocessable()->assertJsonValidationErrors(['status', 'complaint_type']);

        foreach (['status=%20', 'complaint_type=%09', 'status=PRIVATE', 'complaint_type=0', 'status[]=masuk',
            'q[]=PRIVATE', 'q='.str_repeat('x', 101), 'page=0', 'page=10001', 'per_page=51', 'per_page=0', 'PRIVATE=1'] as $invalid) {
            $this->withoutSql(self::PATH.'?'.$invalid, 422)->assertDontSee('PRIVATE')->assertSessionMissing('_old_input');
        }
    }

    public function test_detail_fields_are_conditional_and_escaped_with_bounded_history(): void
    {
        $this->government();
        $path = $this->detail();
        DB::table('worker_complaints')->where('id', $this->case)->update(['version' => 22]);
        foreach (range(2, 22) as $version) {
            DB::table('worker_complaint_histories')->insert([
                'worker_complaint_id' => $this->case, 'action_type' => $version === 2 ? 'note_added' : 'status_changed',
                'previous_status' => 'masuk', 'new_status' => 'diverifikasi', 'resulting_version' => $version,
                'handling_note' => 'PRIVATE-HISTORY-NOTE', 'occurred_at' => sprintf('2026-12-02 09:00:%02d', $version),
            ]);
        }
        $before = $this->snapshot();
        $this->grant(['read_detail']);
        $this->withoutSql($path.'?history_page=1', 403);
        [$base, $baseQueries] = $this->observe(fn () => $this->get($path));
        $this->safe($base, 200)->assertDontSee('TITLE-SENTINEL')->assertDontSee('REPORTER-SENTINEL')
            ->assertDontSee('Bukti pendukung')->assertDontSee('Riwayat penanganan');
        $this->budget($baseQueries, 1, 4);
        $this->assertDoesNotMatchRegularExpression('/description|jobseeker_profiles|worker_complaint_histories|evidence_file/', implode("\n", $baseQueries));

        $this->grant(['read_detail', 'read_reporter_identity']);
        [$reporter, $queries] = $this->observe(fn () => $this->get($path));
        $this->safe($reporter, 200)->assertSeeText('REPORTER-SENTINEL')->assertDontSee('TITLE-SENTINEL');
        $this->budget($queries, 1, 8);

        $this->grant(['read_detail', 'read_history']);
        [$history, $queries] = $this->observe(fn () => $this->get($path));
        $this->safe($history, 200)->assertSeeText('Riwayat berikutnya')->assertDontSee('PRIVATE-HISTORY-NOTE');
        $this->budget($queries, 3, 6);

        $this->grant(['read_list', 'read_detail', 'read_description', 'read_reporter_identity', 'read_history', 'download_evidence', 'add_note', 'change_status']);
        [$full, $queries] = $this->observe(fn () => $this->get($path));
        $this->safe($full, 200)->assertSee('TITLE-SENTINEL')->assertSee('<script>DESCRIPTION-SENTINEL</script>')
            ->assertDontSee('<script>DESCRIPTION-SENTINEL</script>', false)->assertSee('Kembali ke daftar')
            ->assertSee('expected_version')->assertSee('Simpan catatan')->assertSee('Simpan perubahan status')
            ->assertDontSee('PRIVATE-HISTORY-NOTE');
        $this->budget($queries, 3, 10);
        $this->safe($this->get($path.'?history_page=2'), 200)->assertSeeText('Catatan ditambahkan')->assertSeeText('Riwayat sebelumnya');
        $this->safe($this->get($path.'?history_page=3'), 200)->assertSeeText('Halaman riwayat di luar hasil');
        $this->withoutSql($path.'?history_page=0', 422);
        $this->safe($this->get(self::PATH), 200);
        $this->assertSame($before, $this->snapshot());

        DB::table('worker_complaint_histories')->where('resulting_version', 2)->delete();
        $this->safe($this->get($path, ['Accept' => 'application/json']), 500)->assertDontSee('CASE-001');
    }

    public function test_evidence_presentation_requires_capability_and_verification_without_file_access(): void
    {
        $this->government();
        $path = $this->detail();
        $this->grant(['read_detail', 'download_evidence', 'read_history']);
        $this->safe($this->get($path), 200)->assertSeeText('Belum ada referensi bukti.')
            ->assertSeeText('Belum ada riwayat penanganan yang tercatat.');
        $key = 'v1/'.$this->case.'/'.str_repeat('a', 32).'.pdf';
        DB::table('worker_complaints')->where('id', $this->case)->update(['evidence_file' => $key]);
        [$unverified, $queries] = $this->observe(fn () => $this->get($path));
        $this->safe($unverified, 200)->assertSeeText('Referensi bukti tercatat dan belum terverifikasi.')->assertDontSee($key);
        $this->budget($queries, 4, 8);
        $provider = Mockery::mock(WorkerComplaintEvidenceProvenanceProvider::class);
        $provider->shouldReceive('verifies')->with($this->case, $key)->andReturnTrue();
        $this->app->instance(WorkerComplaintEvidenceProvenanceProvider::class, $provider);

        config(['filesystems.disks.complaint_evidence.root' => null]);
        [$verified, $queries] = $this->observe(fn () => $this->get($path));
        $this->safe($verified, 200)->assertSeeText('Periksa dan unduh bukti')
            ->assertSeeText('File akan diperiksa ketika unduhan diminta.')->assertDontSee($key);
        $this->budget($queries, 5, 8);
        $this->get(self::API.'/'.$this->case)->assertOk()->assertJsonPath('data.evidence.state', 'recorded_unverified');
        DB::table('worker_complaints')->where('id', $this->outside)->update(['evidence_file' => strtoupper($key)]);
        $this->safe($this->get($path), 200)->assertSeeText('Bukti pengaduan tidak tersedia.')->assertDontSee('Periksa dan unduh bukti');
    }

    public function test_html_errors_are_sanitized_under_debug_and_missing_schema_is_unavailable(): void
    {
        $this->government();
        $this->grant(['read_list', 'read_detail']);
        config(['app.debug' => true]);
        Log::spy();
        DB::listen(function ($event): void {
            if (str_contains($event->sql, 'AS missing_company')) {
                throw new \RuntimeException('DATABASE-EXCEPTION-SENTINEL');
            }
        });
        $this->safe($this->get(self::PATH, ['Accept' => 'application/json']), 500)
            ->assertDontSee('DATABASE-EXCEPTION-SENTINEL')->assertDontSee('CASE-001');
        Log::shouldHaveReceived('error')->once()->with('worker_complaint_web_failed', ['category' => 'internal']);
        $this->safe($this->patch($this->detail()), 405)->assertHeader('Allow', 'GET, HEAD');

        Schema::drop('worker_complaint_histories');
        $this->grant(['read_detail', 'read_history']);
        $this->safe($this->get($this->detail()), 503);
        $this->get(self::API.'/999999')->assertNotFound()->assertHeader('Content-Type', 'application/json');
    }

    private function government(bool $enabled = true): void
    {
        config(['worker_complaint_monitoring.enabled' => $enabled]);
        $this->actingAs(User::factory()->make(['role' => 'pemerintah', 'is_active' => true]));
    }

    private function grant(array $capabilities, ?array $scope = null): void
    {
        $policy = Mockery::mock(WorkerComplaintAccessPolicy::class)->makePartial();
        $policy->shouldReceive('grant')->andReturn(['capabilities' => $capabilities] + ($scope ?? ['company_ids' => [$this->company]]));
        $this->app->instance(WorkerComplaintAccessPolicy::class, $policy);
    }

    private function safe(TestResponse $response, int $status): TestResponse
    {
        $response->assertStatus($status);
        $this->assertStringStartsWith('text/html', $response->headers->get('Content-Type'));
        $this->assertTrue($response->headers->hasCacheControlDirective('private'));
        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));

        return $response;
    }

    private function observe(callable $action): array
    {
        $connection = DB::connection();
        $connection->flushQueryLog();
        $connection->enableQueryLog();
        try {
            $response = $action();

            return [$response, array_column($connection->getQueryLog(), 'query')];
        } finally {
            $connection->disableQueryLog();
        }
    }

    private function withoutSql(string $path, int $status): TestResponse
    {
        [$response, $queries] = $this->observe(fn () => $this->get($path, ['Accept' => 'application/json']));
        $this->assertSame([], $queries);

        return $this->safe($response, $status);
    }

    private function budget(array $queries, int $domain, int $metadata): void
    {
        $schema = array_filter($queries, fn ($sql) => str_contains($sql, 'pragma_table_xinfo') || str_contains($sql, '.sqlite_master'));
        $this->assertCount($metadata, $schema, implode("\n", $queries));
        $this->assertCount($domain, array_diff($queries, $schema), implode("\n", $queries));
    }

    private function detail(): string
    {
        return self::PATH.'/'.$this->case;
    }

    private function snapshot(): array
    {
        return array_map(fn ($table) => DB::table($table)->orderBy('id')->get()->map(fn ($row) => (array) $row)->all(),
            ['worker_complaints', 'worker_complaint_histories']);
    }

    private function company(string $name): int
    {
        return DB::table('company_profiles')->insertGetId([
            'user_id' => User::factory()->create(['role' => 'perusahaan'])->id, 'company_name' => $name,
        ]);
    }

    private function complaint(string $ticket, array $values = []): int
    {
        return DB::table('worker_complaints')->insertGetId($values + [
            'ticket_number' => $ticket, 'company_profile_id' => $this->company, 'jobseeker_profile_id' => $this->reporter,
            'complaint_type' => 'lainnya', 'title' => 'TITLE-SENTINEL', 'description' => '<script>DESCRIPTION-SENTINEL</script>',
            'handling_notes' => 'PRIVATE-LEGACY-NOTE',
        ]);
    }
}
