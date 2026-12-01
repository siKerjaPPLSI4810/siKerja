<?php

namespace Tests\Feature;

use App\Models\CompanyProfile;
use App\Models\JobApplication;
use App\Models\JobPosting;
use App\Models\JobseekerAward;
use App\Models\JobseekerEducation;
use App\Models\JobseekerExperience;
use App\Models\JobseekerProfile;
use App\Models\JobseekerSkill;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CompanyApplicantSelectionTest extends TestCase
{
    use RefreshDatabase;

    /**
     * PBI 2.3.1 - Daftar pelamar per lowongan tampil dan hanya memuat pelamar lowongan milik perusahaan sendiri.
     */
    public function test_pbi_2_3_1_company_can_view_applicants_for_its_own_job_posting(): void
    {
        $companyA = CompanyProfile::factory()->create(['company_name' => 'PT Nusantara Jaya']);
        $companyB = CompanyProfile::factory()->create(['company_name' => 'PT Kompetitor']);

        $jobA = JobPosting::factory()->published()->for($companyA, 'company')->create([
            'title' => 'Backend Laravel Developer',
        ]);
        $jobB = JobPosting::factory()->published()->for($companyB, 'company')->create([
            'title' => 'Frontend Engineer',
        ]);

        $applicantA = JobseekerProfile::factory()->create([
            'user_id' => User::factory()->create(['role' => 'pencari_kerja', 'name' => 'Rina Kartika'])->id,
            'city' => 'Bandung',
            'province' => 'Jawa Barat',
            'nik_verified' => true,
        ]);
        $applicantB = JobseekerProfile::factory()->create([
            'user_id' => User::factory()->create(['role' => 'pencari_kerja', 'name' => 'Doni Pratama'])->id,
        ]);

        JobApplication::factory()->for($jobA)->for($applicantA, 'jobseeker')->create();
        JobApplication::factory()->for($jobB)->for($applicantB, 'jobseeker')->create();

        // Daftar pelamar per lowongan
        $this->actingAs($companyA->user)
            ->get(route('company.jobs.applicants.index', $jobA->id))
            ->assertOk()
            ->assertSee('Backend Laravel Developer')
            ->assertSee('Rina Kartika')
            ->assertDontSee('Doni Pratama');

        // Daftar seluruh pelamar perusahaan
        $this->actingAs($companyA->user)
            ->get(route('company.applicants.index'))
            ->assertOk()
            ->assertSee('Rina Kartika')
            ->assertDontSee('Doni Pratama');
    }

    /**
     * PBI 2.3.1 - Perusahaan dapat melihat detail profil dan CV lengkap pelamar serta mengunduh CV PDF.
     */
    public function test_pbi_2_3_1_company_can_view_applicant_profile_cv_and_download_pdf(): void
    {
        $company = CompanyProfile::factory()->create();
        $job = JobPosting::factory()->published()->for($company, 'company')->create([
            'title' => 'Analis Sistem',
        ]);

        $applicantUser = User::factory()->create([
            'role' => 'pencari_kerja',
            'name' => 'Budi Santoso',
            'email' => 'budi@example.com',
            'phone' => '081234567890',
        ]);
        $profile = JobseekerProfile::factory()->create([
            'user_id' => $applicantUser->id,
            'nik' => '3273011505010001',
            'nik_verified' => true,
            'bio' => 'Pengembang perangkat lunak berpengalaman 4 tahun.',
            'city' => 'Bandung',
            'province' => 'Jawa Barat',
            'expected_salary' => 9500000,
        ]);

        JobseekerEducation::create([
            'jobseeker_profile_id' => $profile->id,
            'institution_name' => 'Institut Teknologi Bandung',
            'degree' => 'S1',
            'major' => 'Teknik Informatika',
            'start_year' => 2018,
            'end_year' => 2022,
        ]);

        JobseekerExperience::create([
            'jobseeker_profile_id' => $profile->id,
            'company_name' => 'PT Teknologi Maju',
            'position' => 'Software Engineer',
            'start_date' => '2022-08-01',
            'is_current' => true,
            'description' => 'Membangun layanan API berbasis Laravel.',
        ]);

        JobseekerSkill::create([
            'jobseeker_profile_id' => $profile->id,
            'skill_name' => 'Laravel',
            'proficiency_level' => 'Mahir',
        ]);

        JobseekerAward::create([
            'jobseeker_profile_id' => $profile->id,
            'title' => 'Juara 1 Hackathon Nasional',
            'issuer' => 'Kemnaker RI',
            'year' => 2023,
        ]);

        $application = JobApplication::factory()->for($job)->for($profile, 'jobseeker')->create([
            'applicant_notes' => 'Siap bergabung segera.',
        ]);

        $this->actingAs($company->user)
            ->get(route('company.applicants.show', $application->id))
            ->assertOk()
            ->assertSee('Budi Santoso')
            ->assertSee('Pengembang perangkat lunak berpengalaman 4 tahun.')
            ->assertSee('Institut Teknologi Bandung')
            ->assertSee('Software Engineer - PT Teknologi Maju')
            ->assertSee('Laravel (Mahir)')
            ->assertSee('Juara 1 Hackathon Nasional')
            ->assertSee('Siap bergabung segera.');

        $pdfResponse = $this->actingAs($company->user)
            ->get(route('company.applicants.cv.download', $application->id));

        $pdfResponse->assertOk();
        $pdfResponse->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-1.4', $pdfResponse->getContent());
    }

    /**
     * PBI 2.3.1 & 2.3.2 - Perusahaan lain dan akun non-perusahaan dilarang mengakses atau mengubah pelamar.
     */
    public function test_pbi_2_3_access_control_restricts_other_companies_and_non_company_users(): void
    {
        $ownerCompany = CompanyProfile::factory()->create();
        $otherCompany = CompanyProfile::factory()->create();
        $jobseekerUser = User::factory()->create(['role' => 'pencari_kerja']);
        $govUser = User::factory()->create(['role' => 'pemerintah']);

        $job = JobPosting::factory()->published()->for($ownerCompany, 'company')->create();
        $application = JobApplication::factory()->for($job)->create();

        // Tamu dialihkan ke login perusahaan
        $this->get(route('company.applicants.index'))->assertRedirect(route('company.login'));
        $this->get(route('company.jobs.applicants.index', $job->id))->assertRedirect(route('company.login'));
        $this->get(route('company.applicants.show', $application->id))->assertRedirect(route('company.login'));

        // Pencari kerja & pemerintah mendapatkan 403
        foreach ([$jobseekerUser, $govUser] as $unauthorizedUser) {
            $this->actingAs($unauthorizedUser)->get(route('company.applicants.index'))->assertForbidden();
            $this->actingAs($unauthorizedUser)->get(route('company.jobs.applicants.index', $job->id))->assertForbidden();
            $this->actingAs($unauthorizedUser)->get(route('company.applicants.show', $application->id))->assertForbidden();
            $this->actingAs($unauthorizedUser)->get(route('company.applicants.cv.download', $application->id))->assertForbidden();
            $this->actingAs($unauthorizedUser)->patch(route('company.applicants.status.update', $application->id), ['status' => 'review'])->assertForbidden();
            $this->actingAs($unauthorizedUser)->patch(route('company.applicants.accept', $application->id), ['offered_salary' => 8000000])->assertForbidden();
        }

        // Perusahaan lain mendapatkan 403 untuk lowongan & lamaran milik perusahaan lain
        $this->actingAs($otherCompany->user)->get(route('company.jobs.applicants.index', $job->id))->assertForbidden();
        $this->actingAs($otherCompany->user)->get(route('company.applicants.show', $application->id))->assertForbidden();
        $this->actingAs($otherCompany->user)->get(route('company.applicants.cv.download', $application->id))->assertForbidden();
        $this->actingAs($otherCompany->user)->patch(route('company.applicants.status.update', $application->id), ['status' => 'wawancara'])->assertForbidden();
        $this->actingAs($otherCompany->user)->patch(route('company.applicants.accept', $application->id), ['offered_salary' => 9000000])->assertForbidden();

        $this->assertSame('terkirim', $application->fresh()->status);
        $this->assertNull($application->fresh()->offered_salary);
    }

    /**
     * PBI 2.3.2 - Perusahaan memperbarui status lamaran sesuai tahapan seleksi dan perubahan terlihat di PBI 1.2.3.
     */
    public function test_pbi_2_3_2_company_can_update_selection_status_and_jobseeker_sees_update(): void
    {
        $company = CompanyProfile::factory()->create();
        $job = JobPosting::factory()->published()->for($company, 'company')->create([
            'title' => 'Product Designer',
        ]);
        $application = JobApplication::factory()->for($job)->create([
            'status' => 'terkirim',
        ]);

        // Tahap 1: review -> terlihat "Dalam peninjauan" pada PBI 1.2.3
        $this->actingAs($company->user)
            ->patch(route('company.applicants.status.update', $application->id), ['status' => 'review'])
            ->assertRedirect(route('company.applicants.show', $application->id));

        $this->assertSame('review', $application->fresh()->status);

        $this->actingAs($application->jobseeker->user)
            ->get(route('jobseeker.applications'))
            ->assertOk()
            ->assertSee('Product Designer')
            ->assertSee('Dalam peninjauan');

        // Tahap 2: wawancara -> terlihat "Wawancara" pada PBI 1.2.3
        $this->actingAs($company->user)
            ->patch(route('company.applicants.status.update', $application->id), ['status' => 'wawancara'])
            ->assertRedirect(route('company.applicants.show', $application->id));

        $this->assertSame('wawancara', $application->fresh()->status);

        $this->actingAs($application->jobseeker->user)
            ->get(route('jobseeker.applications'))
            ->assertOk()
            ->assertSee('Wawancara');

        // Status tidak valid atau 'diterima' tanpa penawaran gaji ditolak
        $this->actingAs($company->user)
            ->from(route('company.applicants.show', $application->id))
            ->patch(route('company.applicants.status.update', $application->id), ['status' => 'diterima'])
            ->assertRedirect(route('company.applicants.show', $application->id))
            ->assertSessionHasErrors('status');

        $this->assertSame('wawancara', $application->fresh()->status);
    }

    /**
     * PBI 2.3.3 - Perusahaan menetapkan kandidat diterima beserta penawaran gaji; status menjadi diterima dan terlihat di PBI 1.2.3.
     */
    public function test_pbi_2_3_3_company_can_accept_applicant_with_salary_offer(): void
    {
        $company = CompanyProfile::factory()->create();
        $job = JobPosting::factory()->published()->for($company, 'company')->create([
            'title' => 'Data Engineer',
        ]);
        $application = JobApplication::factory()->for($job)->create([
            'status' => 'offering',
            'offered_salary' => null,
        ]);

        // Validasi: nominal gaji wajib diisi dan > 0
        $this->actingAs($company->user)
            ->from(route('company.applicants.show', $application->id))
            ->patch(route('company.applicants.accept', $application->id), ['offered_salary' => ''])
            ->assertRedirect(route('company.applicants.show', $application->id))
            ->assertSessionHasErrors('offered_salary');

        $this->actingAs($company->user)
            ->from(route('company.applicants.show', $application->id))
            ->patch(route('company.applicants.accept', $application->id), ['offered_salary' => 0])
            ->assertRedirect(route('company.applicants.show', $application->id))
            ->assertSessionHasErrors('offered_salary');

        $this->assertSame('offering', $application->fresh()->status);

        // Penetapan diterima + penawaran gaji valid
        $this->actingAs($company->user)
            ->patch(route('company.applicants.accept', $application->id), ['offered_salary' => 11500000])
            ->assertRedirect(route('company.applicants.show', $application->id))
            ->assertSessionHas('status');

        $application->refresh();
        $this->assertSame('diterima', $application->status);
        $this->assertEquals(11500000.00, (float) $application->offered_salary);

        // Terlihat di PBI 1.2.3 (Riwayat Lamaran pelamar)
        $this->actingAs($application->jobseeker->user)
            ->get(route('jobseeker.applications'))
            ->assertOk()
            ->assertSee('Data Engineer')
            ->assertSee('Diterima')
            ->assertSee('Penawaran gaji Rp 11.500.000');
    }
}
