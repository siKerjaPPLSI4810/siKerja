<?php

namespace Tests\Browser;

use App\Models\CompanyProfile;
use App\Models\JobPosting;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

class CompanyJobTest extends DuskTestCase
{
    use DatabaseMigrations;

    /**
     * Membuat akun perusahaan terverifikasi untuk pengujian Sprint 1.
     */
    private function createVerifiedCompany(): array
    {
        $companyUser = User::factory()->create([
            'role' => 'perusahaan',
            'is_active' => true,
        ]);

        $company = CompanyProfile::factory()->create([
            'user_id' => $companyUser->id,
            'company_name' => 'PT Solusi Teknologi Nusantara',
            'verification_status' => 'verified',
        ]);

        return [$companyUser, $company];
    }

    /**
     * Mengisi seluruh kolom formulir pembuatan lowongan kerja yang valid.
     */
    private function fillValidJobForm(Browser $browser, string $title = 'Senior Backend Developer'): void
    {
        $deadline = now()->addDays(14)->toDateString();

        $browser->waitFor('#title')
            ->type('#title', $title)
            ->select('#category', 'Teknologi Informasi')
            ->select('#job_type', 'Penuh Waktu')
            ->type('#location', 'Jakarta Selatan')
            ->select('#education_requirement', 'D4/S1')
            ->clear('#quota')
            ->type('#quota', '2')
            ->type('#salary_display', '8500000')
            ->assertInputValue('#salary_display', '8.500.000')
            ->assertInputValue('#salary_around', '8500000')
            ->type('#description', 'Mengembangkan dan memelihara layanan backend aplikasi ketenagakerjaan.')
            ->type('#requirements', 'Menguasai Laravel, MySQL, serta memiliki pengalaman pengembangan API.');

        // Isi input tanggal lewat JS agar konsisten di semua format tanggal browser Windows
        $browser->script("document.getElementById('deadline').value = '{$deadline}';");
    }

    /**
     * PBI 2.2.1:
     * Menguji pembuatan dan pengajuan lowongan kerja baru ke Pengawas Kemnaker.
     */
    public function test_company_can_create_and_submit_job_posting(): void
    {
        [$companyUser, $company] = $this->createVerifiedCompany();

        $this->browse(function (Browser $browser) use ($companyUser) {
            $browser->loginAs($companyUser)
                ->visitRoute('company.jobs.create')
                ->assertSee('Buat & Ajukan Lowongan Kerja');

            $this->fillValidJobForm($browser, 'Senior Backend Developer');

            $browser->press('Ajukan ke Pengawas Kemnaker')
                ->waitForText('Lowongan kerja berhasil diajukan ke Pengawas Kemnaker')
                ->assertSeeIn('table tbody', 'Senior Backend Developer')
                ->assertSeeIn('table tbody', 'Rp 8.500.000')
                ->assertSeeIn('table tbody', 'Menunggu Tinjauan');
        });

        $this->assertDatabaseHas('job_postings', [
            'company_profile_id' => $company->id,
            'title' => 'Senior Backend Developer',
            'category' => 'Teknologi Informasi',
            'location' => 'Jakarta Selatan',
            'salary_around' => 8500000,
            'status' => 'pending_approval',
        ]);
    }

    /**
     * PBI 2.2.1:
     * Menguji penyimpanan lowongan kerja baru sebagai draf.
     */
    public function test_company_can_save_job_posting_as_draft(): void
    {
        [$companyUser, $company] = $this->createVerifiedCompany();

        $this->browse(function (Browser $browser) use ($companyUser) {
            $browser->loginAs($companyUser)
                ->visitRoute('company.jobs.create');

            $this->fillValidJobForm($browser, 'UI UX Designer');

            $browser->press('Simpan Sebagai Draf')
                ->waitForText('Draf lowongan kerja berhasil disimpan.')
                ->assertSeeIn('table tbody', 'UI UX Designer')
                ->assertSeeIn('table tbody', 'Draf');
        });

        $this->assertDatabaseHas('job_postings', [
            'company_profile_id' => $company->id,
            'title' => 'UI UX Designer',
            'status' => 'draft',
        ]);
    }

    /**
     * PBI 2.2.2:
     * Menguji pemantauan dan filter lowongan berdasarkan status peninjauan.
     */
    public function test_company_can_filter_jobs_by_status(): void
    {
        [$companyUser, $company] = $this->createVerifiedCompany();

        JobPosting::factory()->published()->create([
            'company_profile_id' => $company->id,
            'title' => 'Frontend Engineer Aktif',
        ]);

        JobPosting::factory()->create([
            'company_profile_id' => $company->id,
            'title' => 'Data Analyst Draf',
            'status' => 'draft',
        ]);

        $this->browse(function (Browser $browser) use ($companyUser) {
            $browser->loginAs($companyUser)
                ->visitRoute('company.jobs.index')
                ->assertSee('Kelola & Pantau Status Lowongan Kerja')
                ->assertSeeIn('table tbody', 'Frontend Engineer Aktif')
                ->assertSeeIn('table tbody', 'Data Analyst Draf')
                ->visitRoute('company.jobs.index', ['status' => 'published'])
                ->assertSeeIn('table tbody', 'Frontend Engineer Aktif')
                ->assertDontSeeIn('table tbody', 'Data Analyst Draf');
        });
    }

    /**
     * PBI 2.2.3:
     * Menguji perubahan informasi lowongan kerja melalui halaman edit.
     */
    public function test_company_can_edit_job_posting(): void
    {
        [$companyUser, $company] = $this->createVerifiedCompany();

        $job = JobPosting::factory()->create([
            'company_profile_id' => $company->id,
            'title' => 'Junior Backend Developer',
            'category' => 'Teknologi Informasi',
            'job_type' => 'Penuh Waktu',
            'location' => 'Bandung',
            'education_requirement' => 'D4/S1',
            'salary_around' => 6000000,
            'quota' => 1,
            'deadline' => now()->addDays(20)->toDateString(),
            'description' => 'Mengembangkan modul layanan backend untuk aplikasi ketenagakerjaan.',
            'requirements' => 'Memahami dasar PHP, Laravel, dan manajemen basis data relasional.',
            'status' => 'draft',
        ]);

        $this->browse(function (Browser $browser) use ($companyUser, $job) {
            $browser->loginAs($companyUser)
                ->visitRoute('company.jobs.edit', $job->id)
                ->waitFor('#title')
                ->clear('#title')
                ->type('#title', 'Lead Backend Developer')
                ->clear('#salary_display')
                ->type('#salary_display', '9500000')
                ->assertInputValue('#salary_around', '9500000')
                ->press('Simpan Perubahan')
                ->waitForText('Informasi lowongan kerja berhasil diperbarui.')
                ->assertSeeIn('table tbody', 'Lead Backend Developer')
                ->assertSeeIn('table tbody', 'Rp 9.500.000');
        });

        $this->assertDatabaseHas('job_postings', [
            'id' => $job->id,
            'title' => 'Lead Backend Developer',
            'salary_around' => 9500000,
        ]);
    }

    /**
     * PBI 2.2.3:
     * Menguji penutupan lowongan aktif beserta dialog konfirmasi browser.
     */
    public function test_company_can_close_published_job_posting(): void
    {
        [$companyUser, $company] = $this->createVerifiedCompany();

        $job = JobPosting::factory()->published()->create([
            'company_profile_id' => $company->id,
            'title' => 'DevOps Engineer',
        ]);

        $this->browse(function (Browser $browser) use ($companyUser) {
            $browser->loginAs($companyUser)
                ->visitRoute('company.jobs.index')
                ->assertSeeIn('table tbody', 'DevOps Engineer')
                ->press('Tutup Lowongan')
                ->acceptDialog()
                ->waitForText('Lowongan resmi ditutup')
                ->assertSeeIn('table tbody', 'Ditutup');
        });

        $this->assertDatabaseHas('job_postings', [
            'id' => $job->id,
            'status' => 'closed',
        ]);
    }
}