<?php

namespace App\Http\Controllers\Government;

use App\Http\Controllers\Controller;
use App\Http\Requests\Government\SavePsychologicalQuestionRequest;
use App\Http\Requests\Government\SavePsychologicalTestRequest;
use App\Http\Requests\Government\UpdatePsychologicalScoringRuleRequest;
use App\Models\PsychologicalQuestion;
use App\Models\PsychologicalTest;
use App\Services\PsychologicalTestConfigurableScoring;
use App\Services\PsychologicalTestManagementService;
use App\Services\PsychologicalTestPolicyService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;

class PsychologicalTestManagementController extends Controller
{
    public function index(PsychologicalTestManagementService $service): Response
    {
        $tests = PsychologicalTest::query()
            ->with(['creator:id,name', 'questions'])
            ->withCount(['questions', 'attempts', 'results'])
            ->orderByDesc('is_active')
            ->orderBy('id')
            ->get();

        $servedPackage = $service->currentServedPackage();
        $activeCount = $tests->where('is_active', true)->count();

        $readinessMap = $tests->mapWithKeys(fn (PsychologicalTest $test): array => [
            $test->id => $service->evaluateReadiness($test, $test->questions),
        ]);

        return response()
            ->view('government.psychological-tests.index', [
                'tests' => $tests,
                'servedPackage' => $servedPackage,
                'activeCount' => $activeCount,
                'readinessMap' => $readinessMap,
                'supportedVersions' => SavePsychologicalTestRequest::SUPPORTED_SCORING_VERSIONS,
            ])
            ->header('Cache-Control', 'no-store, private');
    }

    public function create(): Response
    {
        return response()
            ->view('government.psychological-tests.create', [
                'supportedVersions' => SavePsychologicalTestRequest::SUPPORTED_SCORING_VERSIONS,
                'calculationModes' => PsychologicalTestConfigurableScoring::CALCULATION_MODES,
                'scoringConfig' => PsychologicalTestConfigurableScoring::defaults(),
                'scorePolicies' => PsychologicalTestPolicyService::SCORE_POLICIES,
            ])
            ->header('Cache-Control', 'no-store, private');
    }

    public function store(SavePsychologicalTestRequest $request, PsychologicalTestManagementService $service): RedirectResponse
    {
        $test = $service->createTest($request->validated(), $request->user());

        return redirect()
            ->route('government.psychological-tests.show', ['psychologicalTest' => $test->id])
            ->with('status', 'Paket tes psikologi "'.$test->title.'" berhasil dibuat. Silakan tambahkan soal dan pastikan versi penilaian terpasang.');
    }

    public function show(PsychologicalTest $psychologicalTest, PsychologicalTestManagementService $service): Response
    {
        $psychologicalTest->load(['creator:id,name', 'questions']);
        $psychologicalTest->loadCount(['attempts', 'results']);

        $servedPackage = $service->currentServedPackage();
        $activeCount = PsychologicalTest::query()->where('is_active', true)->count();
        $readiness = $service->evaluateReadiness($psychologicalTest, $psychologicalTest->questions);

        $recentAttempts = $psychologicalTest->attempts()
            ->with([
                'jobseekerProfile.user:id,name,email',
                'result',
            ])
            ->withCount(['questions', 'answers'])
            ->orderByDesc('id')
            ->limit(15)
            ->get();

        $existingCategories = $psychologicalTest->questions
            ->pluck('category')
            ->filter()
            ->unique()
            ->merge(SavePsychologicalQuestionRequest::DEFAULT_CATEGORIES)
            ->unique()
            ->values();

        $nextOrder = ($psychologicalTest->questions->max('question_order') ?? 0) + 1;

        return response()
            ->view('government.psychological-tests.show', [
                'test' => $psychologicalTest,
                'isServedInPbi131' => $servedPackage !== null && $servedPackage->id === $psychologicalTest->id,
                'servedPackage' => $servedPackage,
                'activeCount' => $activeCount,
                'readiness' => $readiness,
                'recentAttempts' => $recentAttempts,
                'supportedVersions' => SavePsychologicalTestRequest::SUPPORTED_SCORING_VERSIONS,
                'calculationModes' => PsychologicalTestConfigurableScoring::CALCULATION_MODES,
                'scoringConfig' => PsychologicalTestConfigurableScoring::normalizeConfig($psychologicalTest->scoring_config),
                'scorePolicies' => PsychologicalTestPolicyService::SCORE_POLICIES,
                'categorySuggestions' => $existingCategories,
                'nextOrder' => $nextOrder,
            ])
            ->header('Cache-Control', 'no-store, private');
    }

    public function edit(PsychologicalTest $psychologicalTest): Response
    {
        return response()
            ->view('government.psychological-tests.edit', [
                'test' => $psychologicalTest,
                'supportedVersions' => SavePsychologicalTestRequest::SUPPORTED_SCORING_VERSIONS,
                'calculationModes' => PsychologicalTestConfigurableScoring::CALCULATION_MODES,
                'scoringConfig' => PsychologicalTestConfigurableScoring::normalizeConfig($psychologicalTest->scoring_config),
                'scorePolicies' => PsychologicalTestPolicyService::SCORE_POLICIES,
            ])
            ->header('Cache-Control', 'no-store, private');
    }

    public function update(
        SavePsychologicalTestRequest $request,
        PsychologicalTest $psychologicalTest,
        PsychologicalTestManagementService $service
    ): RedirectResponse {
        $updated = $service->updateTest($psychologicalTest, $request->validated());

        return redirect()
            ->route('government.psychological-tests.show', ['psychologicalTest' => $updated->id])
            ->with('status', 'Konfigurasi dan aturan penilaian paket "'.$updated->title.'" berhasil diperbarui.');
    }

    public function updateScoringRule(
        UpdatePsychologicalScoringRuleRequest $request,
        PsychologicalTest $psychologicalTest,
        PsychologicalTestManagementService $service
    ): RedirectResponse {
        $updated = $service->updateScoringRule($psychologicalTest, $request->validated());

        return redirect()
            ->route('government.psychological-tests.show', ['psychologicalTest' => $updated->id])
            ->with('status', 'Aturan penilaian paket "'.$updated->title.'" berhasil diperbarui untuk sesi baru.');
    }

    public function toggleActive(PsychologicalTest $psychologicalTest, PsychologicalTestManagementService $service): RedirectResponse
    {
        $updated = $service->toggleActive($psychologicalTest);
        $stateLabel = $updated->is_active ? 'diaktifkan' : 'dinonaktifkan';

        return redirect()
            ->back()
            ->with('status', 'Status paket "'.$updated->title.'" berhasil '.$stateLabel.'.');
    }

    public function setPrimary(PsychologicalTest $psychologicalTest, PsychologicalTestManagementService $service): RedirectResponse
    {
        $updated = $service->setPrimaryActive($psychologicalTest);

        return redirect()
            ->back()
            ->with('status', 'Paket "'.$updated->title.'" kini menjadi satu-satunya paket aktif utama untuk portal pencari kerja.');
    }

    public function destroy(PsychologicalTest $psychologicalTest, PsychologicalTestManagementService $service): RedirectResponse
    {
        try {
            $title = $psychologicalTest->title;
            $service->deleteTest($psychologicalTest);
        } catch (DomainException $exception) {
            return redirect()
                ->route('government.psychological-tests.index')
                ->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('government.psychological-tests.index')
            ->with('status', 'Paket tes psikologi "'.$title.'" berhasil dihapus.');
    }

    public function storeQuestion(
        SavePsychologicalQuestionRequest $request,
        PsychologicalTest $psychologicalTest,
        PsychologicalTestManagementService $service
    ): RedirectResponse {
        $service->addQuestion($psychologicalTest, $request->validated());

        return redirect()
            ->route('government.psychological-tests.show', ['psychologicalTest' => $psychologicalTest->id])
            ->with('status', 'Soal baru berhasil ditambahkan ke paket tes.');
    }

    public function editQuestion(PsychologicalTest $psychologicalTest, PsychologicalQuestion $question): Response
    {
        abort_unless($question->psychological_test_id === $psychologicalTest->id, 404);

        $categorySuggestions = $psychologicalTest->questions()
            ->pluck('category')
            ->filter()
            ->unique()
            ->merge(SavePsychologicalQuestionRequest::DEFAULT_CATEGORIES)
            ->unique()
            ->values();

        return response()
            ->view('government.psychological-tests.edit-question', [
                'test' => $psychologicalTest,
                'question' => $question,
                'categorySuggestions' => $categorySuggestions,
            ])
            ->header('Cache-Control', 'no-store, private');
    }

    public function updateQuestion(
        SavePsychologicalQuestionRequest $request,
        PsychologicalTest $psychologicalTest,
        PsychologicalQuestion $question,
        PsychologicalTestManagementService $service
    ): RedirectResponse {
        abort_unless($question->psychological_test_id === $psychologicalTest->id, 404);

        $service->updateQuestion($psychologicalTest, $question, $request->validated());

        return redirect()
            ->route('government.psychological-tests.show', ['psychologicalTest' => $psychologicalTest->id])
            ->with('status', 'Soal tes psikologi berhasil diperbarui.');
    }

    public function destroyQuestion(
        PsychologicalTest $psychologicalTest,
        PsychologicalQuestion $question,
        PsychologicalTestManagementService $service
    ): RedirectResponse {
        abort_unless($question->psychological_test_id === $psychologicalTest->id, 404);

        $service->deleteQuestion($psychologicalTest, $question);

        return redirect()
            ->route('government.psychological-tests.show', ['psychologicalTest' => $psychologicalTest->id])
            ->with('status', 'Soal berhasil dihapus dari paket tes.');
    }
}
