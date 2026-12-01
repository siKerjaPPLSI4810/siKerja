<?php

namespace Tests\Feature;

use App\Models\JobseekerProfile;
use App\Models\PsychologicalQuestion;
use App\Models\PsychologicalTest;
use App\Models\PsychologicalTestAttempt;
use App\Models\PsychologicalTestResult;
use App\Models\User;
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
            ->assertSeeText('Paket Utama PBI 1.3.1');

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
}
