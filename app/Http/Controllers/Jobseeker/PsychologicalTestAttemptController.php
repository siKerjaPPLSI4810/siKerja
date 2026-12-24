<?php

namespace App\Http\Controllers\Jobseeker;

use App\Http\Controllers\Controller;
use App\Models\PsychologicalAttemptQuestion;
use App\Models\PsychologicalTestAttempt;
use App\Services\PsychologicalTestAssessment;
use App\Services\PsychologicalTestAttemptStarter;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PsychologicalTestAttemptController extends Controller
{
    public function store(Request $request, PsychologicalTestAttemptStarter $starter): JsonResponse
    {
        $profile = $request->user()->jobseekerProfile;
        // Pastikan pengguna sudah memiliki profil pencari kerja sebelum memulai sesi tes.
        abort_if($profile === null, 409, 'Profil pencari kerja belum tersedia.');

        $this->ensureSubmissionColumnIsAvailable();

        try {
            // Lanjutkan sesi aktif yang ada atau buat sesi baru beserta snapshot soal.
            $attempt = $starter->resumeOrStart($profile);
        } catch (DomainException $exception) {
            abort(409, $exception->getMessage());
        }

        return response()->json([
            'id' => $attempt->id,
            'started_at' => $attempt->started_at->toISOString(),
            'expires_at' => $attempt->expiresAt()->toISOString(),
        ], $attempt->wasRecentlyCreated ? 201 : 200);
    }

    public function questions(Request $request, string $attempt): JsonResponse
    {
        $attempt = $this->ownedAttempts($request)->findOrFail($attempt);
        if ($attempt->submitted_at !== null) {
            return $this->submittedResponse($attempt, 409);
        }
        abort_if($attempt->hasExpired(), 409, 'Waktu pengerjaan tes sudah berakhir.');

        // Muat daftar snapshot soal beserta opsi jawaban yang sudah dipilih peserta.
        $questions = $attempt->questions()
            ->select('id', 'question_text', 'category', 'question_order', 'options')
            ->with('answer:id,psychological_attempt_question_id,selected_option')
            ->get();

        return response()->json([
            'questions' => $questions->map(fn (PsychologicalAttemptQuestion $question): array => [
                'id' => $question->id,
                'question_text' => $question->question_text,
                'category' => $question->category,
                'question_order' => $question->question_order,
                'options' => $question->options,
                'selected_option' => $question->answer?->selected_option,
            ]),
        ])->header('Cache-Control', 'no-store');
    }

    public function saveAnswer(Request $request, string $attempt, string $question): JsonResponse
    {
        $ownedAttempts = $this->ownedAttempts($request);

        return DB::transaction(function () use ($request, $ownedAttempts, $attempt, $question): JsonResponse {
            $attempt = (clone $ownedAttempts)->lockForUpdate()->findOrFail($attempt);
            if ($attempt->submitted_at !== null) {
                return $this->submittedResponse($attempt, 409);
            }
            $question = $attempt->questions()->select('id')->findOrFail($question);
            $validated = $request->validate([
                'selected_option' => ['required', 'string', Rule::in(['a', 'b', 'c', 'd', 'A', 'B', 'C', 'D'])],
            ]);
            abort_if($attempt->hasExpired(), 409, 'Waktu pengerjaan tes sudah berakhir.');

            // Normalisasi pilihan ke huruf kecil lalu simpan secara idempoten dengan upsert.
            $selectedOption = strtolower($validated['selected_option']);
            $question->answer()->upsert(
                [['selected_option' => $selectedOption]],
                ['psychological_attempt_question_id'],
                ['selected_option'],
            );

            return response()->json([
                'question_id' => $question->id,
                'selected_option' => $selectedOption,
            ]);
        }, 3);
    }

    public function submit(Request $request, string $attempt, PsychologicalTestAssessment $assessment): JsonResponse
    {
        $ownedAttempts = $this->ownedAttempts($request);

        $submitted = DB::transaction(function () use ($ownedAttempts, $attempt): PsychologicalTestAttempt {
            $attempt = (clone $ownedAttempts)->lockForUpdate()->findOrFail($attempt);
            $this->ensureSubmissionColumnIsAvailable();

            if ($attempt->submitted_at !== null) {
                return $attempt;
            }

            $submittedAt = now();
            abort_if($submittedAt->greaterThanOrEqualTo($attempt->expiresAt()), 409, 'Waktu pengerjaan tes sudah berakhir.');

            $questions = $attempt->questions();
            // Tolak pengumpulan apabila masih ada soal yang belum memiliki jawaban.
            if (! (clone $questions)->exists() || $questions->whereDoesntHave('answer')->exists()) {
                throw ValidationException::withMessages(['answers' => 'Lengkapi semua jawaban sebelum menyelesaikan tes.']);
            }

            $attempt->submitted_at = $submittedAt;
            $attempt->save();

            return $attempt;
        }, 3);

        // Jalankan penilaian otomatis jika versi skor aktif dan skema kolom hasil tersedia.
        if ($submitted->scoring_version !== null
            && DB::connection()->getSchemaBuilder()->hasColumn('psychological_test_results', 'scoring_version')) {
            try {
                $assessment->assess($submitted);
            } catch (DomainException $exception) {
                logger()->warning('Penilaian tes psikologi ditolak.', [
                    'attempt_id' => $submitted->id,
                    'reason' => $exception->getMessage(),
                ]);
            }
        }

        return $this->submittedResponse($submitted);
    }

    private function ensureSubmissionColumnIsAvailable(): void
    {
        abort_unless(
            DB::connection()->getSchemaBuilder()->hasColumn('psychological_test_attempts', 'submitted_at'),
            503,
            'Finalisasi tes belum tersedia karena skema penyimpanan belum diperbarui. Jawaban yang tersimpan tetap ada.',
        );
    }

    private function submittedResponse(PsychologicalTestAttempt $attempt, int $status = 200): JsonResponse
    {
        return response()->json([
            'message' => 'Jawaban tes sudah dikumpulkan.',
            'redirect_url' => route('jobseeker.psychological.test', ['attempt' => $attempt->id]),
        ], $status)->header('Cache-Control', 'no-store');
    }

    private function ownedAttempts(Request $request): Builder
    {
        $profile = $request->user()->jobseekerProfile;
        abort_if($profile === null, 404);

        return PsychologicalTestAttempt::whereBelongsTo($profile);
    }
}
