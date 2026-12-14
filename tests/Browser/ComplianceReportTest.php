<?php

namespace Tests\Browser;

use App\Models\CompanyProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * PBI 3.5.2 - Sub-task 3.5.2.6: pengujian otomatis laporan kepatuhan perusahaan di peramban (Laravel Dusk).
 */
class ComplianceReportTest extends DuskTestCase
{
    use DatabaseMigrations;

    public function test_admin_can_filter_compliance_report_and_export(): void
    {
        $admin = User::factory()->create(['role' => 'pemerintah', 'is_active' => true]);
        CompanyProfile::factory()->create(['company_name' => 'PT Patuh Sentosa', 'province' => 'DKI Jakarta', 'verification_status' => 'verified']);
        CompanyProfile::factory()->create(['company_name' => 'PT Baru Berkembang', 'province' => 'Jawa Timur', 'verification_status' => 'pending']);

        $this->browse(function (Browser $browser) use ($admin) {
            $browser->loginAs($admin)
                ->visit('/pemerintah/laporan-kepatuhan')
                ->assertSee('Laporan dan Evaluasi Kepatuhan Perusahaan')
                ->assertSeeIn('[data-summary="total"] [data-summary-value]', '2')
                ->assertSeeIn('[data-summary="no_findings"] [data-summary-value]', '1')
                ->assertSeeIn('[data-summary="needs_review"] [data-summary-value]', '1')
                ->assertSee('PT Patuh Sentosa')
                ->assertSee('PT Baru Berkembang')
                ->select('month', '6')
                ->select('year', '2026')
                ->select('result', 'needs_review')
                ->press('Terapkan')
                ->waitForText('Juni 2026')
                ->assertQueryStringHas('month', '6')
                ->assertQueryStringHas('result', 'needs_review')
                ->assertSee('PT Baru Berkembang')
                ->assertDontSee('PT Patuh Sentosa')
                ->assertSeeIn('[data-summary="total"] [data-summary-value]', '2')
                ->assertAttributeContains('a.btn-outline-primary', 'href', 'result=needs_review')
                ->clickLink('Reset')
                ->assertQueryStringMissing('result')
                ->assertSee('PT Patuh Sentosa');
        });
    }
}