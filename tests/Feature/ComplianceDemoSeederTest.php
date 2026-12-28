<?php

namespace Tests\Feature;

use App\Models\CompanyProfile;
use App\Models\User;
use App\Services\ComplianceReportService;
use Database\Seeders\ComplianceDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * PBI 3.5.2 - Pengujian data contoh dan periode bawaan Laporan Kepatuhan.
 */
class ComplianceDemoSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_menghasilkan_semua_jenis_hasil_evaluasi(): void
    {
        $this->travelTo(Carbon::parse('2026-12-28 10:00', 'Asia/Jakarta'));

        // Dijalankan dua kali untuk memastikan data tidak berlipat ganda.
        $this->seed(ComplianceDemoSeeder::class);
        $this->seed(ComplianceDemoSeeder::class);

        $this->assertSame(5, CompanyProfile::query()->count());

        foreach ([12, 11] as $month) {
            $results = collect(app(ComplianceReportService::class)->companies($month, 2026))
                ->countBy('evaluation.result')
                ->all();

            $this->assertEquals(
                ['no_findings' => 1, 'needs_review' => 2, 'priority_review' => 2],
                $results
            );
        }
    }

    public function test_periode_bawaan_mengikuti_waktu_indonesia_barat(): void
    {
        // Pukul 05.00 WIB tanggal 1 Januari masih 31 Desember menurut UTC.
        $this->travelTo(Carbon::parse('2027-01-01 05:00', 'Asia/Jakarta'));

        $admin = User::factory()->create(['role' => 'pemerintah', 'is_active' => true]);

        $this->actingAs($admin)
            ->get('/pemerintah/laporan-kepatuhan')
            ->assertOk()
            ->assertSee('Januari 2027')
            ->assertDontSee('Desember 2026');
    }
}
