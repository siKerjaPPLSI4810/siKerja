<?php

namespace Tests\Feature;

use App\Models\PsychologicalTest;
use App\Models\PsychologicalTestAttempt;
use App\Models\PsychologicalTestResult;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class PsychologicalTestResultPageTest extends TestCase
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

    public function test_jobseeker_without_a_submission_sees_the_empty_state(): void
    {
        $this->actingAs($this->createJobseeker())->get(route('jobseeker.psychological.result'))
            ->assertOk()
            ->assertSeeText('Hasil Tes Psikologi')
            ->assertSeeText('Anda belum mengumpulkan tes psikologi.')
            ->assertSee(route('jobseeker.psychological.test'))
            ->assertDontSeeText('Lihat Konfirmasi Pengumpulan');
    }

    public function test_single_submission_shows_snapshot_title_and_time_without_claiming_an_assessment(): void
    {
        $user = $this->createJobseeker();
        $package = PsychologicalTest::create(['title' => 'Judul paket saat ini', 'is_active' => false]);
        $latest = $this->createAttempt($user, $package, 'Paket saat dikumpulkan', '2026-11-13 06:20:00');
        $this->createAttempt($user, $package, 'Paket belum dikumpulkan', null);

        // A legacy result for the same profile and package has no link to a particular attempt.
        $legacy = PsychologicalTestResult::create([
            'psychological_test_id' => $package->id,
            'jobseeker_profile_id' => $user->jobseekerProfile->id,
            'total_score' => 93,
            'assessment_summary' => 'Ringkasan fixture tanpa sesi',
        ]);
        $this->assertNull($legacy->fresh()->attempt);
        $this->assertSame(93, $legacy->fresh()->total_score);
        $this->assertNull($latest->result);

        $confirmation = route('jobseeker.psychological.test', ['attempt' => $latest->id]);
        $this->actingAs($user)->get(route('jobseeker.psychological.test'))
            ->assertOk()->assertSee(route('jobseeker.psychological.result'))->assertSee($confirmation);
        $this->get(route('jobseeker.psychological.result'))
            ->assertOk()
            ->assertSeeText('Paket saat dikumpulkan')
            ->assertSeeText('13 November 2026, 13:20 WIB')
            ->assertSee('datetime="2026-11-13T06:20:00+00:00"', false)
            ->assertSeeText('Hasil penilaian belum tersedia.')
            ->assertDontSeeText('Skor total')
            ->assertSee($confirmation)
            ->assertDontSeeText('Paket belum dikumpulkan')
            ->assertDontSeeText('Judul paket saat ini')
            ->assertDontSeeText('Ringkasan fixture tanpa sesi');
        $this->get($confirmation)->assertOk()->assertViewIs('jobseeker.psychological-test.submitted');
    }

    public function test_history_shows_retakes_and_distinct_packages_in_submission_order(): void
    {
        $user = $this->createJobseeker();
        $package = PsychologicalTest::create(['title' => 'Paket aktif']);
        $retake = $this->createAttempt($user, $package, 'Paket retake', '2026-11-13 06:20:00');
        $first = $this->createAttempt($user, $package, 'Paket percobaan pertama', '2026-11-11 06:20:00');
        $otherPackage = PsychologicalTest::create(['title' => 'Paket lain']);
        $other = $this->createAttempt($user, $otherPackage, 'Paket lain', '2026-11-12 06:20:00');
        $firstResult = $this->createResult($first, 12345);

        $retakeResult = $this->createResult($retake, 0);

        $this->assertTrue($first->result()->sole()->is($firstResult));
        $this->assertTrue($retake->result()->sole()->is($retakeResult));
        $this->assertTrue($retakeResult->attempt->is($retake));
        $this->assertSame(2, PsychologicalTestResult::count());
        $this->actingAs($user)->get(route('jobseeker.psychological.result'))
            ->assertOk()
            ->assertSeeTextInOrder([
                'Paket retake',
                'Hasil penilaian tersedia.',
                'Paket lain',
                'Hasil penilaian belum tersedia.',
                'Paket percobaan pertama',
                'Hasil penilaian tersedia.',
            ])
            ->assertSee(route('jobseeker.psychological.test', ['attempt' => $retake->id]))
            ->assertSee(route('jobseeker.psychological.test', ['attempt' => $other->id]))
            ->assertSee(route('jobseeker.psychological.test', ['attempt' => $first->id]))
            ->assertDontSeeText('Skor total')
            ->assertDontSeeText('12345');
    }

    public function test_history_paginates_and_uses_attempt_id_to_break_submission_time_ties(): void
    {
        $user = $this->createJobseeker();
        $package = PsychologicalTest::create(['title' => 'Paket aktif']);

        foreach (range(1, 11) as $number) {
            $this->createAttempt($user, $package, sprintf('Pengumpulan %02d', $number), '2026-11-13 06:20:00');
        }

        $this->actingAs($user)->get(route('jobseeker.psychological.result'))
            ->assertOk()
            ->assertSeeTextInOrder(['Pengumpulan 11', 'Pengumpulan 10', 'Pengumpulan 02'])
            ->assertDontSeeText('Pengumpulan 01')
            ->assertSee(route('jobseeker.psychological.result', ['page' => 2]));
        $this->get(route('jobseeker.psychological.result', ['page' => 2]))
            ->assertOk()->assertSeeText('Pengumpulan 01')->assertDontSeeText('Pengumpulan 02');
    }

    public function test_database_rejects_two_results_for_the_same_attempt(): void
    {
        $user = $this->createJobseeker();
        $package = PsychologicalTest::create(['title' => 'Paket aktif']);
        $attempt = $this->createAttempt($user, $package, 'Paket sesi', '2026-11-13 06:20:00');
        $this->createResult($attempt, 10);

        $this->expectException(UniqueConstraintViolationException::class);

        $this->createResult($attempt, 20);
    }

    public function test_database_rejects_a_result_for_a_missing_attempt(): void
    {
        $user = $this->createJobseeker();
        $package = PsychologicalTest::create(['title' => 'Paket aktif']);

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('FOREIGN KEY constraint failed');

        DB::table('psychological_test_results')->insert([
            'psychological_test_attempt_id' => 99999,
            'psychological_test_id' => $package->id,
            'jobseeker_profile_id' => $user->jobseekerProfile->id,
            'total_score' => 10,
        ]);
    }

    public function test_migration_preserves_existing_unlinked_results(): void
    {
        $migration = require database_path('migrations/2026_11_13_000003_link_psychological_test_results_to_attempts.php');
        $migration->down();

        $user = $this->createJobseeker();
        $package = PsychologicalTest::create(['title' => 'Paket lama']);
        $legacy = PsychologicalTestResult::create([
            'psychological_test_id' => $package->id,
            'jobseeker_profile_id' => $user->jobseekerProfile->id,
            'total_score' => 27,
        ]);

        $migration->up();

        $this->assertNull($legacy->fresh()->psychological_test_attempt_id);
        $this->assertSame(27, $legacy->fresh()->total_score);
        $this->assertDatabaseCount('psychological_test_results', 1);
    }

    public function test_result_page_requires_jobseeker_access_and_ignores_another_participants_id(): void
    {
        $owner = $this->createJobseeker();
        $package = PsychologicalTest::create(['title' => 'Paket aktif']);
        $attempt = $this->createAttempt($owner, $package, 'Paket milik peserta lain', '2026-11-13 06:20:00');
        $this->createResult($attempt, 12345);
        $url = route('jobseeker.psychological.result', ['attempt' => $attempt->id]);
        $confirmation = route('jobseeker.psychological.test', ['attempt' => $attempt->id]);

        $this->get($url)->assertRedirect(route('login'));
        $this->get($confirmation)->assertRedirect(route('login'));

        foreach (['perusahaan', 'pemerintah'] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]));
            $this->get($url)->assertForbidden();
            $this->get($confirmation)->assertForbidden();
        }

        $this->actingAs($this->createJobseeker())->get($url)
            ->assertOk()
            ->assertSeeText('Anda belum mengumpulkan tes psikologi.')
            ->assertDontSeeText('Paket milik peserta lain')
            ->assertDontSeeText('12345')
            ->assertDontSee($confirmation);
        $this->get($confirmation)->assertNotFound();
    }

    public function test_paginated_history_ignores_foreign_selectors_and_does_not_count_foreign_submissions(): void
    {
        $viewer = $this->createJobseeker();
        $other = $this->createJobseeker();
        $package = PsychologicalTest::create(['title' => 'Paket aktif']);
        $foreignAttempt = $this->createAttempt($other, $package, 'Pengumpulan rahasia peserta lain', '2026-11-14 06:20:00');
        $foreignResult = $this->createResult($foreignAttempt, 12345);

        $oldest = $this->createAttempt($viewer, $package, 'Pengumpulan sendiri 1', '2026-11-13 06:20:00');
        $ownConfirmation = route('jobseeker.psychological.test', ['attempt' => $oldest->id]);
        foreach (range(2, 11) as $number) {
            $this->createAttempt($viewer, $package, "Pengumpulan sendiri {$number}", '2026-11-13 06:20:00');
        }

        $foreignConfirmation = route('jobseeker.psychological.test', ['attempt' => $foreignAttempt->id]);
        $selectors = [
            'attempt' => $foreignAttempt->id,
            'result_id' => $foreignResult->id,
            'jobseeker_profile_id' => $other->jobseekerProfile->id,
            'user_id' => $other->id,
        ];
        $this->actingAs($viewer);

        foreach ([1, 2] as $page) {
            $this->get(route('jobseeker.psychological.result', ['page' => $page] + $selectors))
                ->assertOk()
                ->assertViewHas('submissions', fn ($history) => $history->total() === 11 && $history->lastPage() === 2)
                ->assertDontSeeText('Pengumpulan rahasia peserta lain')
                ->assertDontSeeText('Hasil penilaian tersedia.')
                ->assertDontSee('href="'.$foreignConfirmation.'"', false);
        }

        $this->get(route('jobseeker.psychological.result', ['page' => 3] + $selectors))
            ->assertOk()->assertSeeText('Halaman riwayat ini tidak tersedia.');
        $this->get($ownConfirmation)->assertOk()->assertSeeText('Jawaban tes sudah dikumpulkan');
        $this->get($foreignConfirmation.'&jobseeker_profile_id='.$viewer->jobseekerProfile->id)->assertNotFound();
        $this->get(route('jobseeker.psychological.test', ['attempt' => [$foreignAttempt->id]]))->assertNotFound();
    }

    public function test_result_with_mismatched_profile_or_package_does_not_mark_an_attempt_as_assessed(): void
    {
        $owner = $this->createJobseeker();
        $other = $this->createJobseeker();
        $package = PsychologicalTest::create(['title' => 'Paket aktif']);
        $otherPackage = PsychologicalTest::create(['title' => 'Paket lain']);
        $wrongProfile = $this->createAttempt($owner, $package, 'Sesi dengan profil berbeda', '2026-11-13 06:20:00');
        $wrongPackage = $this->createAttempt($owner, $package, 'Sesi dengan paket berbeda', '2026-11-12 06:20:00');
        $this->createResult($wrongProfile, 12345)->update(['jobseeker_profile_id' => $other->jobseekerProfile->id]);
        $this->createResult($wrongPackage, 23456)->update(['psychological_test_id' => $otherPackage->id]);

        $this->actingAs($owner)->get(route('jobseeker.psychological.result'))
            ->assertOk()
            ->assertSeeTextInOrder([
                'Sesi dengan profil berbeda',
                'Hasil penilaian belum tersedia.',
                'Sesi dengan paket berbeda',
                'Hasil penilaian belum tersedia.',
            ])
            ->assertDontSeeText('Hasil penilaian tersedia.');
    }

    private function createResult(PsychologicalTestAttempt $attempt, int $score): PsychologicalTestResult
    {
        return $attempt->result()->create([
            'psychological_test_id' => $attempt->psychological_test_id,
            'jobseeker_profile_id' => $attempt->jobseeker_profile_id,
            'total_score' => $score,
            'passed_standard' => false,
        ]);
    }

    private function createJobseeker(): User
    {
        $user = User::factory()->create(['role' => 'pencari_kerja']);
        $user->jobseekerProfile()->create();

        return $user;
    }

    private function createAttempt(User $user, PsychologicalTest $package, string $title, ?string $submittedAt): PsychologicalTestAttempt
    {
        $attempt = $package->attempts()->make([
            'jobseeker_profile_id' => $user->jobseekerProfile->id,
            'test_title' => $title,
            'duration_minutes' => 5,
            'started_at' => '2026-11-12 06:18:00',
        ]);
        $attempt->submitted_at = $submittedAt;
        $attempt->save();

        return $attempt;
    }
}
