<?php

namespace Tests\Feature;

use App\Models\CompanyProfile;
use App\Models\JobApplication;
use App\Models\JobPosting;
use App\Models\JobseekerProfile;
use App\Models\PsychologicalQuestion;
use App\Models\PsychologicalTest;
use App\Models\PsychologicalTestAttempt;
use App\Models\PsychologicalTestResult;
use App\Models\User;
use App\Services\PsychologicalTestConfigurableScoring;
use App\Services\PsychologicalTestPolicyService;
use App\Services\PsychologicalTestPracticeScoring;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class GovernmentPsychologicalTestManagementTest extends TestCase
{
    use RefreshDatabase;

    private const BASE_URL = '/pemerintah/tes-psikologi';

    #[DataProvider('unauthorizedActors')]
    public function test_unauthorized_users_cannot_manage_psychological_tests(?string $role, bool $isActive): void
    {
        if ($role !== null) {
            $this->actingAs(User::factory()->create(['role' => $role, 'is_active' => $isActive]));
        }

        $response = $this->get(self::BASE_URL);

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

    public function test_admin_can_create_update_toggle_and_delete_package_and_questions(): void
    {
        $admin = User::factory()->create(['role' => 'pemerintah', 'is_active' => true]);

        // 1. Buat paket tanpa scoring_version terlebih dahulu (aktif tidak otomatis mengisi versi)
        $createResponse = $this->actingAs($admin)->post(self::BASE_URL, [
            'title' => 'Paket Psikologi Standar Nasional',
            'description' => 'Tes standar Kemnaker.',
            'duration_minutes' => 25,
            'scoring_version' => '',
            'is_active' => '1',
        ]);

        $test = PsychologicalTest::where('title', 'Paket Psikologi Standar Nasional')->firstOrFail();
        $createResponse->assertRedirect(route('government.psychological-tests.show', ['psychologicalTest' => $test->id]));
        $this->assertTrue($test->is_active);
        $this->assertNull($test->scoring_version);

        // 2. Toggle status tidak mengisi scoring_version secara diam-diam
        $this->actingAs($admin)->patch(self::BASE_URL.'/'.$test->id.'/status')->assertRedirect();
        $test->refresh();
        $this->assertFalse($test->is_active);
        $this->assertNull($test->scoring_version);

        // 3. Perbarui paket dan tetapkan scoring_version eksplisit
        $this->actingAs($admin)->put(self::BASE_URL.'/'.$test->id, [
            'title' => 'Paket Psikologi Standar Nasional v1',
            'description' => 'Deskripsi terbaru.',
            'duration_minutes' => 30,
            'scoring_version' => PsychologicalTestPracticeScoring::VERSION,
            'is_active' => '1',
        ])->assertRedirect(route('government.psychological-tests.show', ['psychologicalTest' => $test->id]));

        $test->refresh();
        $this->assertSame('Paket Psikologi Standar Nasional v1', $test->title);
        $this->assertSame(PsychologicalTestPracticeScoring::VERSION, $test->scoring_version);
        $this->assertTrue($test->is_active);

        // 4. Tambah soal (termasuk bobot nol/negatif sesuai kontrak)
        $this->actingAs($admin)->post(self::BASE_URL.'/'.$test->id.'/soal', [
            'question_text' => 'Bagaimana sikap Anda saat menghadapi tenggat mendadak?',
            'category' => 'Situasi Kerja',
            'question_order' => 1,
            'option_a' => 'Menunda pekerjaan',
            'option_b' => 'Menunggu arahan',
            'option_c' => 'Menyusun prioritas bersama tim',
            'option_d' => 'Mengabaikan tenggat',
            'score_a' => 0,
            'score_b' => 1,
            'score_c' => 4,
            'score_d' => -1,
        ])->assertRedirect(route('government.psychological-tests.show', ['psychologicalTest' => $test->id]));

        $question = $test->questions()->sole();
        $this->assertSame('Situasi Kerja', $question->category);
        $this->assertSame(-1, (int) $question->score_d);

        // 5. Ubah soal
        $this->actingAs($admin)->put(self::BASE_URL.'/'.$test->id.'/soal/'.$question->id, [
            'question_text' => 'Soal revisi sikap kerja?',
            'category' => 'Integritas',
            'question_order' => 2,
            'option_a' => 'Opsi A baru',
            'option_b' => 'Opsi B baru',
            'option_c' => 'Opsi C baru',
            'option_d' => 'Opsi D baru',
            'score_a' => 1,
            'score_b' => 2,
            'score_c' => 3,
            'score_d' => 4,
        ])->assertRedirect(route('government.psychological-tests.show', ['psychologicalTest' => $test->id]));

        $question->refresh();
        $this->assertSame('Soal revisi sikap kerja?', $question->question_text);
        $this->assertSame('Integritas', $question->category);
        $this->assertSame(2, (int) $question->question_order);

        // 6. Hapus soal & paket (belum ada attempts)
        $this->actingAs($admin)
            ->delete(self::BASE_URL.'/'.$test->id.'/soal/'.$question->id)
            ->assertRedirect(route('government.psychological-tests.show', ['psychologicalTest' => $test->id]));
        $this->assertDatabaseMissing('psychological_questions', ['id' => $question->id]);

        $this->actingAs($admin)
            ->delete(self::BASE_URL.'/'.$test->id)
            ->assertRedirect(route('government.psychological-tests.index'));
        $this->assertDatabaseMissing('psychological_tests', ['id' => $test->id]);
    }

    public function test_validation_rejects_unsupported_scoring_version_and_non_integer_weights(): void
    {
        $admin = User::factory()->create(['role' => 'pemerintah', 'is_active' => true]);

        $this->actingAs($admin)->post(self::BASE_URL, [
            'title' => 'Paket Tidak Valid',
            'duration_minutes' => 20,
            'scoring_version' => 'custom-unsupported-v99',
            'is_active' => '1',
        ])->assertSessionHasErrors('scoring_version');

        $test = PsychologicalTest::create([
            'title' => 'Paket Uji Validasi',
            'duration_minutes' => 20,
            'is_active' => false,
            'scoring_version' => PsychologicalTestPracticeScoring::VERSION,
        ]);

        $this->actingAs($admin)->post(self::BASE_URL.'/'.$test->id.'/soal', [
            'question_text' => 'Pertanyaan dengan bobot pecahan',
            'category' => 'Situasi Kerja',
            'question_order' => 1,
            'option_a' => 'A',
            'option_b' => 'B',
            'option_c' => 'C',
            'option_d' => 'D',
            'score_a' => '1.5',
            'score_b' => '2',
            'score_c' => '3',
            'score_d' => '4',
        ])->assertSessionHasErrors('score_a');
    }

    public function test_configured_package_connects_end_to_end_with_pbi_131_and_132_and_blocks_package_deletion_after_attempt(): void
    {
        $admin = User::factory()->create(['role' => 'pemerintah', 'is_active' => true]);

        // Admin membuat paket & soal lewat PBI 3.3.3
        $this->actingAs($admin)->post(self::BASE_URL, [
            'title' => 'Tes Standar Terhubung PBI 1.3.1',
            'description' => 'Konfigurasi resmi pemerintah.',
            'duration_minutes' => 20,
            'scoring_version' => PsychologicalTestPracticeScoring::VERSION,
            'is_active' => '1',
        ])->assertRedirect();

        $test = PsychologicalTest::where('title', 'Tes Standar Terhubung PBI 1.3.1')->firstOrFail();

        $this->actingAs($admin)->post(self::BASE_URL.'/'.$test->id.'/soal', [
            'question_text' => 'Bagaimana Anda menyelesaikan konflik di tempat kerja?',
            'category' => 'Situasi Kerja',
            'question_order' => 1,
            'option_a' => 'Menghindar',
            'option_b' => 'Diam saja',
            'option_c' => 'Berdiskusi mencari solusi objektif',
            'option_d' => 'Memperbesar masalah',
            'score_a' => 2,
            'score_b' => 2,
            'score_c' => 4,
            'score_d' => 1,
        ])->assertRedirect();

        // Halaman detail PBI 3.3.3 menampilkan status siap
        $this->actingAs($admin)
            ->get(self::BASE_URL.'/'.$test->id)
            ->assertOk()
            ->assertSeeText('Valid untuk Sesi Baru')
            ->assertSeeText('Paket Aktif Utama');

        // Pencari kerja membuka PBI 1.3.1 dan melihat paket yang baru dikonfigurasi admin
        $jobseeker = User::factory()->create(['role' => 'pencari_kerja', 'is_active' => true]);
        $profile = JobseekerProfile::factory()->create(['user_id' => $jobseeker->id]);

        $this->actingAs($jobseeker)
            ->get(route('jobseeker.psychological.test'))
            ->assertOk()
            ->assertSeeText('Tes Standar Terhubung PBI 1.3.1')
            ->assertSeeText('1 soal')
            ->assertSeeText('20 menit');

        // Pencari kerja memulai sesi PBI 1.3.1
        $startResponse = $this->actingAs($jobseeker)
            ->postJson(route('jobseeker.psychological.attempts.store'));

        $startResponse->assertCreated();
        $attemptId = $startResponse->json('id');
        $attempt = PsychologicalTestAttempt::findOrFail($attemptId);
        $attemptQuestion = $attempt->questions()->sole();

        // Pencari kerja menjawab & mengumpulkan sesi (PBI 1.3.1 -> PBI 1.3.2)
        $this->actingAs($jobseeker)
            ->putJson(route('jobseeker.psychological.attempts.answers.update', [
                'attempt' => $attempt->id,
                'question' => $attemptQuestion->id,
            ]), ['selected_option' => 'c'])
            ->assertOk();

        $this->actingAs($jobseeker)
            ->postJson(route('jobseeker.psychological.attempts.submit', ['attempt' => $attempt->id]))
            ->assertOk();

        $result = PsychologicalTestResult::where('psychological_test_attempt_id', $attempt->id)->first();
        $this->assertNotNull($result);
        $this->assertSame(100, $result->total_score);
        $this->assertSame(PsychologicalTestPracticeScoring::VERSION, $result->scoring_version);

        // Paket yang sudah memiliki attempt tidak boleh dihapus oleh admin
        $this->actingAs($admin)
            ->delete(self::BASE_URL.'/'.$test->id)
            ->assertRedirect(route('government.psychological-tests.index'))
            ->assertSessionHas('error');
        $this->assertDatabaseHas('psychological_tests', ['id' => $test->id]);

        // Mengubah/menghapus soal sumber tidak merusak snapshot sesi terdahulu
        $sourceQuestion = PsychologicalQuestion::where('psychological_test_id', $test->id)->sole();
        $this->actingAs($admin)
            ->delete(self::BASE_URL.'/'.$test->id.'/soal/'.$sourceQuestion->id)
            ->assertRedirect();

        $attemptQuestion->refresh();
        $this->assertSame('Bagaimana Anda menyelesaikan konflik di tempat kerja?', $attemptQuestion->question_text);
    }

    public function test_admin_can_switch_primary_active_package_and_results_integrate_across_all_portals(): void
    {
        $admin = User::factory()->create(['role' => 'pemerintah', 'is_active' => true]);

        // Buat dua paket aktif: Paket 1 (ID lebih kecil) dan Paket 2 (ID lebih besar)
        $first = PsychologicalTest::create([
            'title' => 'Paket Lama Pertama',
            'duration_minutes' => 15,
            'is_active' => true,
            'scoring_version' => PsychologicalTestPracticeScoring::VERSION,
            'created_by' => $admin->id,
        ]);

        $second = PsychologicalTest::create([
            'title' => 'Paket Utama Baru',
            'description' => 'Paket terbaru untuk peserta.',
            'duration_minutes' => 25,
            'is_active' => false,
            'scoring_version' => null,
            'created_by' => $admin->id,
        ]);

        // Menjadikan Paket 2 sebagai paket utama menonaktifkan Paket 1 tanpa mengisi scoring_version diam-diam
        $this->actingAs($admin)
            ->patch(self::BASE_URL.'/'.$second->id.'/jadikan-utama')
            ->assertRedirect();

        $this->assertFalse($first->fresh()->is_active);
        $this->assertTrue($second->fresh()->is_active);
        $this->assertNull($second->fresh()->scoring_version);

        // Admin melengkapi scoring_version dan soal pada Paket 2
        $second->update(['scoring_version' => PsychologicalTestPracticeScoring::VERSION]);
        $second->questions()->create([
            'question_text' => 'Bagaimana Anda membagi prioritas saat beban kerja tinggi?',
            'category' => 'Situasi Kerja',
            'question_order' => 1,
            'option_a' => 'Menunda semua tugas',
            'option_b' => 'Mengerjakan acak',
            'option_c' => 'Menyusun urutan prioritas terukur',
            'option_d' => 'Menyerahkan ke orang lain',
            'score_a' => 1,
            'score_b' => 2,
            'score_c' => 4,
            'score_d' => 1,
        ]);

        // Pencari kerja memulai tes -> langsung menerima Paket 2 dan melihat banner sesi berjalan
        $jobseeker = User::factory()->create(['role' => 'pencari_kerja', 'is_active' => true]);
        $profile = JobseekerProfile::factory()->create(['user_id' => $jobseeker->id]);

        $attemptId = $this->actingAs($jobseeker)
            ->postJson(route('jobseeker.psychological.attempts.store'))
            ->assertCreated()
            ->json('id');

        $attempt = PsychologicalTestAttempt::findOrFail($attemptId);
        $this->assertSame($second->id, $attempt->psychological_test_id);

        $this->actingAs($jobseeker)
            ->get(route('jobseeker.psychological.test'))
            ->assertOk()
            ->assertSeeText('Sesi tes sedang berlangsung')
            ->assertSeeText('Lanjutkan Sesi Tes');

        // Jawab & kumpulkan
        $attemptQuestion = $attempt->questions()->sole();
        $this->actingAs($jobseeker)
            ->putJson(route('jobseeker.psychological.attempts.answers.update', [$attempt, $attemptQuestion]), [
                'selected_option' => 'c',
            ])
            ->assertOk();

        $this->actingAs($jobseeker)
            ->postJson(route('jobseeker.psychological.attempts.submit', $attempt))
            ->assertOk();

        // Halaman konfirmasi menampilkan skor dan tautan ke halaman hasil
        $this->actingAs($jobseeker)
            ->get(route('jobseeker.psychological.test', ['attempt' => $attempt->id]))
            ->assertOk()
            ->assertSeeText('100 / 100')
            ->assertSee(route('jobseeker.psychological.result'));

        // Profil pencari kerja menampilkan ringkasan skor tes psikologi
        $this->actingAs($jobseeker)
            ->get(route('jobseeker.profile.index'))
            ->assertOk()
            ->assertSeeText('Status Tes Psikologi Standar')
            ->assertSeeText('Skor Latihan: 100 / 100');

        // Admin pemerintah melihat riwayat sesi & hasil peserta pada halaman detail paket
        $this->actingAs($admin)
            ->get(self::BASE_URL.'/'.$second->id)
            ->assertOk()
            ->assertSeeText('Riwayat Sesi & Hasil Peserta Terbaru')
            ->assertSeeText($jobseeker->name)
            ->assertSeeText('Total: 100 / 100');

        // Perusahaan melihat hasil tes psikologi pelamar pada halaman detail lamaran
        $company = CompanyProfile::factory()->create();
        $job = JobPosting::factory()->published()->for($company, 'company')->create();
        $application = JobApplication::factory()->for($job)->for($profile, 'jobseeker')->create();

        $this->actingAs($company->user)
            ->get(route('company.applicants.show', $application->id))
            ->assertOk()
            ->assertSeeText('Hasil Tes Psikologi Pelamar')
            ->assertSeeText('Paket Utama Baru')
            ->assertSeeText('Skor: 100 / 100');
    }

    public function test_admin_can_configure_and_change_custom_scoring_rules_inline_while_preserving_old_attempt_snapshots(): void
    {
        $admin = User::factory()->create(['role' => 'pemerintah', 'is_active' => true]);

        // 1. Admin membuat paket dengan aturan penilaian kustom (percentage_max, skala 0-100, ambang 70)
        $this->actingAs($admin)->post(self::BASE_URL, [
            'title' => 'Tes Psikologi Aturan Kustom',
            'duration_minutes' => 20,
            'scoring_version' => PsychologicalTestConfigurableScoring::VERSION,
            'scoring_rule_label' => 'Standar Seleksi Kemnaker 2026',
            'scoring_calculation_mode' => PsychologicalTestConfigurableScoring::MODE_PERCENTAGE_MAX,
            'scoring_scale_min' => 0,
            'scoring_scale_max' => 100,
            'scoring_passing_score' => 70,
            'is_active' => '1',
        ])->assertRedirect();

        $test = PsychologicalTest::where('title', 'Tes Psikologi Aturan Kustom')->firstOrFail();
        $this->assertSame(PsychologicalTestConfigurableScoring::VERSION, $test->scoring_version);
        $this->assertSame('Standar Seleksi Kemnaker 2026', $test->scoring_config['rule_label']);
        $this->assertSame(70, $test->scoring_config['passing_score']);

        // Tambahkan 2 soal dengan 2 kategori berbeda
        $test->questions()->createMany([
            [
                'question_text' => 'Soal Integritas 1',
                'category' => 'Integritas',
                'question_order' => 1,
                'option_a' => 'A', 'option_b' => 'B', 'option_c' => 'C', 'option_d' => 'D',
                'score_a' => 1, 'score_b' => 2, 'score_c' => 3, 'score_d' => 4,
            ],
            [
                'question_text' => 'Soal Analisis 1',
                'category' => 'Analisis',
                'question_order' => 2,
                'option_a' => 'A', 'option_b' => 'B', 'option_c' => 'C', 'option_d' => 'D',
                'score_a' => 1, 'score_b' => 2, 'score_c' => 3, 'score_d' => 4,
            ],
        ]);

        // 2. Admin ubah aturan secara inline di halaman detail: bobot Integritas=3, Analisis=1
        $this->actingAs($admin)
            ->patch(self::BASE_URL.'/'.$test->id.'/aturan-penilaian', [
                'scoring_version' => PsychologicalTestConfigurableScoring::VERSION,
                'scoring_rule_label' => 'Standar Seleksi Kemnaker 2026',
                'scoring_calculation_mode' => PsychologicalTestConfigurableScoring::MODE_PERCENTAGE_MAX,
                'scoring_scale_min' => 0,
                'scoring_scale_max' => 100,
                'scoring_passing_score' => 70,
                'scoring_category_weights' => [
                    'Integritas' => 3,
                    'Analisis' => 1,
                ],
            ])
            ->assertRedirect(route('government.psychological-tests.show', ['psychologicalTest' => $test->id]));

        // 3. Pencari kerja mengerjakan: Integritas=d (4/4 -> 100), Analisis=b (2/4 -> 50)
        // Rata-rata tertimbang = (100*3 + 50*1) / 4 = 87.5 -> 88 (Memenuhi Standar >= 70)
        $jobseeker = User::factory()->create(['role' => 'pencari_kerja', 'is_active' => true]);
        JobseekerProfile::factory()->create(['user_id' => $jobseeker->id]);

        $attemptId = $this->actingAs($jobseeker)
            ->postJson(route('jobseeker.psychological.attempts.store'))
            ->assertCreated()
            ->json('id');

        $attempt = PsychologicalTestAttempt::findOrFail($attemptId);
        $questions = $attempt->questions()->get();

        $this->actingAs($jobseeker)
            ->putJson(route('jobseeker.psychological.attempts.answers.update', [$attempt, $questions[0]]), ['selected_option' => 'd'])
            ->assertOk();
        $this->actingAs($jobseeker)
            ->putJson(route('jobseeker.psychological.attempts.answers.update', [$attempt, $questions[1]]), ['selected_option' => 'b'])
            ->assertOk();
        $this->actingAs($jobseeker)
            ->postJson(route('jobseeker.psychological.attempts.submit', $attempt))
            ->assertOk();

        $result = $attempt->result()->sole();
        $this->assertSame(88, $result->total_score);
        $this->assertSame(['Integritas' => 100, 'Analisis' => 50], $result->category_scores);
        $this->assertTrue($result->passed_standard);

        $this->actingAs($jobseeker)
            ->get(route('jobseeker.psychological.result'))
            ->assertOk()
            ->assertSeeText('Standar Seleksi Kemnaker 2026')
            ->assertSeeText('88 / 100')
            ->assertSeeText('Memenuhi Standar');

        // 4. Admin mengubah aturan paket (skala 0-1000, ambang 900) -> hasil lama tidak berubah, sesi baru ikut aturan baru
        $this->actingAs($admin)
            ->patch(self::BASE_URL.'/'.$test->id.'/aturan-penilaian', [
                'scoring_version' => PsychologicalTestConfigurableScoring::VERSION,
                'scoring_rule_label' => 'Skala 1000 Ketat',
                'scoring_calculation_mode' => PsychologicalTestConfigurableScoring::MODE_MIN_MAX,
                'scoring_scale_min' => 0,
                'scoring_scale_max' => 1000,
                'scoring_passing_score' => 900,
                'scoring_category_weights' => [],
            ])
            ->assertRedirect();

        $this->assertSame(88, $result->fresh()->total_score);
        $this->assertTrue($result->fresh()->passed_standard);

        // Retake memakai aturan baru: semua jawaban b (1/3 dari rentang 1..4 -> 333 / 1000, Belum Memenuhi Standar)
        $retakeId = $this->actingAs($jobseeker)
            ->postJson(route('jobseeker.psychological.attempts.store'))
            ->assertCreated()
            ->json('id');

        $retake = PsychologicalTestAttempt::findOrFail($retakeId);
        foreach ($retake->questions as $q) {
            $this->actingAs($jobseeker)
                ->putJson(route('jobseeker.psychological.attempts.answers.update', [$retake, $q]), ['selected_option' => 'b'])
                ->assertOk();
        }
        $this->actingAs($jobseeker)
            ->postJson(route('jobseeker.psychological.attempts.submit', $retake))
            ->assertOk();

        $retakeResult = $retake->result()->sole();
        $this->assertSame(333, $retakeResult->total_score);
        $this->assertFalse($retakeResult->passed_standard);

        $this->actingAs($jobseeker)
            ->get(route('jobseeker.psychological.result'))
            ->assertOk()
            ->assertSeeText('Skala 1000 Ketat')
            ->assertSeeText('333 / 1000')
            ->assertSeeText('Belum Memenuhi Standar');
    }

    public function test_admin_configurable_question_targets_attempt_limit_cooldown_and_recognized_score_policy(): void
    {
        $this->freezeSecond();
        $admin = User::factory()->create(['role' => 'pemerintah', 'is_active' => true]);

        // Admin membuat paket dengan target minimal 2 soal (min 2 per kategori), maks 2 percobaan, cooldown 7 hari, skor diakui = skor terakhir
        $this->actingAs($admin)->post(self::BASE_URL, [
            'title' => 'Paket Kebijakan Penuh',
            'duration_minutes' => 25,
            'scoring_version' => PsychologicalTestPracticeScoring::VERSION,
            'min_questions_per_package' => 2,
            'max_questions_per_package' => 12,
            'min_questions_per_category' => 2,
            'max_attempts' => 2,
            'cooldown_days' => 7,
            'recognized_score_policy' => PsychologicalTestPolicyService::SCORE_POLICY_LATEST,
            'is_active' => '1',
        ])->assertRedirect();

        $test = PsychologicalTest::where('title', 'Paket Kebijakan Penuh')->firstOrFail();

        // Baru 1 soal -> sesi ditolak karena belum memenuhi minimal 2 soal
        $test->questions()->create([
            'question_text' => 'Soal 1',
            'category' => 'Situasi Kerja',
            'question_order' => 1,
            'option_a' => 'A', 'option_b' => 'B', 'option_c' => 'C', 'option_d' => 'D',
            'score_a' => 1, 'score_b' => 2, 'score_c' => 3, 'score_d' => 4,
        ]);

        $jobseeker = User::factory()->create(['role' => 'pencari_kerja', 'is_active' => true]);
        $profile = JobseekerProfile::factory()->create(['user_id' => $jobseeker->id]);

        $this->actingAs($jobseeker)
            ->postJson(route('jobseeker.psychological.attempts.store'))
            ->assertConflict()
            ->assertJsonPath('message', 'Jumlah soal pada paket (1) belum memenuhi batas minimal (2 soal).');

        // Tambah soal ke-2 dalam kategori sama -> target terpenuhi
        $test->questions()->create([
            'question_text' => 'Soal 2',
            'category' => 'Situasi Kerja',
            'question_order' => 2,
            'option_a' => 'A', 'option_b' => 'B', 'option_c' => 'C', 'option_d' => 'D',
            'score_a' => 1, 'score_b' => 2, 'score_c' => 3, 'score_d' => 4,
        ]);

        // Percobaan 1: jawab semua D (skor 100)
        $attempt1 = PsychologicalTestAttempt::findOrFail(
            $this->actingAs($jobseeker)->postJson(route('jobseeker.psychological.attempts.store'))->assertCreated()->json('id')
        );
        foreach ($attempt1->questions as $q) {
            $this->actingAs($jobseeker)
                ->putJson(route('jobseeker.psychological.attempts.answers.update', [$attempt1, $q]), ['selected_option' => 'd'])
                ->assertOk();
        }
        $this->actingAs($jobseeker)->postJson(route('jobseeker.psychological.attempts.submit', $attempt1))->assertOk();
        $this->assertSame(100, $attempt1->result()->sole()->total_score);

        // Langsung coba percobaan 2 -> ditolak oleh cooldown 7 hari
        $this->actingAs($jobseeker)
            ->postJson(route('jobseeker.psychological.attempts.store'))
            ->assertConflict();

        $this->actingAs($jobseeker)
            ->get(route('jobseeker.psychological.test'))
            ->assertOk()
            ->assertSeeText('Masa tunggu antar-percobaan (7 hari) masih berlaku.');

        // Lewati 7 hari -> percobaan 2 diizinkan; jawab semua A (skor 1)
        $this->travel(7)->days();

        $attempt2 = PsychologicalTestAttempt::findOrFail(
            $this->actingAs($jobseeker)->postJson(route('jobseeker.psychological.attempts.store'))->assertCreated()->json('id')
        );
        foreach ($attempt2->questions as $q) {
            $this->actingAs($jobseeker)
                ->putJson(route('jobseeker.psychological.attempts.answers.update', [$attempt2, $q]), ['selected_option' => 'a'])
                ->assertOk();
        }
        $this->actingAs($jobseeker)->postJson(route('jobseeker.psychological.attempts.submit', $attempt2))->assertOk();
        $this->assertSame(1, $attempt2->result()->sole()->total_score);

        // Lewati 7 hari lagi -> percobaan 3 ditolak karena batas maksimal 2 kali sudah tercapai
        $this->travel(7)->days();
        $this->actingAs($jobseeker)
            ->postJson(route('jobseeker.psychological.attempts.store'))
            ->assertConflict()
            ->assertJsonPath('message', 'Anda telah mencapai batas maksimal 2 kali percobaan untuk paket tes ini.');

        // Kebijakan skor = latest -> perusahaan melihat skor terakhir (1 / 100), bukan skor pertama (100 / 100)
        $company = CompanyProfile::factory()->create();
        $job = JobPosting::factory()->published()->for($company, 'company')->create();
        $application = JobApplication::factory()->for($job)->for($profile, 'jobseeker')->create();

        $this->actingAs($company->user)
            ->get(route('company.applicants.show', $application->id))
            ->assertOk()
            ->assertSeeText('Skor: 1 / 100')
            ->assertSeeText('Skor Terakhir');

        // Admin mengubah kebijakan skor secara inline menjadi highest -> perusahaan kini melihat skor tertinggi (100 / 100)
        $this->actingAs($admin)
            ->patch(self::BASE_URL.'/'.$test->id.'/aturan-penilaian', [
                'scoring_version' => PsychologicalTestPracticeScoring::VERSION,
                'recognized_score_policy' => PsychologicalTestPolicyService::SCORE_POLICY_HIGHEST,
            ])
            ->assertRedirect();

        $this->actingAs($company->user)
            ->get(route('company.applicants.show', $application->id))
            ->assertOk()
            ->assertSeeText('Skor: 100 / 100')
            ->assertSeeText('Skor Tertinggi');
    }
}
