<?php

namespace App\Http\Controllers\Jobseeker;

use App\Http\Controllers\Controller;
use App\Models\PsychologicalTestAttempt;
use App\Services\PsychologicalTestConfigurableScoring;
use App\Services\PsychologicalTestPolicyService;
use App\Services\PsychologicalTestPracticeScoring;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Schema;

class PsychologicalTestResultController extends Controller
{
    public function show(Request $request): Response
    {
        $profile = $request->user()->jobseekerProfile;
        $submissions = null;
        $recognizedAttemptIds = [];

        if ($profile !== null && Schema::hasColumn('psychological_test_attempts', 'submitted_at')) {
            // Ambil riwayat sesi tes milik akun ini yang sudah resmi dikumpulkan.
            $history = PsychologicalTestAttempt::whereBelongsTo($profile)
                ->whereNotNull('submitted_at')
                ->select('id', 'test_title', 'submitted_at');

            if (Schema::hasColumn('psychological_test_results', 'psychological_test_attempt_id')) {
                // Tandai apakah data hasil penilaian sudah tersedia untuk tiap sesi.
                $history->withExists([
                    'result as assessment_available' => fn (Builder $result) => $result
                        ->whereColumn('psychological_test_results.jobseeker_profile_id', 'psychological_test_attempts.jobseeker_profile_id')
                        ->whereColumn('psychological_test_results.psychological_test_id', 'psychological_test_attempts.psychological_test_id'),
                ]);

                if (Schema::hasColumn('psychological_test_results', 'scoring_version')
                    && Schema::hasColumn('psychological_test_attempts', 'scoring_version')) {
                    // Muat rincian skor hanya untuk versi penilaian yang didukung aplikasi.
                    $supportedVersions = [
                        PsychologicalTestPracticeScoring::VERSION,
                        PsychologicalTestConfigurableScoring::VERSION,
                    ];
                    $resultColumns = ['psychological_test_attempt_id', 'psychological_test_id', 'total_score', 'category_scores', 'scoring_version', 'passed_standard', 'assessment_summary'];
                    if (Schema::hasColumn('psychological_test_results', 'scoring_snapshot')) {
                        $resultColumns[] = 'scoring_snapshot';
                    }
                    $withRelations = [
                        'result' => fn (HasOne $result) => $result
                            ->where('jobseeker_profile_id', $profile->id)
                            ->whereIn('scoring_version', $supportedVersions)
                            ->select($resultColumns),
                    ];
                    if (Schema::hasColumn('psychological_tests', 'recognized_score_policy')) {
                        $withRelations['test'] = fn ($test) => $test->select('id', 'recognized_score_policy');
                        $recognizedAttemptIds = (new PsychologicalTestPolicyService)->recognizedAttemptIdsByTest($profile);
                    }
                    $history->addSelect('psychological_test_id', 'scoring_version')->with($withRelations);
                }
            }

            // Urutkan riwayat dari pengumpulan terbaru dengan paginasi 10 data per halaman.
            $submissions = $history->orderByDesc('submitted_at')->orderByDesc('id')->paginate(10);
        }

        return response()->view('jobseeker.psychological-test.result', [
            'submissions' => $submissions,
            'recognizedAttemptIds' => $recognizedAttemptIds,
        ])->header('Cache-Control', 'no-store');
    }
}
