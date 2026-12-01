<?php

namespace Tests\Feature;

use App\Models\CompanyProfile;
use App\Models\JobApplication;
use App\Models\JobPosting;
use App\Models\JobseekerProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class GovernmentWorkforceMatchingTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/pemerintah/pencocokan-tenaga-kerja';

    #[DataProvider('unauthorizedActors')]
    public function test_unauthorized_users_cannot_access_workforce_matching(?string $role, bool $isActive): void
    {
        if ($role !== null) {
            $this->actingAs(User::factory()->create(['role' => $role, 'is_active' => $isActive]));
        }

        $response = $this->get(self::URL);

        if ($role === null) {
            $response->assertRedirect(route('login'));
        } else {
            $response->assertForbidden();
        }
    }

    public static function unauthorizedActors(): array
    {
        return [
            'guest' => [null, true],
            'inactive government' => ['pemerintah', false],
            'company' => ['perusahaan', true],
            'jobseeker' => ['pencari_kerja', true],
        ];
    }

    public function test_matching_against_selected_job_ranks_relevant_candidate_first_and_shows_application_status(): void
    {
        $admin = User::factory()->create(['role' => 'pemerintah', 'is_active' => true]);
        $company = CompanyProfile::factory()->create(['verification_status' => 'verified']);

        $job = JobPosting::factory()->create([
            'company_profile_id' => $company->id,
            'title' => 'Senior Fullstack Web Developer',
            'category' => 'Teknologi Informasi',
            'location' => 'Jakarta Selatan',
            'education_requirement' => 'D4/S1',
            'description' => 'Membangun aplikasi web Laravel skala nasional.',
            'requirements' => 'Menguasai PHP Laravel, basis data MySQL, dan analisis sistem.',
            'status' => 'published',
        ]);

        $laravelCandidate = $this->createCandidate(
            name: 'Nadia Laravel',
            province: 'DKI Jakarta',
            city: 'Jakarta Selatan',
            degree: 'D4/S1',
            major: 'Teknik Informatika',
            skills: [['Laravel & PHP', 'Ahli'], ['MySQL & Database Design', 'Mahir']],
            bio: 'Pengembang web PHP Laravel dan MySQL dengan analisis sistem.'
        );

        $warehouseCandidate = $this->createCandidate(
            name: 'Rizky Gudang',
            province: 'Jawa Tengah',
            city: 'Kota Semarang',
            degree: 'SMA/SMK',
            major: 'Manajemen Logistik',
            skills: [['Administrasi Gudang', 'Mahir']],
            bio: 'Pengalaman administrasi stok gudang dan pengiriman barang.'
        );

        JobApplication::create([
            'job_posting_id' => $job->id,
            'jobseeker_profile_id' => $laravelCandidate->id,
            'status' => 'review',
            'applied_at' => now(),
        ]);

        $response = $this->actingAs($admin)->get(self::URL.'?job_posting_id='.$job->id);

        $response->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertSeeText('Senior Fullstack Web Developer')
            ->assertSeeText('Nadia Laravel')
            ->assertSeeText('Sudah Melamar (review)')
            ->assertSeeText('Sangat Sesuai')
            ->assertDontSeeText('Rizky Gudang');
    }

    public function test_filtering_by_category_education_skill_and_requirement_returns_only_matching_candidates(): void
    {
        $admin = User::factory()->create(['role' => 'pemerintah', 'is_active' => true]);

        $this->createCandidate(
            name: 'Dimas Akuntansi',
            province: 'Jawa Tengah',
            city: 'Kota Semarang',
            degree: 'D4/S1',
            major: 'Akuntansi',
            skills: [['Akuntansi & Laporan Keuangan', 'Mahir'], ['Microsoft Excel', 'Mahir']],
            bio: 'Berpengalaman menyusun laporan keuangan dan perpajakan Brevet.'
        );

        $this->createCandidate(
            name: 'Tono Operator',
            province: 'Jawa Barat',
            city: 'Kota Bekasi',
            degree: 'SMA/SMK',
            major: 'Teknik Mesin',
            skills: [['Quality Control & K3', 'Menengah']],
            bio: 'Operator lini produksi pabrik manufaktur.'
        );

        $this->actingAs($admin)
            ->get(self::URL.'?category=Keuangan+%26+Perbankan&education=D3&skill=Excel&requirement=Brevet')
            ->assertOk()
            ->assertSeeText('Dimas Akuntansi')
            ->assertDontSeeText('Tono Operator');

        // Pendidikan D4/S1 mengecualikan lulusan SMA/SMK
        $this->actingAs($admin)
            ->get(self::URL.'?education=D4%2FS1')
            ->assertOk()
            ->assertSeeText('Dimas Akuntansi')
            ->assertDontSeeText('Tono Operator');
    }

    /**
     * @param  list<array{0: string, 1: string}>  $skills
     */
    private function createCandidate(
        string $name,
        string $province,
        string $city,
        string $degree,
        string $major,
        array $skills,
        string $bio
    ): JobseekerProfile {
        $user = User::factory()->create([
            'name' => $name,
            'role' => 'pencari_kerja',
            'is_active' => true,
        ]);

        $profile = JobseekerProfile::factory()->create([
            'user_id' => $user->id,
            'province' => $province,
            'city' => $city,
            'nik_verified' => true,
            'bio' => $bio,
        ]);

        $profile->educations()->create([
            'institution_name' => 'Institusi Uji',
            'degree' => $degree,
            'major' => $major,
            'start_year' => 2018,
            'end_year' => 2022,
        ]);

        foreach ($skills as [$skillName, $level]) {
            $profile->skills()->create([
                'skill_name' => $skillName,
                'proficiency_level' => $level,
            ]);
        }

        return $profile;
    }
}
