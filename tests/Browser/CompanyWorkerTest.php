<?php

namespace Tests\Browser;

use App\Models\CompanyProfile;
use App\Models\HiredWorker;
use App\Models\JobApplication;
use App\Models\JobPosting;
use App\Models\JobseekerProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Storage;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

class CompanyWorkerTest extends DuskTestCase
{
    use DatabaseMigrations;

    /**
     * Membuat data dummy kandidat yang telah diterima.
     */
    private function createAcceptedCandidate(): array
    {
        $companyUser = User::factory()->create([
            'role' => 'perusahaan',
            'is_active' => true,
        ]);

        $company = CompanyProfile::factory()->create([
            'user_id' => $companyUser->id,
            'verification_status' => 'verified',
        ]);

        $jobseekerUser = User::factory()->create([
            'name' => 'Budi Santoso',
            'role' => 'pencari_kerja',
            'is_active' => true,
        ]);

        $jobseeker = JobseekerProfile::factory()->create([
            'user_id' => $jobseekerUser->id,
        ]);

        $job = JobPosting::factory()->published()->create([
            'company_profile_id' => $company->id,
            'title' => 'Staff Administrasi',
        ]);

        $application = JobApplication::factory()->create([
            'job_posting_id' => $job->id,
            'jobseeker_profile_id' => $jobseeker->id,
            'status' => JobApplication::STATUS_DITERIMA,
            'offered_salary' => 4500000,
        ]);

        return [$companyUser, $application];
    }

    /**
     * Membuat file PDF dummy sementara untuk pengujian unggah kontrak kerja.
     */
    private function createDummyPdf(string $filename = 'kontrak-dummy.pdf'): string
    {
        $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.$filename;
        file_put_contents($path, "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n");

        return $path;
    }

    /**
     * PBI 2.4.1:
     * Menguji pengisian otomatis posisi (readonly) dan gaji
     * berdasarkan kandidat yang telah diterima.
     */
    public function test_company_can_see_accepted_candidate_and_offering(): void
    {
        [$companyUser, $application] = $this->createAcceptedCandidate();

        $this->browse(function (Browser $browser) use ($companyUser, $application) {
            $browser->loginAs($companyUser)
                ->visitRoute('company.workers.index')
                ->waitFor('#job_application_id')
                ->assertSee('Data Pekerja yang Diterima')
                ->select('#job_application_id', (string) $application->id)
                ->assertInputValue('#position', 'Staff Administrasi')
                ->assertInputValue('#salary_display', '4.500.000')
                ->assertInputValue('#agreed_salary', '4500000');
        });
    }

    /**
     * PBI 2.4.1:
     * Menguji pencatatan pekerja resmi beserta unggah berkas kontrak wajib
     * dan status awal otomatis Aktif Bekerja.
     */
    public function test_company_can_record_accepted_worker(): void
    {
        [$companyUser, $application] = $this->createAcceptedCandidate();
        $dummyContract = $this->createDummyPdf('dusk-kontrak-kerja.pdf');

        try {
            $this->browse(function (Browser $browser) use ($companyUser, $application, $dummyContract) {
                $browser->loginAs($companyUser)
                    ->visitRoute('company.workers.index')
                    ->waitFor('#job_application_id')
                    ->select('#job_application_id', (string) $application->id)
                    ->assertInputValue('#position', 'Staff Administrasi')
                    ->assertInputValue('#agreed_salary', '4500000')
                    ->attach('#contract_file', $dummyContract)
                    ->press('Simpan Data Pekerja')
                    ->waitForText('berhasil dicatat')
                    ->assertSeeIn('table tbody', 'Budi Santoso')
                    ->assertSeeIn('table tbody', 'Staff Administrasi')
                    ->assertSeeIn('table tbody', 'Rp 4.500.000')
                    ->assertSeeIn('table tbody', 'Aktif Bekerja');
            });

            $this->assertDatabaseHas('hired_workers', [
                'job_application_id' => $application->id,
                'jobseeker_profile_id' => $application->jobseeker_profile_id,
                'company_profile_id' => $application->jobPosting->company_profile_id,
                'position' => 'Staff Administrasi',
                'agreed_salary' => 4500000,
                'employment_status' => HiredWorker::STATUS_AKTIF,
            ]);

            $worker = HiredWorker::where('job_application_id', $application->id)->first();
            $this->assertNotNull($worker?->contract_file);

            if ($worker?->contract_file) {
                Storage::disk('local')->delete($worker->contract_file);
            }
        } finally {
            @unlink($dummyContract);
        }
    }

    /**
     * PBI 2.4.1:
     * Menguji validasi wajib unggah berkas kontrak kerja.
     */
    public function test_company_cannot_record_worker_without_contract_file(): void
    {
        [$companyUser, $application] = $this->createAcceptedCandidate();

        $this->browse(function (Browser $browser) use ($companyUser, $application) {
            $browser->loginAs($companyUser)
                ->visitRoute('company.workers.index')
                ->waitFor('#job_application_id')
                ->select('#job_application_id', (string) $application->id)
                ->press('Simpan Data Pekerja')
                ->waitForText('Berkas perjanjian atau kontrak kerja wajib diunggah.');
        });

        $this->assertDatabaseCount('hired_workers', 0);
    }
}