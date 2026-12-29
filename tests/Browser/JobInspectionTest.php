<?php

namespace Tests\Browser;

use App\Models\CompanyProfile;
use App\Models\JobPosting;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * PBI 3.2.1 - Pemeriksaan pengajuan lowongan oleh pemerintah di peramban (Laravel Dusk).
 */
class JobInspectionTest extends DuskTestCase
{
    use DatabaseMigrations;

    // Admin pemerintah yang memeriksa pengajuan.
    private function createAdmin(): User
    {
        return User::factory()->create(['role' => 'pemerintah', 'is_active' => true]);
    }

    // Lowongan yang menunggu tinjauan dan memenuhi seluruh syarat persetujuan.
    private function createPendingJob(string $title, string $verificationStatus = 'verified'): JobPosting
    {
        $company = CompanyProfile::factory()->create([
            'company_name' => 'PT Maju Bersama',
            'verification_status' => $verificationStatus,
        ]);

        return JobPosting::factory()->create([
            'company_profile_id' => $company->id,
            'title' => $title,
            'description' => 'Mengelola administrasi dan dokumen kantor setiap hari.',
            'requirements' => 'Teliti, disiplin, dan mampu mengoperasikan komputer.',
            'quota' => 2,
            'deadline' => now()->addDays(30)->toDateString(),
            'status' => 'pending_approval',
        ]);
    }

    public function test_admin_can_open_pending_job_and_approve_it(): void
    {
        $admin = $this->createAdmin();
        $job = $this->createPendingJob('Staf Administrasi');

        $this->browse(function (Browser $browser) use ($admin) {
            $browser->loginAs($admin)
                ->visitRoute('government.job-inspections.index')
                ->assertSeeIn('table tbody', 'Staf Administrasi')
                ->assertSeeIn('table tbody', 'PT Maju Bersama')
                ->clickLink('Lihat Detail')
                ->waitFor('[data-decision-action="approve"] button:enabled')
                ->press('Setujui Lowongan')
                ->acceptDialog()
                ->waitForText('Keputusan pemeriksaan berhasil disimpan.')
                ->assertSeeIn('[data-job-inspection-status]', 'Disetujui / Tayang')
                ->clickLink('Kembali ke antrean')
                ->waitForText('Belum ada pengajuan lowongan');
        });

        $this->assertDatabaseHas('job_postings', [
            'id' => $job->id,
            'status' => 'published',
            'approved_by' => $admin->id,
        ]);
    }

    public function test_admin_can_reject_job_with_reason(): void
    {
        $admin = $this->createAdmin();
        $job = $this->createPendingJob('Operator Gudang');

        $this->browse(function (Browser $browser) use ($admin, $job) {
            $browser->loginAs($admin)
                ->visitRoute('government.job-inspections.show', $job->id)
                ->waitFor('[data-decision-action="reject"] button:enabled')
                ->type('#job-rejection-reason', 'Estimasi gaji di bawah upah minimum.')
                ->press('Tolak Lowongan')
                ->waitForText('Keputusan pemeriksaan berhasil disimpan.')
                ->assertSeeIn('[data-job-inspection-status]', 'Ditolak / Perlu Perbaikan');
        });

        $this->assertDatabaseHas('job_postings', [
            'id' => $job->id,
            'status' => 'rejected',
            'rejection_reason' => 'Estimasi gaji di bawah upah minimum.',
        ]);
    }

    public function test_job_from_unverified_company_cannot_be_approved(): void
    {
        $admin = $this->createAdmin();
        $job = $this->createPendingJob('Kasir Toko', 'pending');

        $this->browse(function (Browser $browser) use ($admin, $job) {
            $browser->loginAs($admin)
                ->visitRoute('government.job-inspections.show', $job->id)
                ->waitFor('[data-decision-action="approve"] button:enabled')
                ->press('Setujui Lowongan')
                ->acceptDialog()
                ->waitForText('Perusahaan harus terverifikasi sebelum lowongan disetujui.');
        });

        $this->assertDatabaseHas('job_postings', ['id' => $job->id, 'status' => 'pending_approval']);
    }
}
