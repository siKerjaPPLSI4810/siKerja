<?php

namespace Tests\Browser;

use App\Models\CompanyProfile;
use App\Models\HiredWorker;
use App\Models\JobApplication;
use App\Models\JobPosting;
use App\Models\JobseekerProfile;
use App\Models\SalaryReport;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Storage;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

class CompanySalaryReportTest extends DuskTestCase
{
    use DatabaseMigrations;

    /**
     * Membuat data dummy pekerja resmi perusahaan.
     */
    private function createWorker(): array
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

        $worker = HiredWorker::create([
            'company_profile_id' => $company->id,
            'jobseeker_profile_id' => $jobseeker->id,
            'job_application_id' => $application->id,
            'position' => 'Staff Administrasi',
            'agreed_salary' => 4500000,
            'start_date' => now()->subMonth()->toDateString(),
            'employment_status' => HiredWorker::STATUS_AKTIF,
        ]);

        return [$companyUser, $worker];
    }

    /**
     * Membuat file PDF dummy sementara untuk pengujian unggah bukti slip gaji.
     */
    private function createDummyPdf(string $filename = 'slip-gaji-dummy.pdf'): string
    {
        $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.$filename;
        file_put_contents($path, "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n");

        return $path;
    }

    /**
     * PBI 2.4.2:
     * Menguji pengisian otomatis nominal gaji
     * berdasarkan pekerja yang dipilih.
     */
    public function test_company_can_see_worker_salary(): void
    {
        [$companyUser, $worker] = $this->createWorker();

        $this->browse(function (Browser $browser) use ($companyUser, $worker) {
            $browser->loginAs($companyUser)
                ->visitRoute('company.salaries.index')
                ->waitFor('#hired_worker_id')
                ->assertSee('Pelaporan Pembayaran Gaji Pekerja')
                ->select('#hired_worker_id', (string) $worker->id)
                ->assertInputValue('#amount_display', '4.500.000')
                ->assertInputValue('#reported_amount', '4500000');
        });
    }

    /**
     * PBI 2.4.2:
     * Menguji pengiriman laporan pembayaran gaji beserta bukti slip wajib
     * dan penyimpanan data ke database.
     */
    public function test_company_can_submit_salary_report(): void
    {
        [$companyUser, $worker] = $this->createWorker();
        $month = now()->month;
        $year = now()->year;
        $dummyProof = $this->createDummyPdf('dusk-slip-gaji.pdf');

        try {
            $this->browse(function (Browser $browser) use ($companyUser, $worker, $month, $year, $dummyProof) {
                $browser->loginAs($companyUser)
                    ->visitRoute('company.salaries.index')
                    ->waitFor('#hired_worker_id')
                    ->select('#hired_worker_id', (string) $worker->id)
                    ->select('#period_month', (string) $month)
                    ->type('#period_year', (string) $year)
                    ->assertInputValue('#reported_amount', '4500000')
                    ->attach('#payment_proof_file', $dummyProof)
                    ->press('Kirim Laporan Pembayaran Gaji')
                    ->waitForText('berhasil disimpan')
                    ->assertSeeIn('table tbody', 'Budi Santoso')
                    ->assertSeeIn('table tbody', 'Rp 4.500.000');
            });

            $this->assertDatabaseHas('salary_reports', [
                'hired_worker_id' => $worker->id,
                'company_profile_id' => $worker->company_profile_id,
                'period_month' => $month,
                'period_year' => $year,
                'reported_amount' => 4500000,
                'worker_confirmation_status' => SalaryReport::CONFIRM_PENDING,
            ]);

            $report = SalaryReport::where('hired_worker_id', $worker->id)
                ->where('period_month', $month)
                ->where('period_year', $year)
                ->first();

            $this->assertNotNull($report?->payment_proof_file);

            if ($report?->payment_proof_file) {
                Storage::disk('local')->delete($report->payment_proof_file);
            }
        } finally {
            @unlink($dummyProof);
        }
    }

    /**
     * PBI 2.4.2:
     * Menguji pencegahan laporan gaji ganda
     * untuk pekerja dan periode yang sama.
     */
    public function test_company_cannot_submit_duplicate_salary_report(): void
    {
        [$companyUser, $worker] = $this->createWorker();
        $month = now()->month;
        $year = now()->year;
        $dummyProof = $this->createDummyPdf('dusk-slip-duplikat.pdf');

        SalaryReport::create([
            'hired_worker_id' => $worker->id,
            'company_profile_id' => $worker->company_profile_id,
            'period_month' => $month,
            'period_year' => $year,
            'reported_amount' => 4500000,
            'payment_date' => now()->toDateString(),
            'worker_confirmation_status' => SalaryReport::CONFIRM_PENDING,
        ]);

        try {
            $this->browse(function (Browser $browser) use ($companyUser, $worker, $month, $year, $dummyProof) {
                $browser->loginAs($companyUser)
                    ->visitRoute('company.salaries.index')
                    ->waitFor('#hired_worker_id')
                    ->select('#hired_worker_id', (string) $worker->id)
                    ->select('#period_month', (string) $month)
                    ->type('#period_year', (string) $year)
                    ->attach('#payment_proof_file', $dummyProof)
                    ->press('Kirim Laporan Pembayaran Gaji')
                    ->waitForText('sudah pernah dikirim');
            });

            $this->assertDatabaseCount('salary_reports', 1);
        } finally {
            @unlink($dummyProof);
        }
    }

    /**
     * PBI 2.4.2:
     * Menguji validasi wajib unggah bukti slip atau transfer gaji.
     */
    public function test_company_cannot_submit_salary_report_without_proof_file(): void
    {
        [$companyUser, $worker] = $this->createWorker();

        $this->browse(function (Browser $browser) use ($companyUser, $worker) {
            $browser->loginAs($companyUser)
                ->visitRoute('company.salaries.index')
                ->waitFor('#hired_worker_id')
                ->select('#hired_worker_id', (string) $worker->id)
                ->select('#period_month', (string) now()->month)
                ->press('Kirim Laporan Pembayaran Gaji')
                ->waitForText('Bukti slip atau transfer gaji wajib diunggah.');
        });

        $this->assertDatabaseCount('salary_reports', 0);
    }
}