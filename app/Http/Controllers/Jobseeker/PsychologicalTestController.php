<?php

namespace App\Http\Controllers\Jobseeker;

use App\Http\Controllers\Controller;
use App\Models\PsychologicalTestAttempt;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class PsychologicalTestController extends Controller
{
    public function show(Request $request): View|Response
    {
        $profile = $request->user()->jobseekerProfile;

        if ($request->has('attempt')) {
            $attemptId = $request->query('attempt');
            abort_unless(is_string($attemptId) && ctype_digit($attemptId) && $profile !== null, 404);

            $attempt = PsychologicalTestAttempt::whereBelongsTo($profile)->findOrFail($attemptId);
            $view = $attempt->submitted_at === null ? 'attempt' : 'submitted';

            return response()->view("jobseeker.psychological-test.{$view}", ['attempt' => $attempt])
                ->header('Cache-Control', 'no-store');
        }

        $test = DB::table('psychological_tests')
            ->select('title', 'description', 'duration_minutes')
            ->selectSub(
                fn (Builder $query) => $query->from('psychological_questions')
                    ->selectRaw('count(*)')
                    ->whereColumn('psychological_test_id', 'psychological_tests.id'),
                'question_count',
            )
            ->where('is_active', true)
            ->orderBy('id')
            ->first();

        $latestSubmission = null;

        if ($profile !== null && DB::connection()->getSchemaBuilder()->hasColumn('psychological_test_attempts', 'submitted_at')) {
            $latestSubmission = PsychologicalTestAttempt::whereBelongsTo($profile)
                ->whereNotNull('submitted_at')
                ->orderByDesc('submitted_at')
                ->orderByDesc('id')
                ->first(['id', 'test_title']);
        }

        return view('jobseeker.psychological-test.show', [
            'test' => $test,
            'latestSubmission' => $latestSubmission,
        ]);
    }
}
