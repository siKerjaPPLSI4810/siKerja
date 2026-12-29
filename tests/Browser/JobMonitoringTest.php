<?php

namespace Tests\Browser;

use App\Models\CompanyProfile;
use App\Models\JobPosting;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * PBI 3.2.2 - Monitoring lowongan oleh pemerintah di peramban (Laravel Dusk).
 */
class JobMonitoringTest extends DuskTestCase
{
    use DatabaseMigrations;

    // Admin pemerintah yang memantau lowongan.
    private function createAdmin(): User
    {
        return User::factory()->create(['role' => 'pemerintah', 'is_active' => true]);
    }

    // Lowongan dengan judul dan status tertentu dari perusahaan terverifikasi.
    private function createJob(string $title, string $status): JobPosting
    {
        $company = CompanyProfile::factory()->create(['verification_status' => 'verified']);

        return JobPosting::factory()->create([
            'company_profile_id' => $company->id,
            'title' => $title,
            'status' => $status,
        ]);
    }

    public function test_admin_can_filter_jobs_by_status(): void
    {
        $admin = $this->createAdmin();
        $this->createJob('Teknisi Jaringan', 'published');
        $this->createJob('Staf Keuangan', 'closed');

        $this->browse(function (Browser $browser) use ($admin) {
            $browser->loginAs($admin)
                ->visitRoute('government.job-monitoring.index')
                ->assertSeeIn('table tbody', 'Teknisi Jaringan')
                ->assertDontSeeIn('table tbody', 'Staf Keuangan')
                ->select('#job-monitoring-status', 'closed')
                ->press('Terapkan pencarian')
                ->waitForTextIn('table tbody', 'Staf Keuangan')
                ->assertDontSeeIn('table tbody', 'Teknisi Jaringan');
        });
    }

    public function test_admin_can_flag_job_and_remove_the_flag(): void
    {
        $admin = $this->createAdmin();
        $job = $this->createJob('Teknisi Jaringan', 'published');

        $this->browse(function (Browser $browser) use ($admin, $job) {
            $browser->loginAs($admin)
                ->visitRoute('government.job-monitoring.show', $job->id)
                ->type('#review-flag-reason', 'Gaji perlu dicocokkan dengan upah minimum.')
                ->press('Tandai untuk Ditinjau')
                ->waitForText('Lowongan berhasil ditandai untuk ditinjau.')
                ->assertSee('Perlu Ditinjau')
                ->assertSee('Gaji perlu dicocokkan dengan upah minimum.')
                ->press('Hapus Tanda')
                ->acceptDialog()
                ->waitForText('Tanda tinjauan tidak aktif.')
                ->assertSee('Tidak ada tanda tinjauan aktif.');
        });

        $this->assertDatabaseHas('job_posting_review_flags', [
            'job_posting_id' => $job->id,
            'cleared_by' => $admin->id,
        ]);
    }
}
