<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class PsychologicalTestInstructionsTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        if (config('database.default') !== 'sqlite'
            || config('database.connections.sqlite.driver') !== 'sqlite'
            || config('database.connections.sqlite.database') !== ':memory:'
            || filled(config('database.connections.sqlite.url'))) {
            throw new RuntimeException('Tes psikologi memerlukan SQLite :memory: tanpa DB_URL.');
        }
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('jobseeker.psychological.test'))
            ->assertRedirect(route('login'));
    }

    #[DataProvider('nonJobseekerRoles')]
    public function test_other_roles_cannot_open_the_page(string $role): void
    {
        $this->actingAs(User::factory()->create(['role' => $role]))
            ->get(route('jobseeker.psychological.test'))
            ->assertForbidden();
    }

    public static function nonJobseekerRoles(): array
    {
        return [
            'perusahaan' => ['perusahaan'],
            'pemerintah' => ['pemerintah'],
        ];
    }

    public function test_jobseeker_sees_active_test_metadata_without_question_data(): void
    {
        $this->createTest(['title' => 'Paket nonaktif', 'is_active' => false]);
        $testId = $this->createTest();
        $anotherTestId = $this->createTest(['title' => 'Paket aktif kedua']);
        $this->createQuestion($testId);
        $this->createQuestion($testId);
        $this->createQuestion($anotherTestId);

        $this->actingAs(User::factory()->create(['role' => 'pencari_kerja']))
            ->get(route('jobseeker.psychological.test'))
            ->assertOk()
            ->assertViewHas('test', fn (object $test): bool => array_keys((array) $test) === [
                'title', 'description', 'duration_minutes', 'question_count',
            ])
            ->assertSeeText('Paket Latihan')
            ->assertSeeText('Bacalah petunjuk sebelum mengerjakan.')
            ->assertSeeText('Petunjuk Pengerjaan')
            ->assertSeeText('2 soal')
            ->assertSeeText('37 menit')
            ->assertDontSeeText('Paket nonaktif')
            ->assertDontSeeText('Paket aktif kedua')
            ->assertDontSee('Isi soal internal')
            ->assertDontSee('Opsi internal A')
            ->assertDontSee('987654321');
    }

    public function test_jobseeker_sees_unavailable_message_when_only_inactive_tests_exist(): void
    {
        $this->createTest(['title' => 'Paket nonaktif', 'is_active' => false]);

        $this->actingAs(User::factory()->create(['role' => 'pencari_kerja']))
            ->get(route('jobseeker.psychological.test'))
            ->assertOk()
            ->assertSeeText('Belum ada paket tes psikologi yang aktif.')
            ->assertDontSeeText('Paket nonaktif');
    }

    public function test_jobseeker_sees_empty_package_message_when_active_test_has_no_questions(): void
    {
        $this->createTest();

        $this->actingAs(User::factory()->create(['role' => 'pencari_kerja']))
            ->get(route('jobseeker.psychological.test'))
            ->assertOk()
            ->assertSeeText('Paket Latihan')
            ->assertSeeText('0 soal')
            ->assertSeeText('37 menit')
            ->assertSeeText('Paket tes aktif belum memiliki soal.');
    }

    private function createTest(array $overrides = []): int
    {
        return DB::table('psychological_tests')->insertGetId(array_replace([
            'title' => 'Paket Latihan',
            'description' => 'Bacalah petunjuk sebelum mengerjakan.',
            'duration_minutes' => 37,
            'is_active' => true,
        ], $overrides));
    }

    private function createQuestion(int $testId): void
    {
        DB::table('psychological_questions')->insert([
            'psychological_test_id' => $testId,
            'question_text' => 'Isi soal internal',
            'option_a' => 'Opsi internal A',
            'option_b' => 'Opsi internal B',
            'option_c' => 'Opsi internal C',
            'option_d' => 'Opsi internal D',
            'score_a' => 987654321,
        ]);
    }
}
