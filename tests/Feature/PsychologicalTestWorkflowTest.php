<?php

namespace Tests\Feature;

use App\Models\PsychologicalTest;
use App\Models\PsychologicalTestAttempt;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class PsychologicalTestWorkflowTest extends TestCase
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

    public function test_jobseeker_can_resume_and_submit_the_same_snapshot_and_reopen_its_confirmation(): void
    {
        $this->freezeSecond();
        $package = $this->createPackage();
        $this->actingAs($this->createJobseeker());
        $menu = route('jobseeker.psychological.test');
        $history = route('jobseeker.psychological.result');
        $start = route('jobseeker.psychological.attempts.store');

        $this->get($history)->assertOk()->assertSeeText('Anda belum mengumpulkan tes psikologi.');

        $this->get($menu)->assertOk()
            ->assertSeeText('Paket integrasi')->assertSeeText('4 soal')
            ->assertSeeText('Petunjuk Pengerjaan')->assertSeeText('Mulai Tes')
            ->assertDontSeeText('Tes sudah dikumpulkan');

        $created = $this->postJson($start)->assertCreated();
        $attempt = PsychologicalTestAttempt::findOrFail($created->json('id'));
        $page = route('jobseeker.psychological.test', ['attempt' => $attempt->id]);
        $questions = route('jobseeker.psychological.attempts.questions', $attempt);
        $submit = route('jobseeker.psychological.attempts.submit', $attempt);
        $this->assertSame('Paket integrasi', $attempt->test_title);
        $this->assertSame(5, (int) $attempt->duration_minutes);

        $package->update(['title' => 'Paket diubah', 'is_active' => false, 'duration_minutes' => 1]);
        $package->questions()->update(['question_text' => 'Soal diubah', 'score_a' => 999]);
        $package->questions()->delete();

        $this->get($page)->assertOk()->assertSee($questions)->assertSee($submit);
        $response = $this->getJson($questions)->assertOk()->assertJsonCount(4, 'questions');
        $questionIds = [];

        foreach ($response->json('questions') as $index => $question) {
            $order = $index + 1;
            $questionIds[] = $question['id'];
            $this->assertSame([
                'id' => $question['id'],
                'question_text' => "Soal {$order}",
                'category' => 'Situasi kerja',
                'question_order' => $order,
                'options' => ['a' => 'Opsi A', 'b' => 'Opsi B', 'c' => 'Opsi C', 'd' => 'Opsi D'],
                'selected_option' => null,
            ], $question);
        }
        $this->assertSame(12345, $attempt->questions()->firstOrFail()->scores['a']);

        $answerUrls = array_map(
            fn (int $id): string => route('jobseeker.psychological.attempts.answers.update', [$attempt, $id]),
            $questionIds,
        );
        $this->putJson($answerUrls[0], ['selected_option' => 'A'])->assertOk();
        $this->postJson($submit)->assertUnprocessable()->assertJsonValidationErrors('answers');
        $this->assertNull($attempt->fresh()->submitted_at);

        foreach (['a', 'b', 'c', 'd'] as $index => $option) {
            $this->putJson($answerUrls[$index], ['selected_option' => $option])
                ->assertOk()->assertJsonPath('selected_option', $option);
        }
        $this->putJson($answerUrls[0], ['selected_option' => 'b'])->assertOk();

        $this->travel(2)->minutes();
        $this->get($page)->assertOk()
            ->assertSee('data-expires-at="'.$attempt->expiresAt()->getTimestampMs().'"', false);
        $this->postJson($start)->assertOk()->assertExactJson($created->json());
        $reloaded = $this->getJson($questions)->assertOk()->json('questions');
        $this->assertSame($questionIds, array_column($reloaded, 'id'));
        $this->assertSame(['b', 'b', 'c', 'd'], array_column($reloaded, 'selected_option'));

        $this->actingAs($this->createJobseeker())->getJson($questions)->assertNotFound();
        $this->putJson($answerUrls[0], ['selected_option' => 'a'])->assertNotFound();
        $this->postJson($submit)->assertNotFound();

        $this->actingAs($attempt->jobseekerProfile->user);
        $submitted = $this->postJson($submit)->assertOk()->assertExactJson([
            'message' => 'Jawaban tes sudah dikumpulkan.',
            'redirect_url' => $page,
        ]);
        $submittedAt = now();
        $this->travel(1)->seconds();
        $this->postJson($submit)->assertOk()->assertExactJson($submitted->json());
        $this->assertTrue($attempt->fresh()->submitted_at->equalTo($submittedAt));
        $this->putJson($answerUrls[0], ['selected_option' => 'a'])->assertConflict();
        $this->assertSame('b', $attempt->questions()->findOrFail($questionIds[0])->answer->selected_option);
        $this->assertDatabaseCount('psychological_test_attempts', 1);
        $this->assertDatabaseCount('psychological_attempt_answers', 4);
        $this->assertDatabaseCount('psychological_test_results', 1);
        $this->assertNull($attempt->result()->sole()->passed_standard);

        $this->get($menu)->assertOk()->assertSeeText('Tes sudah dikumpulkan')
            ->assertSeeText('Paket integrasi')->assertSee($page);
        $this->get($page)->assertOk()->assertViewIs('jobseeker.psychological-test.submitted');

        $this->get($history)->assertOk()
            ->assertSeeText('Paket integrasi')
            ->assertSee($page)
            ->assertSeeText('Hasil penilaian tersedia.')
            ->assertSeeText('Skor latihan internal siKERJA (skala 1–100).')
            ->assertSeeText('Skor total')
            ->assertDontSeeText('Lulus')
            ->assertDontSeeText('Soal 1')
            ->assertDontSeeText('Opsi B')
            ->assertDontSeeText('12345');

        $this->actingAs($this->createJobseeker())->get($menu)->assertOk()->assertDontSee($page);
        $this->get(route('jobseeker.psychological.result', ['attempt' => $attempt->id]))
            ->assertOk()
            ->assertSeeText('Anda belum mengumpulkan tes psikologi.')
            ->assertDontSeeText('Paket integrasi')
            ->assertDontSeeText('Hasil penilaian tersedia.');
        $this->get($page)->assertNotFound();
    }

    public function test_unavailable_packages_and_expired_attempts_are_rejected_through_the_workflow(): void
    {
        $this->freezeSecond();
        $package = $this->createPackage();
        $package->update(['is_active' => false]);
        $this->actingAs($this->createJobseeker());
        $menu = route('jobseeker.psychological.test');
        $start = route('jobseeker.psychological.attempts.store');

        $this->get($menu)->assertOk()->assertSeeText('Belum ada paket tes psikologi yang aktif.');
        $this->postJson($start)->assertConflict();

        $empty = PsychologicalTest::create(['title' => 'Paket kosong', 'is_active' => true]);
        $this->get($menu)->assertOk()->assertSeeText('Paket tes aktif belum memiliki soal.');
        $this->postJson($start)->assertConflict();
        $this->assertDatabaseCount('psychological_test_attempts', 0);

        $empty->update(['is_active' => false]);
        $package->update(['is_active' => true]);
        $response = $this->postJson($start)->assertCreated();
        $attempt = PsychologicalTestAttempt::findOrFail($response->json('id'));
        $questions = route('jobseeker.psychological.attempts.questions', $attempt);
        $submit = route('jobseeker.psychological.attempts.submit', $attempt);
        $answers = $this->getJson($questions)->assertOk()->json('questions');

        foreach ($answers as $question) {
            $url = route('jobseeker.psychological.attempts.answers.update', [$attempt, $question['id']]);
            $this->putJson($url, ['selected_option' => 'a'])->assertOk();
        }

        $this->travel(5)->minutes();
        $this->getJson($questions)->assertConflict();
        $this->putJson($url, ['selected_option' => 'b'])->assertConflict();
        $this->postJson($submit)->assertConflict();
        $this->assertNull($attempt->fresh()->submitted_at);
        $this->assertSame(['a', 'a', 'a', 'a'], $attempt->answers()->pluck('selected_option')->all());
        $this->get($menu)->assertOk()->assertDontSeeText('Tes sudah dikumpulkan');
    }

    private function createJobseeker(): User
    {
        $user = User::factory()->create(['role' => 'pencari_kerja']);
        $user->jobseekerProfile()->create();

        return $user;
    }

    private function createPackage(): PsychologicalTest
    {
        $package = PsychologicalTest::create(['title' => 'Paket integrasi', 'duration_minutes' => 5, 'is_active' => true, 'scoring_version' => 'practice-min-max-v1']);

        foreach ([4, 2, 1, 3] as $order) {
            $package->questions()->create([
                'question_text' => "Soal {$order}",
                'category' => 'Situasi kerja',
                'question_order' => $order,
                'option_a' => 'Opsi A',
                'option_b' => 'Opsi B',
                'option_c' => 'Opsi C',
                'option_d' => 'Opsi D',
                'score_a' => 12345,
            ]);
        }

        return $package;
    }
}
