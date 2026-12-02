<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\SalaryComplianceAccessPolicy;
use App\Services\SalaryComplianceComparisonContextPolicy;
use DOMDocument;
use DOMXPath;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class GovernmentSalaryComplianceMonitoringSkeletonTest extends TestCase
{
    private const ROUTE = 'government.salary-compliance-monitoring.index';

    public function test_named_route_is_read_only_and_uses_government_middleware(): void
    {
        $route = Route::getRoutes()->getByName(self::ROUTE);

        $this->assertNotNull($route);
        $this->assertSame('/pemerintah/monitoring-kesesuaian-gaji', route(self::ROUTE, [], false));
        $this->assertSame(['GET', 'HEAD'], $route->methods());
        $this->assertSame(['web', 'auth', 'can:access-government'], $route->gatherMiddleware());
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $response = $this->get(route(self::ROUTE), ['Accept' => 'application/json'])->assertRedirect(route('login'));
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
    }

    #[DataProvider('deniedAccounts')]
    public function test_accounts_without_active_government_access_are_forbidden(string $role, bool $active): void
    {
        $this->actingAs(User::factory()->make(['role' => $role, 'is_active' => $active]))
            ->get(route(self::ROUTE))
            ->assertForbidden()->assertSeeText('Akses pemantauan kesesuaian gaji ditolak.');
    }

    public static function deniedAccounts(): array
    {
        return [
            'company' => ['perusahaan', true],
            'jobseeker' => ['pencari_kerja', true],
            'inactive government' => ['pemerintah', false],
        ];
    }

    public function test_active_government_sees_disabled_information_without_access_or_monitoring_queries(): void
    {
        $this->assertTrue($this->app->environment('testing'));
        $connection = DB::connection();
        $this->assertSame('sqlite', $connection->getDriverName());
        $this->assertSame(':memory:', $connection->getDatabaseName());
        $this->assertEmpty($connection->getConfig('url'));
        $this->assertSame('array', config('session.driver'));
        $this->assertSame('array', config('cache.default'));
        $this->actingAs(User::factory()->make(['role' => 'pemerintah', 'is_active' => true]));
        config(['salary_compliance_monitoring.enabled' => false]);
        $this->mock(SalaryComplianceAccessPolicy::class)->shouldNotReceive('grant');
        $this->mock(SalaryComplianceComparisonContextPolicy::class)->shouldNotReceive('approval');

        $connection->enableQueryLog();
        try {
            $response = $this->get(route(self::ROUTE, ['comparison_status' => 'below_standard']));
            $this->assertSame([], $connection->getQueryLog());
        } finally {
            $connection->disableQueryLog();
        }

        $response->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertViewIs('government.salary-compliance-monitoring.index')
            ->assertViewHas('dataState', 'disabled')
            ->assertSeeText('Pemantauan Kesesuaian Gaji')
            ->assertSeeText('Pantau perbandingan nominal gaji yang dilaporkan dengan standar pembanding berdasarkan lokasi dan periode.')
            ->assertSeeText('Hasil menunjukkan perbandingan numerik antara gaji yang dilaporkan dan standar pembanding. Hasil bukan keputusan pelanggaran.')
            ->assertSeeText('Filter provinsi, kabupaten/kota, dan status perbandingan belum tersedia.')
            ->assertSeeText('Pemantauan kesesuaian gaji belum tersedia.')
            ->assertDontSeeText('Indikasi di bawah standar')
            ->assertDontSeeText('Tidak dapat dibandingkan')
            ->assertDontSeeText('0 kelompok')
            ->assertDontSee('payment_proof_file');

        $document = new DOMDocument;
        $document->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $page = new DOMXPath($document);
        $complianceUrl = route(self::ROUTE);
        $reportUrl = route('government.salary-report-monitoring.index');

        $this->assertNotSame($complianceUrl, $reportUrl);
        $this->assertSame(1, $page->query("//nav//a[@href='$complianceUrl' and @aria-current='page' and normalize-space(.)='Kesesuaian Gaji']")->length);
        $this->assertSame(1, $page->query("//nav//a[@href='$reportUrl' and not(@aria-current) and normalize-space(.)='Monitoring Laporan Gaji']")->length);

        foreach ([
            'company' => 'Nama perusahaan',
            'province' => 'Provinsi',
            'city' => 'Kabupaten/Kota',
            'period_month' => 'Bulan laporan',
            'period_year' => 'Tahun laporan',
            'comparison_status' => 'Status perbandingan',
        ] as $field => $label) {
            $control = $page->query("//fieldset[@disabled]//*[@id='salary-compliance-$field']")->item(0);
            $this->assertNotNull($control);
            $id = $control->getAttribute('id');
            $this->assertSame($label, trim($page->evaluate("string(//label[@for='$id'])")));
        }

        $this->assertSame(3, $page->query('//fieldset[@disabled]//*[@name]')->length);
        $this->assertSame(5, $page->query('//fieldset[@disabled]//select/option[@value=""]')->length);
        $this->assertSame(1, $page->query("//fieldset[@disabled]//button[normalize-space(.)='Terapkan filter']")->length);
        $this->assertSame(1, $page->query("//fieldset[@disabled]//button[normalize-space(.)='Reset filter']")->length);
        $this->assertSame(1, $page->query("//div[contains(@class, 'table-responsive') and @role='region' and @tabindex='0']/table/caption")->length);
        $this->assertSame([
            'Perusahaan', 'Lokasi pembanding', 'Periode laporan', 'Gaji dilaporkan',
            'Standar pembanding', 'Selisih nominal', 'Status dan keterangan',
        ], array_map(fn ($cell) => trim($cell->textContent), iterator_to_array($page->query("//thead//th[@scope='col']"))));
        $this->assertSame(1, $page->query('//tbody/tr')->length);
        $this->assertSame(1, $page->query("//tbody/tr/td[@colspan='7' and contains(., 'Pemantauan kesesuaian gaji belum tersedia.')]")->length);
        $this->assertSame(0, $page->query("//*[contains(concat(' ', normalize-space(@class), ' '), ' pagination ')]")->length);
        $this->assertDoesNotMatchRegularExpression('/Rp\s*\d/i', $page->evaluate('string(//tbody)'));
    }
}
