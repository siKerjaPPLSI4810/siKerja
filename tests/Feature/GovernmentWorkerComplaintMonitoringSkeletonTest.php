<?php

namespace Tests\Feature;

use App\Http\Controllers\Government\WorkerComplaintMonitoringController;
use App\Http\Controllers\Government\WorkerComplaintEvidenceController;
use App\Models\User;
use DOMDocument;
use DOMXPath;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ViewErrorBag;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class GovernmentWorkerComplaintMonitoringSkeletonTest extends TestCase
{
    private const ROUTE = 'government.worker-complaints.index';

    public function test_only_the_five_read_routes_and_two_handling_routes_are_registered(): void
    {
        $routes = collect(Route::getRoutes()->getRoutes())->filter(
            fn ($route) => str_contains($route->uri(), 'pengaduan-pekerja')
                || str_starts_with($route->getName() ?? '', 'government.worker-complaints.')
                || $route->getControllerClass() === WorkerComplaintMonitoringController::class
        )->values();

        $this->assertCount(7, $routes);
        $routes = $routes->keyBy(fn ($route) => $route->getName());
        $route = $routes->get(self::ROUTE);
        $this->assertSame(self::ROUTE, $route->getName());
        $this->assertSame('/pemerintah/pengaduan-pekerja', route(self::ROUTE, [], false));
        $this->assertSame(['GET', 'HEAD'], $route->methods());
        $this->assertSame(['web', 'auth', 'can:access-government'], $route->gatherMiddleware());
        $this->assertSame(WorkerComplaintMonitoringController::class.'@index', $route->getActionName());

        foreach ([
            'show' => ['pemerintah/pengaduan-pekerja/{complaint}', WorkerComplaintMonitoringController::class.'@show'],
            'evidence.download' => ['pemerintah/pengaduan-pekerja/{complaint}/bukti', WorkerComplaintEvidenceController::class.'@download'],
        ] as $name => [$uri, $action]) {
            $web = $routes->get('government.worker-complaints.'.$name);
            $this->assertNotNull($web);
            $this->assertSame($uri, $web->uri());
            $this->assertSame(['GET', 'HEAD'], $web->methods());
            $this->assertSame(['web', 'auth', 'can:access-government'], $web->gatherMiddleware());
            $this->assertSame($action, $web->getActionName());
        }

        foreach (['index' => 'pemerintah/api/pengaduan-pekerja', 'show' => 'pemerintah/api/pengaduan-pekerja/{complaint}'] as $method => $uri) {
            $api = $routes->get('government.worker-complaints.api.'.$method);
            $this->assertNotNull($api);
            $this->assertSame($uri, $api->uri());
            $this->assertSame(['GET', 'HEAD'], $api->methods());
            $this->assertSame(['web', 'auth', 'can:access-government'], $api->gatherMiddleware());
            $this->assertSame(\App\Http\Controllers\Government\WorkerComplaintMonitoringDataController::class.'@'.$method, $api->getActionName());
        }
        foreach ([
            'update' => ['pemerintah/pengaduan-pekerja/{complaint}/penanganan', WorkerComplaintMonitoringController::class],
            'api.update' => ['pemerintah/api/pengaduan-pekerja/{complaint}/penanganan', \App\Http\Controllers\Government\WorkerComplaintMonitoringDataController::class],
        ] as $name => [$uri, $controller]) {
            $write = $routes->get('government.worker-complaints.'.$name);
            $this->assertNotNull($write);
            $this->assertSame($uri, $write->uri());
            $this->assertSame(['PATCH'], $write->methods());
            $this->assertSame(['web', 'auth', 'can:access-government'], $write->gatherMiddleware());
            $this->assertSame($controller.'@update', $write->getActionName());
        }
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route(self::ROUTE))->assertRedirect(route('login'));
    }

    #[DataProvider('deniedActors')]
    public function test_accounts_without_government_access_are_forbidden(string $role, bool $active): void
    {
        $this->actingAs(User::factory()->make(['role' => $role, 'is_active' => $active]))
            ->get(route(self::ROUTE))->assertForbidden();
    }

    public static function deniedActors(): array
    {
        return [
            'company' => ['perusahaan', true],
            'jobseeker' => ['pencari_kerja', true],
            'inactive government' => ['pemerintah', false],
        ];
    }

    public function test_active_government_sees_disconnected_list_without_sql(): void
    {
        $this->actingAsGovernment();

        $response = $this->withoutSql(fn () => $this->get(route(self::ROUTE, [
            'q' => 'unused-search', 'status' => 'masuk', 'complaint_type' => 'lainnya', 'page' => 2,
        ])));

        $response->assertOk()->assertViewIs('government.worker-complaints.index')
            ->assertSeeText('Pengaduan Hak Pekerja')
            ->assertSeeText('Periksa dan pantau penanganan pengaduan hak pekerja.')
            ->assertSeeText('Informasi pengaduan merupakan laporan yang memerlukan pemeriksaan lebih lanjut.')
            ->assertSeeText('Daftar pengaduan akan tersedia setelah integrasi sumber data dan kewenangan akses selesai.')
            ->assertDontSeeText('Belum ada pengaduan')
            ->assertDontSeeText('unused-search');
        foreach (['private', 'no-store'] as $directive) {
            $this->assertTrue($response->headers->hasCacheControlDirective($directive));
        }

        $page = $this->parseHtml($response->getContent());
        $url = route(self::ROUTE);
        $this->assertSame(1, $page->query("//nav//a[@href='$url' and @aria-current='page' and contains(@class, 'btn-light') and normalize-space(.)='Pengaduan Pekerja']")->length);
        $this->assertSame(1, $page->query('//nav//a[@aria-current]')->length);
        foreach (['company-inspections', 'salary-report-monitoring', 'salary-compliance-monitoring'] as $feature) {
            $existingUrl = route("government.$feature.index");
            $this->assertSame(1, $page->query("//nav//a[@href='$existingUrl' and not(@aria-current)]")->length);
        }
        $this->assertDisabledControls($page, [
            'complaint-search' => 'Cari pengaduan', 'complaint-status' => 'Status', 'complaint-type' => 'Jenis pengaduan',
        ], ['Terapkan filter', 'Reset']);

        $this->assertSame(1, $page->query('//main//table')->length);
        $this->assertSame(1, $page->query("//main//*[@role='region' and @tabindex='0' and contains(@class, 'table-responsive')]/table/caption")->length);
        $this->assertSame([
            'Nomor tiket', 'Perusahaan', 'Jenis pengaduan', 'Tanggal masuk', 'Status', 'Aksi',
        ], array_map(fn ($cell) => trim($cell->textContent), iterator_to_array($page->query("//main//thead//th[@scope='col']"))));
        $this->assertSame(1, $page->query('//main//tbody/tr')->length);
        $this->assertSame(1, $page->query('//main//tbody//td')->length);
        $this->assertSame(1, $page->query("//main//tbody/tr/td[@colspan='6' and contains(., 'Data pengaduan belum terhubung.')]")->length);
        $this->assertDoesNotMatchRegularExpression('/\d/u', $page->evaluate('string(//main)'));
        $this->assertSame(0, $page->query('//main//a | //main//form | //main//*[contains(@class, "pagination")]')->length);
    }

    public function test_detail_template_renders_only_supplied_safe_projection_without_sql(): void
    {
        $this->actingAsGovernment();
        $html = $this->withoutSql(fn () => view('government.worker-complaints.show', [
            'errors' => new ViewErrorBag,
            'showComplaintListLink' => true,
            'complaint' => [
                'ticket_number' => 'SYN-001', 'company_name' => 'Perusahaan sintetis',
                'complaint_type_label' => 'Lainnya', 'status_label' => 'Masuk', 'submitted_at' => null,
            ],
        ])->render());
        $page = $this->parseHtml($html);

        $this->assertSame('Detail Pengaduan', trim($page->evaluate('string(//main//h1)')));
        $this->assertSame(5, $page->query('//main//dl/dt')->length);
        $this->assertSame(5, $page->query('//main//dl/dd')->length);
        $this->assertSame(1, $page->query("//main//dl/dd[normalize-space(.)='Tanggal belum tersedia']")->length);
        $this->assertSame(0, $page->query("//main//section[@aria-labelledby='complaint-chronology-heading' or @aria-labelledby='complaint-evidence-heading' or @aria-labelledby='complaint-history-heading']")->length);
        $this->assertDisabledControls($page, [
            'complaint-next-status' => 'Status berikutnya', 'complaint-follow-up' => 'Catatan tindak lanjut',
            'complaint-reason' => 'Alasan tindakan',
        ], ['Simpan tindak lanjut']);
        $this->assertSame(0, $page->query('//main//form | //main//*[@formaction or @download] | //main//input[@type="hidden"]')->length);
        $this->assertSame(1, $page->query('//main//a')->length);
        $this->assertSame(route(self::ROUTE), $page->evaluate('string(//main//a[normalize-space(.)="Kembali ke daftar"]/@href)'));
        $this->assertSame(0, $page->query('//nav//a[@href="'.route(self::ROUTE).'" and @aria-current]')->length);
    }

    private function actingAsGovernment(): void
    {
        $this->actingAs(User::factory()->make(['role' => 'pemerintah', 'is_active' => true]));
    }

    private function withoutSql(callable $render): mixed
    {
        $this->assertTrue($this->app->environment('testing'));
        $this->assertFalse($this->app->configurationIsCached());
        $this->assertSame('array', config('session.driver'));
        $this->assertSame('array', config('cache.default'));
        $connection = DB::connection();
        $this->assertSame('sqlite', $connection->getDriverName());
        $this->assertSame(':memory:', $connection->getDatabaseName());
        $this->assertEmpty($connection->getConfig('url'));
        $this->assertSame(1, (int) $connection->selectOne('PRAGMA foreign_keys')->foreign_keys);

        $connection->flushQueryLog();
        $connection->enableQueryLog();
        try {
            $result = $render();
            $this->assertSame([], $connection->getQueryLog());

            return $result;
        } finally {
            $connection->disableQueryLog();
        }
    }

    private function parseHtml(string $html): DOMXPath
    {
        $document = new DOMDocument;
        $document->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);

        return new DOMXPath($document);
    }

    private function assertDisabledControls(DOMXPath $page, array $labels, array $buttons): void
    {
        $this->assertSame(count($labels), $page->query('//main//fieldset[@disabled]//*[self::input or self::select or self::textarea]')->length);
        foreach ($labels as $id => $label) {
            $this->assertSame(1, $page->query("//main//fieldset[@disabled]//*[@id='$id']")->length);
            $this->assertSame($label, trim($page->evaluate("string(//main//label[@for='$id'])")));
        }
        $this->assertSame(count($buttons), $page->query('//main//fieldset[@disabled]//button')->length);
        foreach ($buttons as $label) {
            $this->assertSame(1, $page->query("//main//fieldset[@disabled]//button[@type='button' and normalize-space(.)='$label']")->length);
        }
    }
}
