<?php

namespace Tests\Browser;

use App\Models\CompanyProfile;
use App\Models\JobPosting;
use App\Models\JobseekerProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * PBI 3.5.1 - Sub-task 3.5.1.6: pengujian otomatis dashboard pengawasan di peramban (Laravel Dusk).
 */
class SupervisionDashboardTest extends DuskTestCase
{
    use DatabaseMigrations;

    public function test_admin_can_view_dashboard_and_filter_by_province(): void
    {
        $admin = User::factory()->create(['role' => 'pemerintah', 'is_active' => true]);

        foreach (['DKI Jakarta', 'DKI Jakarta', 'Jawa Barat'] as $province) {
            JobseekerProfile::factory()->create([
                'user_id' => User::factory()->create(['role' => 'pencari_kerja', 'is_active' => true])->id,
                'province' => $province,
            ]);
        }

        $company = CompanyProfile::factory()->create(['province' => 'DKI Jakarta', 'verification_status' => 'verified']);
        JobPosting::factory()->create(['company_profile_id' => $company->id, 'status' => 'published']);

        $this->browse(function (Browser $browser) use ($admin) {
            $browser->loginAs($admin)
                ->visit('/pemerintah/dashboard-pengawasan')
                ->assertSee('Dashboard Pengawasan Ketenagakerjaan')
                ->assertSeeIn('[data-indicator="jobseekers"] [data-indicator-value]', '3')
                ->assertSeeIn('[data-indicator="active_jobs"] [data-indicator-value]', '1')
                ->assertPresent('#monthly-trend-chart')
                ->assertPresent('#company-verification-chart')
                ->select('province', 'Jawa Barat')
                ->press('Terapkan filter')
                ->waitForText('Reset')
                ->assertQueryStringHas('province', 'Jawa Barat')
                ->assertSeeIn('[data-indicator="jobseekers"] [data-indicator-value]', '1')
                ->assertSeeIn('[data-indicator="active_jobs"] [data-indicator-value]', '0')
                ->clickLink('Reset')
                ->assertQueryStringMissing('province')
                ->assertSeeIn('[data-indicator="jobseekers"] [data-indicator-value]', '3');
        });
    }
}