<?php

namespace App\Services;

use App\Models\JobseekerProfile;
use App\Models\PsychologicalQuestion;
use App\Models\PsychologicalTest;
use App\Models\PsychologicalTestAttempt;
use DomainException;

class PsychologicalTestAttemptStarter
{
    public function resumeOrStart(JobseekerProfile $profile): PsychologicalTestAttempt
    {
        return $profile->getConnection()->transaction(function () use ($profile): PsychologicalTestAttempt {
            // Serialize start requests for the same profile, even if the active package changes.
            $profile->newQuery()->lockForUpdate()->findOrFail($profile->getKey());

            $attempt = PsychologicalTestAttempt::whereBelongsTo($profile)
                ->whereNull('submitted_at')
                ->orderByDesc('id')
                ->cursor()
                ->first(fn (PsychologicalTestAttempt $attempt): bool => ! $attempt->hasExpired());

            if ($attempt !== null) {
                return $attempt;
            }

            $test = PsychologicalTest::where('is_active', true)->orderBy('id')->first();

            if ($test === null) {
                throw new DomainException('Belum ada paket tes psikologi yang aktif.');
            }

            return $this->start($profile, $test);
        }, 3);
    }

    public function start(JobseekerProfile $profile, PsychologicalTest $test): PsychologicalTestAttempt
    {
        return $test->getConnection()->transaction(function () use ($profile, $test): PsychologicalTestAttempt {
            $test = $test->newQuery()->lockForUpdate()->findOrFail($test->getKey());

            if (! $test->is_active) {
                throw new DomainException('Paket tes psikologi belum aktif.');
            }

            if ($test->duration_minutes <= 0) {
                throw new DomainException('Durasi paket tes psikologi tidak valid.');
            }

            $questions = $test->questions()->get();

            if ($questions->isEmpty()) {
                throw new DomainException('Paket tes psikologi belum memiliki soal.');
            }

            $attempt = $test->attempts()->make([
                'jobseeker_profile_id' => $profile->getKey(),
                'test_title' => $test->title,
                'duration_minutes' => $test->duration_minutes,
                'started_at' => now(),
            ]);

            if ($test->getConnection()->getSchemaBuilder()->hasColumn('psychological_test_attempts', 'scoring_version')) {
                $attempt->scoring_version = PsychologicalTestPracticeScoring::VERSION;
            }
            $attempt->save();

            $attempt->questions()->createMany($questions->map($this->snapshotQuestion(...)));

            return $attempt;
        });
    }

    private function snapshotQuestion(PsychologicalQuestion $question): array
    {
        $options = [];
        $scores = [];

        foreach (['a', 'b', 'c', 'd'] as $option) {
            $options[$option] = $question->getAttribute("option_{$option}");
            $scores[$option] = (int) $question->getAttribute("score_{$option}");
        }

        return [
            'source_question_id' => $question->getKey(),
            'question_text' => $question->question_text,
            'category' => $question->category,
            'question_order' => $question->question_order,
            'options' => $options,
            'scores' => $scores,
        ];
    }
}
