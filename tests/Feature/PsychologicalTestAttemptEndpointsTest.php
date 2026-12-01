<?php

namespace Tests\Feature;

use App\Models\PsychologicalAttemptQuestion;
use App\Models\PsychologicalTest;
use App\Models\PsychologicalTestAttempt;
use App\Models\User;
use App\Services\PsychologicalTestAssessment;
use App\Services\PsychologicalTestAttemptStarter;
use App\Services\PsychologicalTestPracticeScoring;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class PsychologicalTestAttemptEndpointsTest extends TestCase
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

    public function test_start_uses_the_active_package_and_authenticated_profile_and_reuses_the_session(): void
    {
        $this->freezeSecond();
        $inactive = PsychologicalTest::create(['title' => 'Nonaktif', 'is_active' => false]);
        $test = $this->createPackage();
        $user = $this->createJobseeker();
        $other = $this->createJobseeker();
        $url = route('jobseeker.psychological.attempts.store');

        $response = $this->actingAs($user)->postJson($url, [
            'user_id' => $other->id,
            'jobseeker_profile_id' => $other->jobseekerProfile->id,
            'psychological_test_id' => $inactive->id,
            'duration_minutes' => 999,
            'scoring_version' => 'browser-defined-version',
        ])->assertCreated();

        $attempt = PsychologicalTestAttempt::sole();
        $this->assertTrue($attempt->test->is($test));
        $this->assertSame($test->scoring_version, $attempt->scoring_version);
        $this->assertTrue($attempt->jobseekerProfile->is($user->jobseekerProfile));
        $response->assertExactJson([
            'id' => $attempt->id,
            'started_at' => now()->toISOString(),
            'expires_at' => now()->addMinutes(20)->toISOString(),
        ]);

        $test->update(['is_active' => false]);
        $this->createPackage();
        $this->postJson($url)->assertOk()->assertExactJson($response->json());
        $this->assertDatabaseCount('psychological_test_attempts', 1);

        $this->travel(20)->minutes();
        $this->postJson($url)->assertCreated();
        $this->assertDatabaseCount('psychological_test_attempts', 2);
    }

    public function test_start_rejects_missing_or_empty_active_packages(): void
    {
        $url = route('jobseeker.psychological.attempts.store');
        $this->actingAs($this->createJobseeker())->postJson($url)
            ->assertConflict()->assertJsonPath('message', 'Belum ada paket tes psikologi yang aktif.');

        PsychologicalTest::create(['title' => 'Paket kosong', 'is_active' => true]);
        $this->postJson($url)->assertConflict()->assertJsonPath('message', 'Paket tes psikologi belum memiliki soal.');
        $this->assertDatabaseCount('psychological_test_attempts', 0);
    }

    public function test_questions_are_ordered_snapshot_data_without_internal_fields(): void
    {
        $test = $this->createPackage();
        $attempt = $this->startFor($this->createJobseeker());
        $snapshots = $attempt->questions()->get();
        $test->questions()->delete();

        $this->getJson(route('jobseeker.psychological.attempts.questions', $attempt))
            ->assertOk()
            ->assertExactJson([
                'questions' => [
                    [
                        'id' => $snapshots[0]->id,
                        'question_text' => 'Soal 1',
                        'category' => 'Situasi kerja',
                        'question_order' => 1,
                        'options' => ['a' => 'Pilihan A', 'b' => 'Pilihan B', 'c' => 'Pilihan C', 'd' => 'Pilihan D'],
                        'selected_option' => null,
                    ],
                    [
                        'id' => $snapshots[1]->id,
                        'question_text' => 'Soal 2',
                        'category' => 'Situasi kerja',
                        'question_order' => 2,
                        'options' => ['a' => 'Pilihan A', 'b' => 'Pilihan B', 'c' => 'Pilihan C', 'd' => 'Pilihan D'],
                        'selected_option' => null,
                    ],
                ],
            ]);
    }

    public function test_answer_is_saved_updated_in_place_and_returned_when_questions_are_reloaded(): void
    {
        $this->createPackage();
        $attempt = $this->startFor($this->createJobseeker());
        $question = $attempt->questions()->firstOrFail();
        $url = route('jobseeker.psychological.attempts.answers.update', [$attempt, $question]);

        $this->putJson($url, ['selected_option' => 'A', 'score' => 100, 'user_id' => 999])
            ->assertOk()->assertExactJson(['question_id' => $question->id, 'selected_option' => 'a']);

        $answer = $question->answer()->sole();
        $this->putJson($url, ['selected_option' => 'd'])
            ->assertOk()->assertExactJson(['question_id' => $question->id, 'selected_option' => 'd']);

        $this->assertSame('d', $answer->fresh()->selected_option);
        $this->assertDatabaseCount('psychological_attempt_answers', 1);
        $this->getJson(route('jobseeker.psychological.attempts.questions', $attempt))
            ->assertOk()->assertJsonPath('questions.0.selected_option', 'd')
            ->assertJsonPath('questions.1.selected_option', null);
    }

    public function test_invalid_or_missing_options_are_rejected(): void
    {
        $this->createPackage();
        $attempt = $this->startFor($this->createJobseeker());
        $url = route('jobseeker.psychological.attempts.answers.update', [$attempt, $attempt->questions()->firstOrFail()]);

        foreach ([[], ['selected_option' => 'e'], ['selected_option' => ['a']]] as $payload) {
            $this->putJson($url, $payload)->assertUnprocessable()->assertJsonValidationErrors('selected_option');
        }

        $this->assertDatabaseCount('psychological_attempt_answers', 0);
    }

    public function test_question_from_another_session_is_rejected_even_for_the_same_owner(): void
    {
        $test = $this->createPackage();
        $user = $this->createJobseeker();
        $attempt = $this->startFor($user);
        $otherAttempt = $test->attempts()->create([
            'jobseeker_profile_id' => $user->jobseekerProfile->id,
            'test_title' => $test->title,
            'started_at' => now(),
            'duration_minutes' => 20,
        ]);
        $question = $otherAttempt->questions()->save($attempt->questions()->firstOrFail()->replicate());

        $this->putJson(route('jobseeker.psychological.attempts.answers.update', [$attempt, $question]), [
            'selected_option' => 'a',
        ])->assertNotFound();
        $this->assertDatabaseCount('psychological_attempt_answers', 0);
    }

    public function test_another_jobseeker_cannot_read_or_write_an_attempt(): void
    {
        $this->createPackage();
        $attempt = $this->startFor($this->createJobseeker());
        $question = $attempt->questions()->firstOrFail();
        $this->actingAs($this->createJobseeker());

        $this->getJson(route('jobseeker.psychological.attempts.questions', $attempt))->assertNotFound();
        $this->putJson(route('jobseeker.psychological.attempts.answers.update', [$attempt, $question]), [
            'selected_option' => 'a',
            'jobseeker_profile_id' => $attempt->jobseeker_profile_id,
        ])->assertNotFound();
        $this->assertDatabaseCount('psychological_attempt_answers', 0);
    }

    public function test_attempt_uses_its_saved_duration_and_rejects_writes_at_expiry(): void
    {
        $this->freezeSecond();
        $test = $this->createPackage();
        $attempt = $this->startFor($this->createJobseeker());
        $url = route('jobseeker.psychological.attempts.answers.update', [$attempt, $attempt->questions()->firstOrFail()]);
        $test->update(['duration_minutes' => 60]);

        $this->travel(1199)->seconds();
        $this->putJson($url, ['selected_option' => 'a'])->assertOk();
        $this->travel(1)->seconds();
        $this->putJson($url, ['selected_option' => 'b'])->assertConflict();
        $this->getJson(route('jobseeker.psychological.attempts.questions', $attempt))->assertConflict();
        $this->assertSame('a', $attempt->answers()->sole()->selected_option);
    }

    public function test_guests_and_users_without_the_jobseeker_role_are_rejected_on_all_endpoints(): void
    {
        $start = route('jobseeker.psychological.attempts.store');
        $questions = route('jobseeker.psychological.attempts.questions', 1);
        $answer = route('jobseeker.psychological.attempts.answers.update', [1, 1]);

        $this->postJson($start)->assertUnauthorized();
        $this->getJson($questions)->assertUnauthorized();
        $this->putJson($answer, ['selected_option' => 'a'])->assertUnauthorized();

        foreach (['perusahaan', 'pemerintah'] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]));
            $this->postJson($start)->assertForbidden();
            $this->getJson($questions)->assertForbidden();
            $this->putJson($answer, ['selected_option' => 'a'])->assertForbidden();
        }
    }

    public function test_instruction_and_attempt_pages_expose_the_existing_endpoints_to_the_owner(): void
    {
        $this->freezeSecond();
        $this->createPackage();
        $user = $this->createJobseeker();
        $instructionUrl = route('jobseeker.psychological.test');
        $this->actingAs($user)->get($instructionUrl)
            ->assertOk()->assertSeeText('Mulai Tes')
            ->assertSee(route('jobseeker.psychological.attempts.store'));

        $attempt = $this->startFor($user);
        $attemptUrl = route('jobseeker.psychological.test', ['attempt' => $attempt->id]);
        $question = $attempt->questions()->firstOrFail();
        $this->putJson(route('jobseeker.psychological.attempts.answers.update', [$attempt, $question]), [
            'selected_option' => 'c',
        ])->assertOk();

        $this->travel(1)->minutes();
        $this->get($attemptUrl)
            ->assertOk()->assertViewIs('jobseeker.psychological-test.attempt')
            ->assertSeeText('Sebelumnya')->assertSeeText('Selanjutnya')
            ->assertSee('name="csrf-token"', false)
            ->assertSee('js/psychological-test.js')
            ->assertSee(route('jobseeker.psychological.attempts.questions', $attempt))
            ->assertSee(route('jobseeker.psychological.attempts.answers.update', [$attempt, 'QUESTION_ID']))
            ->assertSee('data-expires-at="'.$attempt->expiresAt()->getTimestampMs().'"', false)
            ->assertSee('data-server-time="'.now()->getTimestampMs().'"', false)
            ->assertDontSee('12345');

        $this->getJson(route('jobseeker.psychological.attempts.questions', $attempt))
            ->assertOk()->assertJsonPath('questions.0.selected_option', 'c');
        $this->assertDatabaseCount('psychological_test_attempts', 1);
    }

    public function test_attempt_page_requires_login_jobseeker_role_and_ownership(): void
    {
        $this->createPackage();
        $attempt = $this->startFor($this->createJobseeker());
        $url = route('jobseeker.psychological.test', ['attempt' => $attempt->id]);

        $this->actingAs($this->createJobseeker())->get($url)->assertNotFound();
        $this->actingAs(User::factory()->create(['role' => 'perusahaan']))->get($url)->assertForbidden();
        $this->app['auth']->guard()->forgetUser();
        $this->get($url)->assertRedirect(route('login'));
    }

    public function test_expired_attempt_can_render_its_page_but_cannot_load_questions(): void
    {
        $this->freezeSecond();
        $this->createPackage();
        $attempt = $this->startFor($this->createJobseeker());

        $this->travel(20)->minutes();
        $this->get(route('jobseeker.psychological.test', ['attempt' => $attempt->id]))
            ->assertOk()
            ->assertSee('data-expires-at="'.now()->getTimestampMs().'"', false);
        $this->getJson(route('jobseeker.psychological.attempts.questions', $attempt))->assertConflict();
    }

    public function test_owner_can_submit_saved_snapshot_answers_and_repeating_submit_keeps_the_same_confirmation(): void
    {
        $this->freezeSecond();
        $test = $this->createPackage();
        $user = $this->createJobseeker();
        $attempt = $this->startFor($user);
        $this->answerAll($attempt);
        $test->questions()->delete();
        $test->update(['is_active' => false, 'duration_minutes' => 1]);
        $this->travel(2)->minutes();
        $url = route('jobseeker.psychological.attempts.submit', $attempt);
        $confirmation = route('jobseeker.psychological.test', ['attempt' => $attempt->id]);

        $this->get($confirmation)->assertOk()->assertSeeText('Selesaikan Tes')->assertSee($url);
        $submitted = $this->postJson($url)->assertOk()->assertJsonPath('redirect_url', $confirmation);
        $this->assertTrue($attempt->fresh()->submitted_at->equalTo(now()));
        $this->get($confirmation)->assertOk()->assertViewIs('jobseeker.psychological-test.submitted')
            ->assertSeeText('Jawaban tes sudah dikumpulkan');
        $this->getJson(route('jobseeker.psychological.attempts.questions', $attempt))
            ->assertConflict()->assertJsonPath('redirect_url', $confirmation);

        $this->travel(20)->minutes();
        $this->postJson($url)->assertOk()->assertExactJson($submitted->json());
        $this->assertTrue($attempt->fresh()->submitted_at->equalTo(now()->subMinutes(20)));
        $this->assertDatabaseCount('psychological_test_attempts', 1);
        $this->assertDatabaseCount('psychological_attempt_answers', 2);
        $this->assertDatabaseCount('psychological_test_results', 1);
        $this->assertSame(100, $attempt->result()->sole()->total_score);
    }

    public function test_submit_requires_all_answers_to_be_saved_and_ignores_answers_in_the_request(): void
    {
        $this->createPackage();
        $attempt = $this->startFor($this->createJobseeker());
        $question = $attempt->questions()->firstOrFail();
        $question->answer()->create(['selected_option' => 'a']);

        $this->postJson(route('jobseeker.psychological.attempts.submit', $attempt), [
            'answers' => ['a', 'b'],
        ])->assertUnprocessable()->assertJsonValidationErrors('answers');

        $this->assertNull($attempt->fresh()->submitted_at);
        $this->assertDatabaseCount('psychological_attempt_answers', 1);
    }

    public function test_instruction_menu_links_only_the_owners_latest_submission_even_when_its_package_is_inactive(): void
    {
        $this->freezeSecond();
        $menuUrl = route('jobseeker.psychological.test');
        $user = $this->createJobseeker();
        $firstPackage = $this->createPackage();
        $firstPackage->update(['title' => 'Paket pengumpulan lama']);
        $first = $this->startFor($user);

        $this->get($menuUrl)->assertOk()
            ->assertSeeText('Petunjuk Pengerjaan')
            ->assertDontSeeText('Tes sudah dikumpulkan');

        $this->answerAll($first);
        $this->postJson(route('jobseeker.psychological.attempts.submit', $first))->assertOk();
        $firstPackage->update(['is_active' => false]);

        $this->travel(1)->seconds();
        $secondPackage = $this->createPackage();
        $secondPackage->update(['title' => 'Paket yang dikumpulkan terakhir']);
        $second = $this->startFor($user);
        $this->answerAll($second);
        $this->postJson(route('jobseeker.psychological.attempts.submit', $second))->assertOk();
        $secondPackage->update(['is_active' => false, 'title' => 'Paket yang diubah admin']);

        $confirmation = route('jobseeker.psychological.test', ['attempt' => $second->id]);
        $this->get($menuUrl)->assertOk()
            ->assertSeeText('Belum ada paket tes psikologi yang aktif.')
            ->assertSeeText('Tes sudah dikumpulkan')
            ->assertSeeText('Paket yang dikumpulkan terakhir')
            ->assertSeeText('Lihat Konfirmasi Pengumpulan')
            ->assertSee($confirmation)
            ->assertDontSeeText('Paket pengumpulan lama')
            ->assertDontSeeText('Paket yang diubah admin');
        $this->get($confirmation)->assertOk()
            ->assertViewIs('jobseeker.psychological-test.submitted')
            ->assertSeeText('Paket yang dikumpulkan terakhir');

        $this->createPackage();
        $retake = $this->startFor($user);
        $this->get($menuUrl)->assertOk()
            ->assertSeeText('Mulai Tes')
            ->assertSee($confirmation);
        $this->postJson(route('jobseeker.psychological.attempts.store'))
            ->assertOk()->assertJsonPath('id', $retake->id);

        $this->actingAs($this->createJobseeker())->get($menuUrl)->assertOk()
            ->assertSeeText('Petunjuk Pengerjaan')
            ->assertDontSeeText('Tes sudah dikumpulkan')
            ->assertDontSee($confirmation);
        $this->get($confirmation)->assertNotFound();
    }

    public function test_submitted_answers_cannot_be_changed_and_submitted_attempt_is_not_resumed(): void
    {
        $this->createPackage();
        $attempt = $this->startFor($this->createJobseeker());
        $this->answerAll($attempt);
        $this->postJson(route('jobseeker.psychological.attempts.submit', $attempt))->assertOk();
        $question = $attempt->questions()->firstOrFail();

        $this->putJson(route('jobseeker.psychological.attempts.answers.update', [$attempt, $question]), [
            'selected_option' => 'd',
        ])->assertConflict();
        $this->assertSame('a', $question->answer()->sole()->selected_option);
        $this->postJson(route('jobseeker.psychological.attempts.store'))->assertCreated();
        $this->assertDatabaseCount('psychological_test_attempts', 2);
    }

    public function test_submit_at_the_deadline_is_rejected_even_if_answers_are_complete(): void
    {
        $this->freezeSecond();
        $this->createPackage();
        $attempt = $this->startFor($this->createJobseeker());
        $this->answerAll($attempt);

        $this->travel(20)->minutes();
        $this->postJson(route('jobseeker.psychological.attempts.submit', $attempt))->assertConflict();
        $this->assertNull($attempt->fresh()->submitted_at);
        $this->assertDatabaseCount('psychological_test_results', 0);
    }

    public function test_only_the_authenticated_jobseeker_who_owns_the_attempt_can_submit_it(): void
    {
        $this->createPackage();
        $attempt = $this->startFor($this->createJobseeker());
        $this->answerAll($attempt);
        $url = route('jobseeker.psychological.attempts.submit', $attempt);

        $this->actingAs($this->createJobseeker())->postJson($url)->assertNotFound();
        $this->actingAs(User::factory()->create(['role' => 'perusahaan']))->postJson($url)->assertForbidden();
        $this->app['auth']->guard()->forgetUser();
        $this->postJson($url)->assertUnauthorized();
        $this->assertNull($attempt->fresh()->submitted_at);
    }

    public function test_practice_scoring_normalizes_snapshot_points_by_category_and_keeps_results_per_retake(): void
    {
        $package = $this->createPackage();
        $questions = $package->questions()->get();
        $questions[0]->update(['category' => 'Prioritas', 'score_a' => 0, 'score_b' => 2, 'score_c' => 4, 'score_d' => 6]);
        $questions[1]->update(['category' => 'Adaptasi', 'score_a' => 2, 'score_b' => 4, 'score_c' => 6, 'score_d' => 10]);
        $package->questions()->create([
            'question_text' => 'Soal prioritas tambahan',
            'question_order' => 3,
            'category' => 'Prioritas',
            'option_a' => 'Pilihan A',
            'option_b' => 'Pilihan B',
            'option_c' => 'Pilihan C',
            'option_d' => 'Pilihan D',
            'score_a' => 1,
            'score_b' => 2,
            'score_c' => 3,
            'score_d' => 5,
        ]);
        $user = $this->createJobseeker();
        $assessment = app(PsychologicalTestAssessment::class);

        foreach ([
            // The first category earns 6 of a 1–11 range, giving 50.5 before rounding.
            [['c', 'c', 'b'], 51, ['Prioritas' => 51, 'Adaptasi' => 51]],
            [['b', 'c', 'a'], 34, ['Prioritas' => 21, 'Adaptasi' => 51]],
            [['a', 'a', 'a'], 1, ['Prioritas' => 1, 'Adaptasi' => 1]],
            [['d', 'd', 'd'], 100, ['Prioritas' => 100, 'Adaptasi' => 100]],
        ] as [$options, $total, $categories]) {
            $attempt = $this->startFor($user);
            $this->assertSame(PsychologicalTestPracticeScoring::VERSION, $attempt->scoring_version);
            $questionsUrl = route('jobseeker.psychological.attempts.questions', $attempt);
            $snapshotQuestions = $this->getJson($questionsUrl)->assertOk()->assertJsonCount(3, 'questions');
            foreach ($snapshotQuestions->json('questions') as $index => $question) {
                $this->assertArrayNotHasKey('scores', $question);
                $answerUrl = route('jobseeker.psychological.attempts.answers.update', [$attempt, $question['id']]);
                $this->putJson($answerUrl, ['selected_option' => $options[$index]])->assertOk();
            }

            $this->postJson(route('jobseeker.psychological.attempts.submit', $attempt))->assertOk();
            $result = $attempt->result()->sole();
            $this->assertSame($total, $result->total_score);
            $this->assertSame($categories, $result->category_scores);
            $this->assertSame(PsychologicalTestPracticeScoring::VERSION, $result->scoring_version);
            $this->assertNull($result->passed_standard);
            $this->assertTrue($assessment->assess($attempt)->is($result));
        }

        $this->assertDatabaseCount('psychological_test_results', 4);
        $this->get(route('jobseeker.psychological.result'))->assertOk()
            ->assertSeeText('Skor latihan internal siKERJA (skala 1–100).')
            ->assertSeeText('Skor ini belum divalidasi pemerintah sebagai hasil asesmen psikologi.')
            ->assertSeeText('1 / 100')->assertSeeText('34 / 100')->assertSeeText('51 / 100')->assertSeeText('100 / 100')
            ->assertDontSeeText('Lulus');
        $this->actingAs($this->createJobseeker())->get(route('jobseeker.psychological.result'))
            ->assertOk()->assertDontSeeText('51 / 100');
    }

    public function test_unsubmitted_attempt_cannot_be_assessed(): void
    {
        $this->createPackage();
        $attempt = $this->startFor($this->createJobseeker());
        $this->answerAll($attempt);

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('Tes belum dikumpulkan.');

        app(PsychologicalTestAssessment::class)->assess($attempt);
    }

    public function test_invalid_snapshot_or_missing_answer_cannot_produce_a_result(): void
    {
        $this->createPackage();
        $user = $this->createJobseeker();
        $assessment = app(PsychologicalTestAssessment::class);

        foreach ([
            [['a' => 1, 'b' => 2, 'c' => 3], true, 'Snapshot soal atau bobot tidak valid.'],
            [['a' => 1, 'b' => '2', 'c' => 3, 'd' => 4], true, 'Snapshot soal atau bobot tidak valid.'],
            [['a' => 2, 'b' => 2, 'c' => 2, 'd' => 2], true, 'Rentang skor tes atau kategori bernilai nol.'],
            [['a' => 1, 'b' => 2, 'c' => 3, 'd' => 4], false, 'Pilihan jawaban snapshot belum lengkap atau tidak valid.'],
        ] as [$scores, $answered, $expected]) {
            $attempt = $this->startFor($user);
            $snapshot = $attempt->questions()->firstOrFail();
            $snapshot->update(['scores' => $scores, 'category' => 'Kategori tersendiri']);
            if ($answered) {
                $this->answerAll($attempt);
                $this->postJson(route('jobseeker.psychological.attempts.submit', $attempt))->assertOk();
                $this->assertNotNull($attempt->fresh()->submitted_at);
            } else {
                $attempt->submitted_at = now();
                $attempt->save();
            }

            try {
                $assessment->assess($attempt);
                $this->fail('Penilaian seharusnya ditolak.');
            } catch (DomainException $exception) {
                $this->assertSame($expected, $exception->getMessage());
            }
            $this->assertDatabaseCount('psychological_test_results', 0);
        }
    }

    public function test_legacy_attempt_can_be_submitted_without_assigning_a_scoring_version(): void
    {
        $this->createPackage();
        $attempt = $this->startFor($this->createJobseeker());
        $attempt->scoring_version = null;
        $attempt->save();
        $this->postJson(route('jobseeker.psychological.attempts.store'))
            ->assertOk()->assertJsonPath('id', $attempt->id);
        $this->assertNull($attempt->fresh()->scoring_version);
        $this->answerAll($attempt);

        $this->postJson(route('jobseeker.psychological.attempts.submit', $attempt))->assertOk();
        $this->assertNotNull($attempt->fresh()->submitted_at);
        $this->assertNull($attempt->fresh()->scoring_version);
        $this->assertDatabaseCount('psychological_test_results', 0);
        $this->get(route('jobseeker.psychological.result'))->assertOk()
            ->assertSeeText('Hasil penilaian belum tersedia.');
    }

    #[DataProvider('invalidPackageScoringVersions')]
    public function test_invalid_package_version_rejects_new_sessions_without_partial_data(?string $version): void
    {
        $package = $this->createPackage();
        $package->update(['scoring_version' => $version]);

        $this->actingAs($this->createJobseeker())
            ->postJson(route('jobseeker.psychological.attempts.store'), [
                'scoring_version' => PsychologicalTestPracticeScoring::VERSION,
            ])
            ->assertConflict()
            ->assertJsonPath('message', 'Versi penilaian paket tes belum dikonfigurasi atau belum didukung. Hubungi pengelola tes.');

        $this->assertDatabaseCount('psychological_test_attempts', 0);
        $this->assertDatabaseCount('psychological_attempt_questions', 0);
        $this->assertDatabaseCount('psychological_test_results', 0);
    }

    public static function invalidPackageScoringVersions(): array
    {
        return [
            'legacy null' => [null],
            'empty' => [''],
            'whitespace' => [' '],
            'unsupported' => ['practice-min-max-v2'],
        ];
    }

    public function test_package_version_changes_do_not_change_resumed_sessions_or_saved_results(): void
    {
        $package = $this->createPackage();
        $attempt = $this->startFor($this->createJobseeker());
        $snapshot = $attempt->questions()->get()->toArray();
        $start = route('jobseeker.psychological.attempts.store');

        foreach ([null, 'practice-min-max-v2'] as $version) {
            $package->update(['scoring_version' => $version]);
            $this->postJson($start)->assertOk()->assertJsonPath('id', $attempt->id);
            $this->assertSame(PsychologicalTestPracticeScoring::VERSION, $attempt->fresh()->scoring_version);
            $this->assertSame($snapshot, $attempt->questions()->get()->toArray());
        }

        $this->answerAll($attempt);
        $this->postJson(route('jobseeker.psychological.attempts.submit', $attempt))->assertOk();
        $result = $attempt->result()->sole();
        $savedResult = $result->getAttributes();
        $this->assertSame(100, $result->total_score);
        $this->assertSame(PsychologicalTestPracticeScoring::VERSION, $result->scoring_version);

        $package->update(['scoring_version' => null]);
        $this->postJson($start)->assertConflict();
        $this->assertTrue(app(PsychologicalTestAssessment::class)->assess($attempt)->is($result));
        $this->assertSame($savedResult, $result->fresh()->getAttributes());
        $this->assertDatabaseCount('psychological_test_attempts', 1);
        $this->assertDatabaseCount('psychological_test_results', 1);
    }

    public function test_package_version_migration_preserves_legacy_data_without_backfill(): void
    {
        $migration = require database_path('migrations/2026_12_01_000001_add_scoring_version_to_psychological_tests.php');
        $migration->down();
        $package = PsychologicalTest::create(['title' => 'Paket lama', 'is_active' => true]);
        $original = $package->fresh()->getAttributes();

        $migration->up();

        $this->assertNull($package->fresh()->scoring_version);
        $this->assertSame($original, array_diff_key($package->fresh()->getAttributes(), ['scoring_version' => true]));
        $this->actingAs($this->createJobseeker())->get(route('jobseeker.psychological.test'))
            ->assertOk()->assertSeeText('Paket lama');
    }

    #[DataProvider('invalidSourceConfigurations')]
    public function test_invalid_source_configuration_is_rejected_without_leaking_details(string $target, array $changes): void
    {
        $package = $this->createPackage();
        if ($target === 'package') {
            DB::table('psychological_tests')->where('id', $package->id)->update($changes);
        } else {
            // Leave a valid first question to prove the whole package is rejected.
            $question = $package->questions()->get()->last();
            DB::table('psychological_questions')->where('id', $question->id)->update($changes);
        }
        $entries = [];
        Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$entries): void {
            if ($event->message === 'Psychological test configuration rejected.') {
                $entries[] = $event;
            }
        });

        $response = $this->actingAs($this->createJobseeker())
            ->postJson(route('jobseeker.psychological.attempts.store'))->assertConflict();
        $response->assertDontSee('score_a')->assertDontSee('12345')->assertDontSee('invalid_weight');
        $response->assertJsonPath('message', isset($changes['duration_minutes'])
            ? 'Durasi paket tes psikologi tidak valid.'
            : 'Konfigurasi paket tes belum siap digunakan. Hubungi pengelola tes.');
        $this->assertDatabaseCount('psychological_test_attempts', 0);
        $this->assertDatabaseCount('psychological_attempt_questions', 0);
        $this->assertCount(1, $entries);
        $this->assertSame('warning', $entries[0]->level);
        $this->assertSame($package->id, $entries[0]->context['psychological_test_id']);
        $this->assertArrayHasKey('reason', $entries[0]->context);
        $this->assertArrayNotHasKey('scores', $entries[0]->context);
        $this->assertArrayNotHasKey('answers', $entries[0]->context);
    }

    public static function invalidSourceConfigurations(): array
    {
        return [
            'empty title' => ['package', ['title' => ' ']],
            'zero duration' => ['package', ['duration_minutes' => 0]],
            'negative duration' => ['package', ['duration_minutes' => -1]],
            'fractional duration' => ['package', ['duration_minutes' => 2.5]],
            'non numeric duration' => ['package', ['duration_minutes' => 'bad']],
            'empty question' => ['question', ['question_text' => ' ']],
            'empty category' => ['question', ['category' => ' ']],
            'category exceeds schema' => ['question', ['category' => str_repeat('x', 51)]],
            'missing option a' => ['question', ['option_a' => '']],
            'missing option b' => ['question', ['option_b' => ' ']],
            'missing option c' => ['question', ['option_c' => '']],
            'missing option d' => ['question', ['option_d' => '']],
            'option exceeds schema' => ['question', ['option_d' => str_repeat('x', 256)]],
            'non numeric weight' => ['question', ['score_a' => 'invalid']],
            'fractional weight' => ['question', ['score_a' => 1.5]],
            'weight exceeds integer column' => ['question', ['score_a' => 2147483648]],
            'invalid order' => ['question', ['question_order' => 'invalid']],
            'constant category among valid categories' => ['question', ['category' => 'Konstan', 'score_a' => 3, 'score_b' => 3, 'score_c' => 3, 'score_d' => 3]],
        ];
    }

    public function test_zero_total_range_is_rejected_but_a_constant_question_in_a_variable_category_is_valid(): void
    {
        $package = $this->createPackage();
        $package->questions()->update(['score_a' => -2, 'score_b' => -2, 'score_c' => -2, 'score_d' => -2]);
        $this->actingAs($this->createJobseeker())->postJson(route('jobseeker.psychological.attempts.store'))->assertConflict();
        $this->assertDatabaseCount('psychological_test_attempts', 0);

        $package->questions()->firstOrFail()->update(['score_a' => -4, 'score_b' => -1, 'score_c' => 0, 'score_d' => 2]);
        $attempt = $this->startFor($this->createJobseeker());
        $this->answerAll($attempt);
        $this->postJson(route('jobseeker.psychological.attempts.submit', $attempt))->assertOk();
        $result = $attempt->result()->sole();
        $this->assertSame(1, $result->total_score);
        $this->assertSame(['Situasi kerja' => 1], $result->category_scores);

        // Source corruption cannot retroactively invalidate a running snapshot or its result.
        $savedResult = $result->getAttributes();
        $package->questions()->update(['option_a' => '', 'score_a' => 'invalid']);
        $this->assertSame($savedResult, app(PsychologicalTestAssessment::class)->assess($attempt)->getAttributes());
    }

    public function test_snapshot_write_failure_rolls_back_the_attempt_and_preceding_snapshot_rows(): void
    {
        $this->createPackage();
        $user = $this->createJobseeker();
        $dispatcher = PsychologicalAttemptQuestion::getEventDispatcher();
        PsychologicalAttemptQuestion::setEventDispatcher(clone $dispatcher);
        $created = 0;
        PsychologicalAttemptQuestion::created(function () use (&$created): void {
            if (++$created === 2) {
                throw new RuntimeException('Simulated snapshot persistence failure.');
            }
        });

        try {
            app(PsychologicalTestAttemptStarter::class)->resumeOrStart($user->jobseekerProfile);
            $this->fail('Persistence failure must propagate after rollback.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Simulated snapshot persistence failure.', $exception->getMessage());
        } finally {
            PsychologicalAttemptQuestion::setEventDispatcher($dispatcher);
        }

        $this->assertSame(2, $created);
        $this->assertDatabaseCount('psychological_test_attempts', 0);
        $this->assertDatabaseCount('psychological_attempt_questions', 0);
        $this->assertDatabaseCount('psychological_attempt_answers', 0);
        $this->assertDatabaseCount('psychological_test_results', 0);
    }

    private function answerAll(PsychologicalTestAttempt $attempt): void
    {
        foreach ($attempt->questions as $question) {
            $question->answer()->create(['selected_option' => 'a']);
        }
    }

    public function test_outdated_schema_rejects_start_and_submit_without_losing_saved_answers(): void
    {
        $this->createPackage();
        $attempt = $this->startFor($this->createJobseeker());
        $this->answerAll($attempt);
        Schema::table('psychological_test_attempts', fn ($table) => $table->dropColumn('submitted_at'));

        $message = 'Finalisasi tes belum tersedia karena skema penyimpanan belum diperbarui. Jawaban yang tersimpan tetap ada.';

        $this->get(route('jobseeker.psychological.test'))->assertOk()
            ->assertDontSeeText('Tes sudah dikumpulkan');
        $this->postJson(route('jobseeker.psychological.attempts.submit', $attempt))
            ->assertStatus(503)->assertJsonPath('message', $message);
        $this->postJson(route('jobseeker.psychological.attempts.store'))
            ->assertStatus(503)->assertJsonPath('message', $message);
        $this->assertDatabaseCount('psychological_test_attempts', 1);
        $this->assertDatabaseCount('psychological_attempt_answers', 2);
        $this->assertDatabaseCount('psychological_test_results', 0);
    }

    private function createJobseeker(): User
    {
        $user = User::factory()->create(['role' => 'pencari_kerja']);
        $user->jobseekerProfile()->create();

        return $user;
    }

    private function createPackage(): PsychologicalTest
    {
        $test = PsychologicalTest::create(['title' => 'Paket aktif', 'duration_minutes' => 20, 'is_active' => true, 'scoring_version' => PsychologicalTestPracticeScoring::VERSION]);

        foreach ([2, 1] as $order) {
            $test->questions()->create([
                'question_text' => "Soal {$order}",
                'category' => 'Situasi kerja',
                'question_order' => $order,
                'option_a' => 'Pilihan A',
                'option_b' => 'Pilihan B',
                'option_c' => 'Pilihan C',
                'option_d' => 'Pilihan D',
                'score_a' => 12345,
            ]);
        }

        return $test;
    }

    private function startFor(User $user): PsychologicalTestAttempt
    {
        $response = $this->actingAs($user)->postJson(route('jobseeker.psychological.attempts.store'))->assertCreated();

        return PsychologicalTestAttempt::findOrFail($response->json('id'));
    }
}
