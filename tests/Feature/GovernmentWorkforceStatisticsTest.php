<?php

namespace Tests\Feature;

use App\Models\JobseekerProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class GovernmentWorkforceStatisticsTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/pemerintah/statistik-pencari-kerja';

    #[DataProvider('unauthorizedActors')]
    public function test_unauthorized_users_cannot_access_workforce_statistics(?string $role, bool $isActive): void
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

    public function test_statistics_by_location_education_and_competency_display_accurately(): void
    {
        $admin = User::factory()->create(['role' => 'pemerintah', 'is_active' => true]);

        $profileBandung = $this->createJobseeker('Andi Bandung', 'Jawa Barat', 'Kota Bandung', true, 'D4/S1', 'Sistem Informasi', 'Laravel & PHP', 'Mahir', 3);
        $profileJakarta = $this->createJobseeker('Budi Jakarta', 'DKI Jakarta', 'Jakarta Selatan', false, 'SMA/SMK', 'Teknik Komputer', 'Microsoft Excel', 'Menengah', 40);

        $response = $this->actingAs($admin)->get(self::URL);

        $response->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertSeeText('Statistik Pencari Kerja Menurut Lokasi')
            ->assertSeeText('Statistik Pencari Kerja Menurut Pendidikan')
            ->assertSeeText('Statistik Pencari Kerja Menurut Kompetensi')
            ->assertSeeText('Jawa Barat')
            ->assertSeeText('DKI Jakarta')
            ->assertSeeText('D4/S1')
            ->assertSeeText('SMA/SMK')
            ->assertSeeText('Laravel & PHP')
            ->assertSeeText('Microsoft Excel')
            ->assertSeeText($profileBandung->user->name)
            ->assertSeeText($profileJakarta->user->name);
    }

    public function test_period_and_category_filters_filter_statistics_and_jobseekers(): void
    {
        $admin = User::factory()->create(['role' => 'pemerintah', 'is_active' => true]);

        $recent = $this->createJobseeker('Rina Baru', 'Jawa Barat', 'Kota Bandung', true, 'D4/S1', 'Informatika', 'Laravel & PHP', 'Mahir', 2);
        $older = $this->createJobseeker('Surya Lama', 'Jawa Timur', 'Kota Surabaya', true, 'D3', 'Akuntansi', 'Akuntansi Pajak', 'Menengah', 60);

        // Filter periode 7 hari terakhir hanya menyertakan Rina Baru
        $this->actingAs($admin)
            ->get(self::URL.'?period=7_days')
            ->assertOk()
            ->assertSeeText($recent->user->name)
            ->assertDontSeeText($older->user->name);

        // Filter rentang tanggal kustom untuk data lama saja
        $start = now()->subDays(70)->format('Y-m-d');
        $end = now()->subDays(50)->format('Y-m-d');
        $this->actingAs($admin)
            ->get(self::URL."?period=custom&start_date={$start}&end_date={$end}")
            ->assertOk()
            ->assertSeeText($older->user->name)
            ->assertDontSeeText($recent->user->name);

        // Filter kategori fokus pendidikan + jenjang D3
        $this->actingAs($admin)
            ->get(self::URL.'?category_type=education&degree=D3')
            ->assertOk()
            ->assertSeeText('Statistik Pencari Kerja Menurut Pendidikan')
            ->assertDontSeeText('Statistik Pencari Kerja Menurut Lokasi')
            ->assertSeeText($older->user->name)
            ->assertDontSeeText($recent->user->name);

        // Filter kompetensi spesifik
        $this->actingAs($admin)
            ->get(self::URL.'?category_type=skill&skill=Laravel&proficiency=Mahir')
            ->assertOk()
            ->assertSeeText('Statistik Pencari Kerja Menurut Kompetensi')
            ->assertSeeText($recent->user->name)
            ->assertDontSeeText($older->user->name);
    }

    public function test_invalid_date_range_returns_validation_error(): void
    {
        $admin = User::factory()->create(['role' => 'pemerintah', 'is_active' => true]);

        $this->actingAs($admin)
            ->get(self::URL.'?period=custom&start_date=2026-11-20&end_date=2026-11-10')
            ->assertSessionHasErrors('end_date');
    }

    private function createJobseeker(
        string $name,
        string $province,
        string $city,
        bool $nikVerified,
        string $degree,
        string $major,
        string $skillName,
        string $proficiency,
        int $daysAgo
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
            'nik_verified' => $nikVerified,
        ]);

        $createdAt = now()->subDays($daysAgo);
        $profile->timestamps = false;
        $profile->forceFill(['created_at' => $createdAt, 'updated_at' => $createdAt])->save();
        $profile->timestamps = true;

        $profile->educations()->create([
            'institution_name' => 'Universitas Contoh',
            'degree' => $degree,
            'major' => $major,
            'start_year' => 2019,
            'end_year' => 2023,
        ]);

        $profile->skills()->create([
            'skill_name' => $skillName,
            'proficiency_level' => $proficiency,
        ]);

        return $profile->load('user');
    }
}
