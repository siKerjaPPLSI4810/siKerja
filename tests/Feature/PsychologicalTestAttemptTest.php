<?php

namespace Tests\Feature;

use App\Models\JobseekerProfile;
use App\Models\PsychologicalQuestion;
use App\Models\PsychologicalTest;
use App\Models\User;
use App\Services\PsychologicalTestAttemptStarter;
use App\Services\PsychologicalTestConfigurationValidator;
use DomainException;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class PsychologicalTestAttemptTest extends TestCase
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

    public function test_attempt_links_profile_and_test_and_preserves_question_configuration(): void
    {
        $this->freezeSecond();
        [$profile, $test, $question] = $this->createFixture();
        $attempt = (new PsychologicalTestAttemptStarter)->start($profile, $test);

        $test->update(['title' => 'Paket baru', 'duration_minutes' => 50, 'scoring_version' => null]);
        $question->update(['option_a' => 'Pilihan baru', 'score_a' => 99]);
        $question->delete();

        $attempt->refresh();
        $snapshot = $attempt->questions()->sole();

        $this->assertTrue($attempt->jobseekerProfile->is($profile));
        $this->assertTrue($attempt->test->is($test));
        $this->assertTrue($test->attempts()->sole()->is($attempt));
        $this->assertTrue($snapshot->attempt->is($attempt));
        $this->assertSame('Paket awal', $attempt->test_title);
        $this->assertSame(25, (int) $attempt->duration_minutes);
        $this->assertSame('practice-min-max-v1', $attempt->scoring_version);
        $this->assertNull($attempt->test->scoring_version);
        $this->assertTrue($attempt->started_at->equalTo(now()));
        $this->assertSame($question->id, $snapshot->source_question_id);
        $this->assertSame('Teks soal awal', $snapshot->question_text);
        $this->assertSame('Situasi kerja', $snapshot->category);
        $this->assertSame(2, (int) $snapshot->question_order);
        $this->assertSame(['a' => 'A awal', 'b' => 'B awal', 'c' => 'C awal', 'd' => 'D awal'], $snapshot->options);
        $this->assertSame(['a' => 5, 'b' => 2, 'c' => 3, 'd' => 4], $snapshot->scores);
        $this->assertArrayNotHasKey('scores', $snapshot->toArray());
        $this->assertArrayNotHasKey('score_a', $question->toArray());
    }

    public function test_an_answer_can_be_updated_and_is_unique_to_its_attempt_question(): void
    {
        [$profile, $test] = $this->createFixture();
        $starter = new PsychologicalTestAttemptStarter;
        $attempt = $starter->start($profile, $test);
        $secondAttempt = $starter->start($profile, $test);
        $snapshot = $attempt->questions()->sole();

        $answer = $snapshot->answer()->create(['selected_option' => 'a']);
        $answer->update(['selected_option' => 'b']);
        $secondAttempt->questions()->sole()->answer()->create(['selected_option' => 'c']);

        $this->assertTrue($answer->question->is($snapshot));
        $this->assertTrue($snapshot->answer()->sole()->is($answer));
        $this->assertSame('b', $attempt->answers()->sole()->selected_option);
        $this->assertSame('c', $secondAttempt->answers()->sole()->selected_option);

        $this->expectException(UniqueConstraintViolationException::class);

        $snapshot->answer()->create(['selected_option' => 'd']);
    }

    public function test_the_same_source_question_cannot_be_snapshotted_twice_in_an_attempt(): void
    {
        [$profile, $test] = $this->createFixture();
        $attempt = (new PsychologicalTestAttemptStarter)->start($profile, $test);

        $this->expectException(UniqueConstraintViolationException::class);

        $attempt->questions()->save($attempt->questions()->sole()->replicate());
    }

    public function test_a_package_without_questions_does_not_create_an_attempt(): void
    {
        [$profile, $test, $question] = $this->createFixture();
        $question->delete();

        try {
            (new PsychologicalTestAttemptStarter)->start($profile, $test);
            $this->fail('Paket kosong seharusnya ditolak.');
        } catch (DomainException $exception) {
            $this->assertSame('Paket tes psikologi belum memiliki soal.', $exception->getMessage());
            $this->assertDatabaseCount('psychological_test_attempts', 0);
        }
    }

    public function test_package_deletion_is_blocked_while_attempts_reference_it(): void
    {
        [$profile, $test] = $this->createFixture();
        (new PsychologicalTestAttemptStarter)->start($profile, $test);

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('FOREIGN KEY constraint failed');

        $test->delete();
    }

    public function test_start_rechecks_the_package_status_after_it_is_loaded(): void
    {
        [$profile, $test] = $this->createFixture();
        PsychologicalTest::whereKey($test->id)->update(['is_active' => false]);

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('Paket tes psikologi belum aktif.');

        (new PsychologicalTestAttemptStarter)->start($profile, $test);
    }

    #[DataProvider('invalidRawWeights')]
    public function test_raw_weights_are_rejected_before_integer_coercion(mixed $weight): void
    {
        [, $test, $question] = $this->createFixture();
        $question->setRawAttributes(array_replace($question->getAttributes(), ['score_a' => $weight]), true);

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('Konfigurasi paket tes belum siap digunakan. Hubungi pengelola tes.');

        app(PsychologicalTestConfigurationValidator::class)->snapshots($test, collect([$question]));
    }

    public static function invalidRawWeights(): array
    {
        return [
            'null' => [null],
            'boolean' => [true],
            'float even without fraction' => [2.0],
            'fraction' => [1.5],
            'non finite' => [INF],
            'decimal string' => ['2.5'],
            'exponent string' => ['2e0'],
            'integer overflow' => ['9223372036854775808'],
        ];
    }

    public function test_pdo_integer_strings_are_validated_and_then_copied_as_integers(): void
    {
        [, $test, $question] = $this->createFixture();
        $question->setRawAttributes(array_replace($question->getAttributes(), ['score_a' => '-5', 'score_b' => '0']), true);

        $snapshots = app(PsychologicalTestConfigurationValidator::class)->snapshots($test, collect([$question]));

        $this->assertSame(['a' => -5, 'b' => 0, 'c' => 3, 'd' => 4], $snapshots[0]['scores']);
    }

    /** @return array{JobseekerProfile, PsychologicalTest, PsychologicalQuestion} */
    private function createFixture(): array
    {
        $profile = User::factory()->create(['role' => 'pencari_kerja'])->jobseekerProfile()->create();
        $test = PsychologicalTest::create([
            'title' => 'Paket awal',
            'duration_minutes' => 25,
            'is_active' => true,
            'scoring_version' => 'practice-min-max-v1',
        ]);
        $question = $test->questions()->create([
            'question_text' => 'Teks soal awal',
            'category' => 'Situasi kerja',
            'question_order' => 2,
            'option_a' => 'A awal',
            'option_b' => 'B awal',
            'option_c' => 'C awal',
            'option_d' => 'D awal',
            'score_a' => 5,
            'score_b' => 2,
            'score_c' => 3,
            'score_d' => 4,
        ]);

        return [$profile, $test, $question];
    }
}
