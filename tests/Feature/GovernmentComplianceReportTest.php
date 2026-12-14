<?php

namespace Tests\Feature;

use App\Models\CompanyProfile;
use App\Models\JobPosting;
use App\Models\JobseekerProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * PBI 3.5.2 - Sub-task 3.5.2.6: menguji ketepatan data dan hasil laporan kepatuhan perusahaan,
 * beserta hak akses, filter, dan ekspor CSV.
 *
 * Periode uji: Juni 2026.
 * - PT Patuh Sentosa (DKI Jakarta, terverifikasi): semua gaji dilaporkan -> Tanpa temuan.
 * - PT Lalai Abadi (Jawa Barat, terverifikasi): 1 dari 2 gaji belum dilaporkan, 1 laporan dibantah -> Prioritas tinjauan.
 * - PT Baru Berkembang (Jawa Timur, menunggu verifikasi): belum terverifikasi -> Perlu ditinjau.
 */
class GovernmentComplianceReportTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/pemerintah/laporan-kepatuhan';

    private const API_URL = '/pemerintah/api/laporan-kepatuhan';

    private const EXPORT_URL = '/pemerintah/laporan-kepatuhan/ekspor';

    private const JUNE = '?month=6&year=2026';

    #[DataProvider('unauthorizedActors')]
    public function test_unauthorized_users_cannot_access_report_api_or_export(?string $role, bool $isActive): void
    {
        if ($role !== null) {
            $this->actingAs(User::factory()->create(['role' => $role, 'is_active' => $isActive]));
        }

        $page = $this->get(self::URL);
        $api = $this->getJson(self::API_URL);
        $export = $this->get(self::EXPORT_URL);

        if ($role === null) {
            $page->assertRedirect(route('login'));
            $api->assertUnauthorized();
            $export->assertRedirect(route('login'));
        } else {
            $page->assertForbidden();
            $api->assertForbidden();
            $export->assertForbidden();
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

    public function test_report_values_match_source_data_for_the_selected_period(): void
    {
        $this->seedSampleData();

        $response = $this->actingAs($this->governmentAdmin())->getJson(self::API_URL.self::JUNE)
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('data.period', ['month' => 6, 'year' => 2026, 'label' => 'Juni 2026'])
            ->assertJsonPath('data.summary', ['total' => 3, 'no_findings' => 1, 'needs_review' => 1, 'priority_review' => 1]);

        $companies = collect($response->json('data.companies'))->keyBy('company_name');

        // Pekerja berstatus selesai, pekerja yang baru mulai Juli, pengaduan selesai, dan pengaduan Juli tidak ikut dihitung.
        $this->assertSame(1, $companies['PT Patuh Sentosa']['active_workers']);
        $this->assertSame(0, $companies['PT Patuh Sentosa']['unreported_workers']);
        $this->assertSame(1, $companies['PT Patuh Sentosa']['salary_reports']);
        $this->assertSame(0, $companies['PT Patuh Sentosa']['open_complaints']);
        $this->assertSame(1, $companies['PT Patuh Sentosa']['active_jobs']);
        $this->assertSame('no_findings', $companies['PT Patuh Sentosa']['evaluation']['result']);

        $this->assertSame(2, $companies['PT Lalai Abadi']['active_workers']);
        $this->assertSame(1, $companies['PT Lalai Abadi']['unreported_workers']);
        $this->assertSame(1, $companies['PT Lalai Abadi']['disputed_reports']);
        $this->assertSame(['unreported_salary', 'disputed_salary_report'], $companies['PT Lalai Abadi']['evaluation']['findings']);
        $this->assertSame('priority_review', $companies['PT Lalai Abadi']['evaluation']['result']);

        $this->assertSame(['unverified_company'], $companies['PT Baru Berkembang']['evaluation']['findings']);
        $this->assertSame('needs_review', $companies['PT Baru Berkembang']['evaluation']['result']);
    }

    public function test_evaluation_changes_with_the_selected_period(): void
    {
        $this->seedSampleData();

        $july = collect($this->actingAs($this->governmentAdmin())->getJson(self::API_URL.'?month=7&year=2026')->json('data.companies'))
            ->keyBy('company_name');

        // Juli: dua pekerja aktif belum dilaporkan gajinya dan ada pengaduan baru yang belum selesai.
        $this->assertSame(2, $july['PT Patuh Sentosa']['unreported_workers']);
        $this->assertSame(1, $july['PT Patuh Sentosa']['open_complaints']);
        $this->assertSame('priority_review', $july['PT Patuh Sentosa']['evaluation']['result']);
    }

    public function test_report_page_shows_period_summary_and_company_results(): void
    {
        $this->seedSampleData();

        $this->actingAs($this->governmentAdmin())->get(self::URL.self::JUNE)
            ->assertOk()
            ->assertSeeText('Laporan dan Evaluasi Kepatuhan Perusahaan')
            ->assertSeeText('Juni 2026')
            ->assertSeeText('PT Patuh Sentosa')
            ->assertSeeText('PT Lalai Abadi')
            ->assertSeeText('PT Baru Berkembang')
            ->assertSeeText('1/2 pekerja')
            ->assertSeeText('Gaji belum dilaporkan')
            ->assertSeeText('Laporan gaji dibantah')
            ->assertSee('data-evaluation-result="priority_review"', false)
            ->assertSeeText('Cara membaca hasil evaluasi');
    }

    public function test_filters_narrow_down_the_report(): void
    {
        $this->seedSampleData();
        $admin = $this->governmentAdmin();

        $this->actingAs($admin)->getJson(self::API_URL.self::JUNE.'&province=Jawa+Barat')
            ->assertOk()
            ->assertJsonPath('data.summary.total', 1)
            ->assertJsonCount(1, 'data.companies')
            ->assertJsonPath('data.companies.0.company_name', 'PT Lalai Abadi');

        // Filter hasil evaluasi menyaring daftar, tetapi ringkasan tetap menghitung semua perusahaan.
        $this->actingAs($admin)->getJson(self::API_URL.self::JUNE.'&result=needs_review')
            ->assertOk()
            ->assertJsonPath('data.summary.total', 3)
            ->assertJsonCount(1, 'data.companies')
            ->assertJsonPath('data.companies.0.company_name', 'PT Baru Berkembang');

        $this->actingAs($admin)->get(self::URL.self::JUNE.'&province=Jawa+Barat')
            ->assertOk()
            ->assertSee('<option value="Jawa Barat" selected>', false)
            ->assertSeeText('PT Lalai Abadi')
            ->assertDontSeeText('PT Patuh Sentosa')
            ->assertSeeText('Reset');
    }

    public function test_invalid_filter_values_are_rejected(): void
    {
        $admin = $this->governmentAdmin();

        $this->actingAs($admin)->getJson(self::API_URL.'?month=13&year=2019&result=aman')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['month', 'year', 'result']);

        $this->actingAs($admin)->from(self::URL)->get(self::URL.'?month=0')
            ->assertRedirect(self::URL)
            ->assertSessionHasErrors(['month']);
    }

    public function test_csv_export_follows_filters_and_neutralizes_formulas(): void
    {
        $this->seedSampleData();
        CompanyProfile::factory()->create([
            'company_name' => '=HYPERLINK("http://contoh.test")',
            'province' => 'Jawa Barat',
            'verification_status' => 'pending',
        ]);

        $response = $this->actingAs($this->governmentAdmin())->get(self::EXPORT_URL.self::JUNE.'&province=Jawa+Barat');

        $response->assertOk();
        $this->assertStringContainsString('laporan-kepatuhan-2026-06.csv', $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('text/csv', $response->headers->get('Content-Type'));

        $csv = $response->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString('Periode;Perusahaan;Provinsi', $csv);
        $this->assertStringContainsString('"Juni 2026";"PT Lalai Abadi";"Jawa Barat";Terverifikasi', $csv);
        $this->assertStringContainsString('"Gaji belum dilaporkan, Laporan gaji dibantah";"Prioritas tinjauan"', $csv);
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringNotContainsString('PT Patuh Sentosa', $csv);
    }

    private function governmentAdmin(): User
    {
        return User::factory()->create(['role' => 'pemerintah', 'is_active' => true]);
    }

    private function seedSampleData(): void
    {
        $compliant = CompanyProfile::factory()->create(['company_name' => 'PT Patuh Sentosa', 'province' => 'DKI Jakarta', 'verification_status' => 'verified']);
        $negligent = CompanyProfile::factory()->create(['company_name' => 'PT Lalai Abadi', 'province' => 'Jawa Barat', 'verification_status' => 'verified']);
        CompanyProfile::factory()->create(['company_name' => 'PT Baru Berkembang', 'province' => 'Jawa Timur', 'verification_status' => 'pending']);

        $posting = JobPosting::factory()->create(['company_profile_id' => $compliant->id, 'status' => 'published']);
        $posting->timestamps = false;
        $posting->forceFill(['created_at' => '2026-05-10 09:00:00'])->save();

        $compliantWorker = $this->worker($compliant, 'aktif', '2026-01-10');
        $this->worker($compliant, 'selesai', '2026-01-10');
        $this->worker($compliant, 'aktif', '2026-07-01');
        $this->salaryReport($compliantWorker, $compliant, 6, 2026, 'sesuai');

        $reportedWorker = $this->worker($negligent, 'aktif', '2026-02-01');
        $this->worker($negligent, 'aktif', '2026-03-01');
        $this->salaryReport($reportedWorker, $negligent, 6, 2026, 'tidak_sesuai');

        $this->complaint($compliant, 'selesai', '2026-06-05 10:00:00');
        $this->complaint($compliant, 'masuk', '2026-07-03 10:00:00');
    }

    private function worker(CompanyProfile $company, string $status, string $startDate): int
    {
        return DB::table('hired_workers')->insertGetId([
            'company_profile_id' => $company->id,
            'jobseeker_profile_id' => JobseekerProfile::factory()->create()->id,
            'position' => 'Staf',
            'agreed_salary' => 6000000,
            'start_date' => $startDate,
            'employment_status' => $status,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function salaryReport(int $workerId, CompanyProfile $company, int $month, int $year, string $confirmation): void
    {
        DB::table('salary_reports')->insert([
            'hired_worker_id' => $workerId,
            'company_profile_id' => $company->id,
            'period_month' => $month,
            'period_year' => $year,
            'reported_amount' => 6000000,
            'payment_date' => sprintf('%04d-%02d-25', $year, $month),
            'worker_confirmation_status' => $confirmation,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function complaint(CompanyProfile $company, string $status, string $createdAt): void
    {
        DB::table('worker_complaints')->insert([
            'jobseeker_profile_id' => JobseekerProfile::factory()->create()->id,
            'company_profile_id' => $company->id,
            'ticket_number' => 'TKT-'.Str::upper(Str::random(8)),
            'complaint_type' => 'keterlambatan_gaji',
            'title' => 'Pengaduan uji',
            'description' => 'Deskripsi pengaduan uji.',
            'status' => $status,
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]);
    }
}