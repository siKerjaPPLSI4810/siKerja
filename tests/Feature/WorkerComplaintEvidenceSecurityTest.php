<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\WorkerComplaintAccessPolicy;
use App\Services\WorkerComplaintEvidenceProvenanceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Testing\TestResponse;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class WorkerComplaintEvidenceSecurityTest extends TestCase
{
    use RefreshDatabase;

    private const PDF = "%PDF-1.4\nSynthetic fixture\n%%EOF\n";

    private int $case;
    private int $outside;
    private int $company;
    private int $otherCompany;
    private string $fixture;
    private string $root;

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertTrue($this->app->environment('testing'));
        $base = realpath(sys_get_temp_dir());
        $this->assertNotFalse($base);
        $this->fixture = $base.DIRECTORY_SEPARATOR.'complaint-fixture-'.bin2hex(random_bytes(12));
        $this->root = $this->fixture.DIRECTORY_SEPARATOR.'private';
        $this->assertTrue(mkdir($this->root, 0700, true));
        $this->beforeApplicationDestroyed(fn () => File::deleteDirectory($this->fixture));

        $disk = config('filesystems.disks.complaint_evidence');
        $this->assertSame([
            'driver' => 'local', 'root' => storage_path('app/complaint-evidence'), 'visibility' => 'private',
            'directory_visibility' => 'private', 'serve' => false, 'throw' => true,
        ], $disk);
        $this->assertNotContains($disk['root'], config('filesystems.links'));
        config(['filesystems.disks.complaint_evidence.root' => $this->root]);

        $reporter = DB::table('jobseeker_profiles')->insertGetId([
            'user_id' => User::factory()->create(['role' => 'pencari_kerja'])->id,
        ]);
        $this->company = $this->company('Synthetic company');
        $this->otherCompany = $this->company('Outside company');
        $this->case = $this->complaint($reporter, $this->company, 'SYN-OWNED');
        $this->outside = $this->complaint($reporter, $this->otherCompany, 'SYN-OUTSIDE');
        $this->actingAs(User::factory()->make(['role' => 'pemerintah', 'is_active' => true]));
        config(['worker_complaint_monitoring.enabled' => true]);
        $this->grant();
    }

    public function test_real_default_provider_rejects_an_existing_canonical_reference(): void
    {
        $key = $this->key();
        $this->setKey($key);
        $path = $this->write($key, self::PDF);
        $before = hash_file('sha256', $path);
        $this->assertFalse(app(WorkerComplaintEvidenceProvenanceProvider::class)->verifies($this->case, $key));

        $this->unavailable($this->get($this->url()))->assertDontSee($key);
        $this->assertSame($before, hash_file('sha256', $path));
    }

    #[DataProvider('invalidReferences')]
    public function test_invalid_or_absent_reference_is_denied_before_provider(string|null $template): void
    {
        $key = $template === null ? null : str_replace('{case}', (string) $this->case, $template);
        $this->setKey($key);
        $provider = Mockery::mock(WorkerComplaintEvidenceProvenanceProvider::class);
        $provider->shouldNotReceive('verifies');
        $this->app->instance(WorkerComplaintEvidenceProvenanceProvider::class, $provider);

        $this->unavailable($this->get($this->url()));
    }

    public static function invalidReferences(): array
    {
        $file = str_repeat('a', 32).'.pdf';

        return array_map(fn ($key) => [$key], [
            'null' => null, 'empty' => '', 'whitespace' => " \t\r\n\v\f",
            'legacy' => 'legacy/'.$file, 'unix absolute' => '/v1/{case}/'.$file,
            'drive absolute' => 'C:\v1\{case}\old.pdf', 'drive relative' => 'C:v1/{case}/'.$file,
            'unc' => '\\\\server\\share\\file.pdf', 'backslash' => 'v1\\{case}\\'.$file,
            'dot' => 'v1/{case}/./'.$file, 'traversal' => 'v1/{case}/../'.$file, 'double slash' => 'v1//{case}/'.$file,
            'encoded' => 'v1/{case}/%2e%2e/'.$file, 'nul' => 'v1/{case}/'.$file."\0",
            'control' => 'v1/{case}/'.$file."\r\nX-Untrusted: yes", 'short token' => 'v1/{case}/abc.pdf',
            'upper token' => 'v1/{case}/'.str_repeat('A', 32).'.pdf', 'upper extension' => 'v1/{case}/'.str_repeat('a', 32).'.PDF',
            'leading zero case' => 'v1/0{case}/'.$file, 'cross case' => 'v1/999999/'.$file,
            'bad extension' => 'v1/{case}/'.str_repeat('a', 32).'.svg',
        ]);
    }

    public function test_independent_download_rechecks_permissions_scope_and_request_parameters(): void
    {
        $key = $this->key();
        $this->setKey($key);
        $this->approve($key, 1);
        $this->get('/pemerintah/pengaduan-pekerja/'.$this->case)->assertOk()->assertSeeText('Periksa dan unduh bukti');

        $this->grant(['read_detail']);
        $this->get($this->url())->assertForbidden();
        $this->grant(['download_evidence']);
        $this->get($this->url())->assertForbidden();
        $this->grant(companies: [$this->otherCompany]);
        $outside = $this->unavailable($this->get($this->url()));
        $missing = $this->unavailable($this->get('/pemerintah/pengaduan-pekerja/99999/bukti'));
        $this->assertSame($outside->getContent(), $missing->getContent());

        $this->grant();
        foreach (['path', 'disk', 'filename', 'owner', 'verified', 'scope'] as $field) {
            $this->get($this->url().'?'.$field.'=UNTRUSTED')->assertUnprocessable()->assertDontSee('UNTRUSTED');
        }
        $this->unavailable($this->get('/pemerintah/pengaduan-pekerja/01/bukti'));
    }

    public function test_wrong_case_provenance_and_duplicates_outside_scope_are_denied(): void
    {
        $key = $this->key();
        $this->setKey($key);
        $provider = Mockery::mock(WorkerComplaintEvidenceProvenanceProvider::class);
        $provider->shouldReceive('verifies')->with($this->case, $key)->once()->andReturnFalse();
        $this->app->instance(WorkerComplaintEvidenceProvenanceProvider::class, $provider);

        $this->unavailable($this->get($this->url()));
        $this->approve($key, 2);
        foreach ([$key, strtoupper($key)] as $duplicate) {
            $this->setKey($duplicate, $this->outside);
            $this->unavailable($this->get($this->url()))->assertDontSee($duplicate)->assertDontSee('SYN-OUTSIDE');
        }
    }

    public function test_sensitive_provider_failure_is_logged_without_its_message(): void
    {
        $key = $this->key();
        $this->setKey($key);
        $provider = Mockery::mock(WorkerComplaintEvidenceProvenanceProvider::class);
        $provider->shouldReceive('verifies')->with($this->case, $key)->once()
            ->andThrow(new RuntimeException('PRIVATE-FILESYSTEM-SENTINEL'));
        $this->app->instance(WorkerComplaintEvidenceProvenanceProvider::class, $provider);
        config(['app.debug' => true]);
        Log::spy();

        $response = $this->get($this->url(), ['Accept' => 'application/json']);
        $response->assertInternalServerError()->assertDontSee('PRIVATE-FILESYSTEM-SENTINEL')->assertDontSee($key);
        $this->assertStringStartsWith('text/html', $response->headers->get('Content-Type'));
        Log::shouldHaveReceived('error')->once()->with('worker_complaint_web_failed', ['category' => 'internal']);
    }

    public function test_unsupported_platform_denies_even_verified_reference_and_regular_file(): void
    {
        if (PHP_OS_FAMILY === 'Linux' || (PHP_OS_FAMILY === 'Windows' && PHP_VERSION_ID === 80427 && PHP_INT_SIZE === 8)) {
            $this->markTestSkipped('This assertion requires a platform outside the resolver allowlist.');
        }

        $key = $this->key();
        $this->setKey($key);
        $this->approve($key, 1);
        $path = $this->write($key, self::PDF);

        $this->unavailable($this->get($this->url(), ['If-None-Match' => '*', 'Range' => 'bytes=0-5']));
        $this->assertSame(hash('sha256', self::PDF), hash_file('sha256', $path));
    }

    #[DataProvider('junctionPositions')]
    public function test_windows_junction_is_denied_when_fixture_can_be_created(string $position): void
    {
        if (PHP_OS_FAMILY !== 'Windows') {
            $this->markTestSkipped('This fixture requires Windows junction support.');
        }

        $key = $this->key();
        $this->setKey($key);
        [$link, $target, $suffix] = match ($position) {
            'root' => [$this->root.'-alias', $this->root, $key],
            'parent within root' => [$this->root.'\\v1', $this->root.'\\other', $this->case.'/'.basename($key)],
            default => [$this->root.'\\v1', $this->fixture.'\\outside', $this->case.'/'.basename($key)],
        };
        $file = $target.'\\'.$suffix;
        $this->assertTrue(mkdir(dirname($file), 0700, true));
        $this->assertSame(strlen(self::PDF), file_put_contents($file, self::PDF));
        $process = new Process(['cmd.exe', '/d', '/c', 'mklink', '/J', $link, $target]);
        if (0 !== $process->run()) {
            $this->markTestSkipped('Windows refused creation of an isolated junction fixture.');
        }
        try {
            if ($position === 'root') {
                config(['filesystems.disks.complaint_evidence.root' => $link]);
            }
            $this->approve($key, 1);
            $this->assertFileExists($link.DIRECTORY_SEPARATOR.$suffix);
            $this->unavailable($this->get($this->url()));
            $this->assertSame(self::PDF, file_get_contents($file));
        } finally {
            $this->assertTrue(rmdir($link));
        }
    }

    public static function junctionPositions(): array
    {
        return [['root'], ['parent within root'], ['parent outside root']];
    }

    #[DataProvider('attachments')]
    public function test_sends_exact_verified_attachment_and_keeps_domain_and_file_unchanged(
        string $extension, string $bytes, string $mime, string $filename,
    ): void {
        $this->requireSupportedFilesystem();
        $key = $this->key($extension);
        $this->setKey($key);
        $this->approve($key, 4);
        $path = $this->write($key, $bytes);
        $snapshot = $this->snapshot();

        $response = $this->get($this->url(), ['Range' => 'bytes=0-5', 'If-None-Match' => '*']);
        $response->assertOk()->assertHeader('Content-Type', $mime)->assertHeader('Content-Length', (string) strlen($bytes))
            ->assertHeader('Content-Disposition', 'attachment; filename='.$filename)->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeaderMissing('ETag')->assertHeaderMissing('Last-Modified')->assertHeaderMissing('Content-Range');
        $this->assertTrue($response->headers->hasCacheControlDirective('private'));
        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
        $this->assertSame($bytes, $response->getContent());
        $head = $this->call('HEAD', $this->url())->assertOk()->assertHeader('Content-Length', (string) strlen($bytes));
        $this->assertSame('', $head->getContent());
        $this->assertSame($snapshot, $this->snapshot());
        $this->assertSame(hash('sha256', $bytes), hash_file('sha256', $path));
    }

    public static function attachments(): array
    {
        return [
            'pdf' => ['pdf', self::PDF, 'application/pdf', 'bukti-pengaduan.pdf'],
            'jpeg' => ['jpeg', hex2bin('ffd8ffe000104a46494600010100000100010000ffd9'), 'image/jpeg', 'bukti-pengaduan.jpg'],
            'png' => ['png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aS9sAAAAASUVORK5CYII='), 'image/png', 'bukti-pengaduan.png'],
            'at limit' => ['pdf', str_pad(self::PDF, 5 * 1024 * 1024, ' '), 'application/pdf', 'bukti-pengaduan.pdf'],
        ];
    }

    #[DataProvider('rejectedContent')]
    public function test_rejects_unsafe_or_unavailable_contents(?string $content, bool $directory = false): void
    {
        $this->requireSupportedFilesystem();
        $key = $this->key();
        $this->setKey($key);
        $this->approve($key, 1);
        if ($directory) {
            $this->assertTrue(mkdir($this->root.'/'.$key, 0700, true));
        } elseif ($content !== null) {
            $this->write($key, $content);
        }
        $this->unavailable($this->get($this->url()));
    }

    public static function rejectedContent(): array
    {
        return [
            'missing' => [null], 'directory' => [null, true], 'empty' => [''],
            'oversize' => [str_pad(self::PDF, 5 * 1024 * 1024 + 1, ' ')],
            'mismatch' => [hex2bin('ffd8ffe000104a46494600010100000100010000ffd9')],
            'html' => ['<!doctype html><script>unsafe</script>'], 'svg' => ['<svg xmlns="http://www.w3.org/2000/svg"/>'],
            'executable' => ["\x7fELF".str_repeat("\0", 100)],
        ];
    }

    #[DataProvider('linkPositions')]
    public function test_rejects_symlink_components_and_root(string $position): void
    {
        $this->requireSupportedFilesystem();
        $key = $this->key();
        $this->setKey($key);
        $outside = $this->fixture.'/outside';
        $this->assertTrue(mkdir(dirname($outside.'/'.$key), 0700, true));
        file_put_contents($outside.'/'.$key, self::PDF);

        [$target, $link] = match ($position) {
            'root' => [$outside, $this->fixture.'/linked-root'],
            'parent' => [$outside.'/v1', $this->root.'/v1'],
            default => [$outside.'/'.$key, $this->root.'/'.$key],
        };
        if ($position === 'file') {
            $this->assertTrue(mkdir(dirname($link), 0700, true));
        }
        if (! @symlink($target, $link)) {
            $this->markTestSkipped('OS refused creation of an isolated symbolic link fixture.');
        }
        $this->approve($key, 1);
        if ($position === 'root') {
            config(['filesystems.disks.complaint_evidence.root' => $link]);
        }

        $this->unavailable($this->get($this->url()));
    }

    public static function linkPositions(): array
    {
        return [['root'], ['parent'], ['file']];
    }

    #[DataProvider('recheckChanges')]
    public function test_final_recheck_discards_buffer_if_case_changes(string $change): void
    {
        $this->requireSupportedFilesystem();
        $key = $this->key();
        $this->setKey($key);
        $path = $this->write($key, self::PDF);
        $this->approve($key, 1);
        $changed = false;
        DB::listen(function ($event) use ($change, &$changed): void {
            if (! $changed && str_contains($event->sql, 'LOWER(evidence_file)')) {
                $changed = true;
                $row = DB::table('worker_complaints')->where('id', $this->case);
                match ($change) {
                    'delete' => $row->delete(),
                    'scope' => $row->update(['company_profile_id' => $this->otherCompany]),
                    default => $row->update(['evidence_file' => null]),
                };
            }
        });
        $this->unavailable($this->get($this->url()));
        $this->assertTrue($changed);
        $this->assertSame(hash('sha256', self::PDF), hash_file('sha256', $path));
    }

    public static function recheckChanges(): array
    {
        return [['delete'], ['scope'], ['key']];
    }

    #[DataProvider('finalReferenceChanges')]
    public function test_final_recheck_discards_buffer_when_reference_becomes_unavailable(bool $duplicate): void
    {
        $this->requireSupportedFilesystem();
        $key = $this->key();
        $this->setKey($key);
        $path = $this->write($key, self::PDF);
        $hash = hash_file('sha256', $path);
        $expected = $this->snapshot();
        $calls = 0;
        $provider = Mockery::mock(WorkerComplaintEvidenceProvenanceProvider::class);
        $provider->shouldReceive('verifies')->with($this->case, $key)->twice()->andReturnUsing(
            function () use (&$calls, $duplicate, $key): bool {
                if (++$calls === 1) {
                    return true;
                }
                if ($duplicate) {
                    $this->setKey($key, $this->outside);
                }

                return $duplicate;
            }
        );
        $this->app->instance(WorkerComplaintEvidenceProvenanceProvider::class, $provider);

        $this->unavailable($this->get($this->url()))
            ->assertDontSee(self::PDF, false)->assertDontSee('%PDF-1.4', false)
            ->assertDontSee($key)->assertDontSee('SYN-OUTSIDE');
        $this->assertSame(2, $calls);
        if ($duplicate) {
            // The fixture adds the competing reference only during the final check.
            foreach ($expected[0] as &$row) {
                if ($row['id'] === $this->outside) {
                    $row['evidence_file'] = $key;
                }
            }
            unset($row);
        }
        $this->assertSame($expected, $this->snapshot());
        $this->assertFileExists($path);
        $this->assertSame($hash, hash_file('sha256', $path));
    }

    public static function finalReferenceChanges(): array
    {
        return [
            'provenance revoked on final check' => [false],
            'duplicate appears on final check' => [true],
        ];
    }

    private function requireSupportedFilesystem(): void
    {
        if (PHP_OS_FAMILY !== 'Linux' && (PHP_OS_FAMILY !== 'Windows' || PHP_VERSION_ID !== 80427 || PHP_INT_SIZE !== 8)) {
            $this->markTestSkipped('Real attachment verification requires an audited PHP filesystem implementation.');
        }
    }

    private function grant(array $caps = ['read_detail', 'download_evidence'], ?array $companies = null): void
    {
        $policy = Mockery::mock(WorkerComplaintAccessPolicy::class)->makePartial();
        $policy->shouldReceive('grant')->andReturn(['capabilities' => $caps, 'company_ids' => $companies ?? [$this->company]]);
        $this->app->instance(WorkerComplaintAccessPolicy::class, $policy);
    }

    private function approve(string $key, int $calls): void
    {
        $provider = Mockery::mock(WorkerComplaintEvidenceProvenanceProvider::class);
        $provider->shouldReceive('verifies')->with($this->case, $key)->times($calls)->andReturnTrue();
        $this->app->instance(WorkerComplaintEvidenceProvenanceProvider::class, $provider);
    }

    private function key(string $extension = 'pdf'): string
    {
        return 'v1/'.$this->case.'/'.str_repeat('a', 32).'.'.$extension;
    }

    private function setKey(?string $key, ?int $id = null): void
    {
        DB::table('worker_complaints')->where('id', $id ?? $this->case)->update(['evidence_file' => $key]);
    }

    private function write(string $key, string $bytes): string
    {
        $path = $this->root.DIRECTORY_SEPARATOR.$key;
        $this->assertTrue(mkdir(dirname($path), 0700, true));
        $this->assertSame(strlen($bytes), file_put_contents($path, $bytes));

        return $path;
    }

    private function snapshot(): array
    {
        return array_map(fn ($table) => DB::table($table)->orderBy('id')->get()->map(fn ($row) => (array) $row)->all(),
            ['worker_complaints', 'worker_complaint_histories']);
    }

    private function url(): string
    {
        return '/pemerintah/pengaduan-pekerja/'.$this->case.'/bukti';
    }

    private function unavailable(TestResponse $response): TestResponse
    {
        $response->assertNotFound()->assertSeeText('Bukti pengaduan tidak tersedia.')->assertHeaderMissing('Content-Disposition');
        $this->assertTrue($response->headers->hasCacheControlDirective('private'));
        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));

        return $response;
    }

    private function company(string $name): int
    {
        return DB::table('company_profiles')->insertGetId([
            'user_id' => User::factory()->create(['role' => 'perusahaan'])->id, 'company_name' => $name,
        ]);
    }

    private function complaint(int $reporter, int $company, string $ticket): int
    {
        return DB::table('worker_complaints')->insertGetId([
            'ticket_number' => $ticket, 'company_profile_id' => $company, 'jobseeker_profile_id' => $reporter,
            'complaint_type' => 'lainnya', 'title' => 'Synthetic', 'description' => 'Synthetic description',
        ]);
    }
}
