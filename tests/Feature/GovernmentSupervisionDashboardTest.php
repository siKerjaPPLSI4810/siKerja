<?php

namespace Tests\Feature;

use App\Models\CompanyProfile;
use App\Models\JobApplication;
use App\Models\JobPosting;
use App\Models\JobseekerProfile;
use App\Models\User;
use App\Services\SupervisionDashboardService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * PBI 3.5.1 - Sub-task 3.5.1.6: menguji konsistensi angka dashboard pengawasan
 * dengan data sumber, beserta hak akses, filter, dan endpoint API.
 */
class GovernmentSupervisionDashboardTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/pemerintah/dashboard-pengawasan';

    private const API_URL = '/pemerintah/api/dashboard-pengawasan';

    #[DataProvider('unauthorizedActors')]
    public function test_unauthorized_users_cannot_access_dashboard_page_or_api(?string $role, bool $isActive): void
    {
        if ($role !== null) {
            $this->actingAs(User::factory()->create(['role' => $role, 'is_active' => $isActive]));
        }

        $page = $this->get(self::URL);
        $api = $this->getJson(self::API_URL);

        if ($role === null) {
            $page->assertRedirect(route('login'));
            $api->assertUnauthorized();
        } else {
            $page->assertForbidden();
            $api->assertForbidden();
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

    public function test_indicator_values_are_consistent_with_source_data(): void
    {
        $this->seedSampleData();

        $indicators = app(SupervisionDashboardService::class)->indicators();

        // Angka dashboard dibandingkan dengan hitungan langsung dari tabel sumber.
        $this->assertSame(
            JobseekerProfile::whereHas('user', fn ($query) => $query->where('role', 'pencari_kerja'))->count(),
            $indicators['jobseekers']['value']
        );
        $this->assertSame(3, $indicators['jobseekers']['value']);
        $this->assertSame(2, $indicators['jobseekers']['note_value']);

        $this->assertSame(JobPosting::where('status', 'published')->count(), $indicators['active_jobs']['value']);
        $this->assertSame(2, $indicators['active_jobs']['value']);
        $this->assertSame(1, $indicators['active_jobs']['note_value']);

        $this->assertSame(CompanyProfile::where('verification_status', 'verified')->count(), $indicators['verified_companies']['value']);
        $this->assertSame(1, $indicators['verified_companies']['value']);
        $this->assertSame(3, $indicators['verified_companies']['note_value']);

        $this->assertSame(
            DB::table('worker_complaints')->whereIn('status', ['masuk', 'diverifikasi', 'mediasi', 'tindak_lanjut'])->count(),
            $indicators['complaints']['value']
        );
        $this->assertSame(2, $indicators['complaints']['value']);
        $this->assertSame(4, $indicators['complaints']['note_value']);
    }

    public function test_dashboard_page_and_api_show_the_same_numbers(): void
    {
        $this->seedSampleData();
        $admin = $this->governmentAdmin();

        $this->actingAs($admin)->get(self::URL)
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertSeeText('Dashboard Pengawasan Ketenagakerjaan')
            ->assertSeeText('Pencari kerja terdaftar')
            ->assertSeeText('2 NIK terverifikasi')
            ->assertSeeText('1 menunggu persetujuan')
            ->assertSeeText('3 perusahaan terdaftar')
            ->assertSeeText('4 total pengaduan')
            ->assertSee('monthly-trend-chart', false)
            ->assertSee('company-verification-chart', false);

        $this->actingAs($admin)->getJson(self::API_URL)
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('data.indicators.jobseekers.value', 3)
            ->assertJsonPath('data.indicators.active_jobs.value', 2)
            ->assertJsonPath('data.indicators.verified_companies.value', 1)
            ->assertJsonPath('data.indicators.complaints.value', 2)
            ->assertJsonPath('data.company_verification', ['pending' => 1, 'verified' => 1, 'rejected' => 1])
            ->assertJsonStructure(['data' => ['filters', 'monthly_trend' => ['labels', 'job_postings', 'job_applications'], 'provinces', 'generated_at']]);
    }

    public function test_province_summary_and_monthly_trend_match_source_data(): void
    {
        $this->seedSampleData();

        $summary = app(SupervisionDashboardService::class)->summary();
        $rows = collect($summary['provinces'])->keyBy('province');

        $this->assertSame(
            ['province' => 'DKI Jakarta', 'jobseekers' => 2, 'active_jobs' => 2, 'verified_companies' => 1, 'open_complaints' => 2],
            $rows['DKI Jakarta']
        );
        $this->assertSame(
            ['province' => 'Jawa Barat', 'jobseekers' => 1, 'active_jobs' => 0, 'verified_companies' => 0, 'open_complaints' => 0],
            $rows['Jawa Barat']
        );

        $trend = $summary['monthly_trend'];
        $this->assertCount(SupervisionDashboardService::TREND_MONTHS, $trend['labels']);
        $this->assertSame(JobPosting::where('created_at', '>=', now()->startOfMonth())->count(), end($trend['job_postings']));
        $this->assertSame(1, end($trend['job_applications']));
        $this->assertSame(JobPosting::count() - 1, array_sum($trend['job_postings']), 'Lowongan berumur lebih dari 6 bulan tidak ikut dihitung.');
    }

    public function test_filters_narrow_down_dashboard_data(): void
    {
        $this->seedSampleData();
        $admin = $this->governmentAdmin();

        $this->actingAs($admin)->getJson(self::API_URL.'?province=Jawa+Barat')
            ->assertOk()
            ->assertJsonPath('data.filters.province', 'Jawa Barat')
            ->assertJsonPath('data.indicators.jobseekers.value', 1)
            ->assertJsonPath('data.indicators.active_jobs.value', 0)
            ->assertJsonPath('data.indicators.complaints.value', 0)
            ->assertJsonCount(1, 'data.provinces');

        $this->actingAs($admin)->getJson(self::API_URL.'?category='.urlencode('Keuangan & Perbankan'))
            ->assertOk()
            ->assertJsonPath('data.indicators.active_jobs.value', 1)
            ->assertJsonPath('data.indicators.jobseekers.value', 3);

        $this->actingAs($admin)->getJson(self::API_URL.'?period=30_days')
            ->assertOk()
            ->assertJsonPath('data.indicators.jobseekers.value', 2)
            ->assertJsonPath('data.indicators.complaints.note_value', 3);

        $this->actingAs($admin)->get(self::URL.'?province=Jawa+Barat')
            ->assertOk()
            ->assertSee('<option value="Jawa Barat" selected>', false)
            ->assertSeeText('Reset');
    }

    public function test_invalid_filter_values_are_rejected(): void
    {
        $admin = $this->governmentAdmin();

        $this->actingAs($admin)->getJson(self::API_URL.'?period=sepuluh_tahun')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['period']);

        $this->actingAs($admin)->from(self::URL)->get(self::URL.'?province='.str_repeat('a', 101))
            ->assertRedirect(self::URL)
            ->assertSessionHasErrors(['province']);
    }

    public function test_dashboard_shows_empty_state_without_data(): void
    {
        $this->actingAs($this->governmentAdmin())->get(self::URL)
            ->assertOk()
            ->assertSeeText('Belum ada perusahaan terdaftar.')
            ->assertSeeText('Data belum tersedia.');
    }

    private function governmentAdmin(): User
    {
        return User::factory()->create(['role' => 'pemerintah', 'is_active' => true]);
    }

    /**
     * Data contoh: 3 pencari kerja, 3 perusahaan, 5 lowongan, 4 pengaduan.
     */
    private function seedSampleData(): void
    {
        $jakartaA = $this->jobseeker('DKI Jakarta', true, daysAgo: 3);
        $jakartaB = $this->jobseeker('DKI Jakarta', true, daysAgo: 10);
        $this->jobseeker('Jawa Barat', false, daysAgo: 60);

        // Profil milik akun non-pencari kerja tidak boleh ikut dihitung.
        JobseekerProfile::factory()->create([
            'user_id' => User::factory()->create(['role' => 'perusahaan'])->id,
            'province' => 'DKI Jakarta',
        ]);

        $verified = CompanyProfile::factory()->create(['province' => 'DKI Jakarta', 'verification_status' => 'verified']);
        CompanyProfile::factory()->create(['province' => 'Jawa Barat', 'verification_status' => 'pending']);
        CompanyProfile::factory()->create(['province' => 'Jawa Timur', 'verification_status' => 'rejected']);

        $itJob = JobPosting::factory()->create(['company_profile_id' => $verified->id, 'status' => 'published', 'category' => 'Teknologi Informasi']);
        JobPosting::factory()->create(['company_profile_id' => $verified->id, 'status' => 'published', 'category' => 'Keuangan & Perbankan']);
        JobPosting::factory()->create(['company_profile_id' => $verified->id, 'status' => 'pending_approval']);
        JobPosting::factory()->create(['company_profile_id' => $verified->id, 'status' => 'closed']);

        $oldJob = JobPosting::factory()->create(['company_profile_id' => $verified->id, 'status' => 'closed']);
        $oldJob->timestamps = false;
        $oldJob->forceFill(['created_at' => now()->subYear(), 'updated_at' => now()->subYear()])->save();

        JobApplication::factory()->create(['job_posting_id' => $itJob->id, 'jobseeker_profile_id' => $jakartaA->id, 'applied_at' => now()]);

        $this->complaint($jakartaA, $verified, 'masuk', daysAgo: 1);
        $this->complaint($jakartaB, $verified, 'mediasi', daysAgo: 5);
        $this->complaint($jakartaA, $verified, 'selesai', daysAgo: 20);
        $this->complaint($jakartaB, $verified, 'ditolak', daysAgo: 45);
    }

    private function jobseeker(string $province, bool $nikVerified, int $daysAgo): JobseekerProfile
    {
        $profile = JobseekerProfile::factory()->create([
            'user_id' => User::factory()->create(['role' => 'pencari_kerja', 'is_active' => true])->id,
            'province' => $province,
            'nik_verified' => $nikVerified,
        ]);

        $profile->timestamps = false;
        $profile->forceFill(['created_at' => now()->subDays($daysAgo), 'updated_at' => now()->subDays($daysAgo)])->save();

        return $profile;
    }

    private function complaint(JobseekerProfile $jobseeker, CompanyProfile $company, string $status, int $daysAgo): void
    {
        DB::table('worker_complaints')->insert([
            'jobseeker_profile_id' => $jobseeker->id,
            'company_profile_id' => $company->id,
            'ticket_number' => 'TKT-'.Str::upper(Str::random(8)),
            'complaint_type' => 'keterlambatan_gaji',
            'title' => 'Pengaduan uji',
            'description' => 'Deskripsi pengaduan uji.',
            'status' => $status,
            'created_at' => now()->subDays($daysAgo),
            'updated_at' => now()->subDays($daysAgo),
        ]);
    }
}