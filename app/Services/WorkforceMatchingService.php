<?php

namespace App\Services;

use App\Http\Controllers\Company\CompanyJobController;
use App\Models\JobApplication;
use App\Models\JobPosting;
use App\Models\JobseekerProfile;
use App\Models\JobseekerSkill;
use App\Models\PsychologicalTestResult;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class WorkforceMatchingService
{
    private const EDUCATION_RANKS = [
        'semua jenjang' => 0,
        'sd' => 1,
        'smp' => 2,
        'sma' => 3,
        'smk' => 3,
        'sma/smk' => 3,
        'd1' => 4,
        'd2' => 4,
        'd3' => 5,
        'd4' => 6,
        's1' => 6,
        'd4/s1' => 6,
        's2' => 7,
        's3' => 8,
    ];

    /**
     * Kata kunci domain per bidang industri untuk membantu pencocokan berbasis bidang.
     *
     * @var array<string, list<string>>
     */
    private const CATEGORY_KEYWORDS = [
        'Teknologi Informasi' => [
            'teknologi', 'informasi', 'informatika', 'sistem informasi', 'komputer', 'software', 'web',
            'laravel', 'php', 'mysql', 'javascript', 'python', 'java', 'developer', 'programmer',
            'fullstack', 'backend', 'frontend', 'ui', 'ux', 'figma', 'database', 'security', 'jaringan',
            'network', 'devops', 'data', 'analyst', 'it', 'mobile', 'react', 'vue', 'bootstrap',
        ],
        'Keuangan & Perbankan' => [
            'keuangan', 'perbankan', 'akuntansi', 'accounting', 'pajak', 'audit', 'finance', 'financial',
            'excel', 'pembukuan', 'kasir', 'teller', 'kredit', 'analisis keuangan', 'ekonomi', 'manajemen',
            'sap', 'accurate', 'laporan keuangan',
        ],
        'Manufaktur & Pabrik' => [
            'manufaktur', 'pabrik', 'produksi', 'teknik mesin', 'teknik industri', 'elektro', 'operator',
            'quality control', 'qc', 'qa', 'k3', 'keselamatan kerja', 'autocad', 'maintenance', 'cnc',
            'perawatan mesin', 'otomasi', 'plc',
        ],
        'Logistik & Transportasi' => [
            'logistik', 'transportasi', 'gudang', 'warehouse', 'supply chain', 'inventaris', 'inventory',
            'pengiriman', 'distribusi', 'ekspedisi', 'spreadsheet', 'administrasi', 'operasional', 'armada',
            'forklift', 'pengadaan', 'procurement',
        ],
        'Kesehatan & Farmasi' => [
            'kesehatan', 'farmasi', 'keperawatan', 'perawat', 'apoteker', 'medis', 'klinis', 'laboratorium',
            'rekam medis', 'kebidanan', 'gizi', 'rumah sakit', 'klinik', 'k3',
        ],
        'Pendidikan & Pelatihan' => [
            'pendidikan', 'pelatihan', 'guru', 'pengajar', 'instruktur', 'kurikulum', 'edukasi', 'tutor',
            'pembelajaran', 'komunikasi', 'public speaking', 'psikologi',
        ],
        'Konstruksi & Properti' => [
            'konstruksi', 'properti', 'teknik sipil', 'arsitektur', 'autocad', 'rab', 'proyek', 'site',
            'bangunan', 'surveyor', 'struktur', 'k3 konstruksi',
        ],
        'Pelayanan & Ritel' => [
            'pelayanan', 'ritel', 'retail', 'perhotelan', 'customer service', 'sales', 'penjualan',
            'marketing', 'pemasaran', 'komunikasi', 'kasir', 'hospitality', 'front office', 'store',
        ],
        'Pertanian & Perkebunan' => [
            'pertanian', 'perkebunan', 'agribisnis', 'agroteknologi', 'kehutanan', 'pangan', 'budidaya',
            'peternakan', 'perikanan', 'agraria',
        ],
    ];

    /**
     * Kata umum bahasa Indonesia & Inggris yang diabaikan saat mengekstrak kata kunci persyaratan.
     *
     * @var list<string>
     */
    private const STOPWORDS = [
        'yang', 'dan', 'atau', 'dengan', 'untuk', 'pada', 'dari', 'dalam', 'minimal', 'tahun',
        'pengalaman', 'memiliki', 'mampu', 'dapat', 'serta', 'secara', 'secara', 'harus', 'wajib',
        'adalah', 'sebagai', 'akan', 'lebih', 'baik', 'tinggi', 'kerja', 'bekerja', 'pekerjaan',
        'pelamar', 'kandidat', 'perusahaan', 'posisi', 'bidang', 'jurusan', 'lulusan', 'pendidikan',
        'menguasai', 'memahami', 'menggunakan', 'diutamakan', 'bersedia', 'siap', 'aktif', 'kreatif',
        'komunikatif', 'teliti', 'jujur', 'disiplin', 'bertanggung', 'jawab', 'tugas', 'tanggung',
        'the', 'and', 'for', 'with', 'from', 'that', 'this', 'have', 'able', 'work',
    ];

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    public function normalizeFilters(array $validated): array
    {
        $jobPostingId = filled($validated['job_posting_id'] ?? null) ? (int) $validated['job_posting_id'] : null;

        return [
            'job_posting_id' => $jobPostingId,
            'category' => filled($validated['category'] ?? null) ? trim((string) $validated['category']) : null,
            'education' => filled($validated['education'] ?? null) ? trim((string) $validated['education']) : null,
            'skill' => filled($validated['skill'] ?? null) ? trim((string) $validated['skill']) : null,
            'requirement' => filled($validated['requirement'] ?? null) ? trim((string) $validated['requirement']) : null,
            'location' => filled($validated['location'] ?? null) ? trim((string) $validated['location']) : null,
            'min_score' => array_key_exists('min_score', $validated) && $validated['min_score'] !== null && $validated['min_score'] !== ''
                ? (int) $validated['min_score']
                : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function match(array $filters, int $page = 1, int $perPage = 10): array
    {
        $publishedJobs = JobPosting::query()
            ->with('company:id,company_name,city,province,verification_status')
            ->where('status', 'published')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        $selectedJob = $filters['job_posting_id'] !== null
            ? $publishedJobs->firstWhere('id', $filters['job_posting_id'])
            : null;

        if ($filters['job_posting_id'] !== null && $selectedJob === null) {
            $selectedJob = JobPosting::query()
                ->with('company:id,company_name,city,province,verification_status')
                ->where('status', 'published')
                ->find($filters['job_posting_id']);
        }

        // Kriteria efektif: kombinasi lowongan terpilih + filter eksplisit admin
        $effectiveCategory = $filters['category'] ?? $selectedJob?->category;
        $effectiveEducation = $filters['education'] ?? $selectedJob?->education_requirement;
        $effectiveLocation = $filters['location'] ?? $selectedJob?->location;
        $skillTerms = $this->parseTerms($filters['skill']);
        $requirementTerms = $this->parseTerms($filters['requirement']);
        $jobRequirementKeywords = $selectedJob !== null
            ? $this->extractKeywords($selectedJob->title.' '.$selectedJob->requirements.' '.$selectedJob->description)
            : [];
        $allRequirementKeywords = array_values(array_unique(array_merge($requirementTerms, $jobRequirementKeywords)));

        $hasAnyCriteria = $selectedJob !== null
            || $effectiveCategory !== null
            || $effectiveEducation !== null
            || $skillTerms !== []
            || $requirementTerms !== []
            || $effectiveLocation !== null;

        $effectiveMinScore = $filters['min_score'] ?? ($selectedJob !== null ? 25 : 0);

        $profiles = JobseekerProfile::query()
            ->whereHas('user', fn (Builder $q) => $q->where('role', 'pencari_kerja')->where('is_active', true))
            ->with([
                'user:id,name,email,phone',
                'educations',
                'skills',
                'experiences',
            ])
            ->orderByDesc('nik_verified')
            ->orderByDesc('id')
            ->get();

        $applicationStatuses = $selectedJob !== null
            ? JobApplication::query()
                ->where('job_posting_id', $selectedJob->id)
                ->pluck('status', 'jobseeker_profile_id')
            : collect();

        $latestTestScores = PsychologicalTestResult::query()
            ->with('test:id,recognized_score_policy')
            ->orderByDesc('completed_at')
            ->orderByDesc('id')
            ->get(['id', 'jobseeker_profile_id', 'psychological_test_id', 'total_score', 'completed_at'])
            ->groupBy('jobseeker_profile_id')
            ->map(function (Collection $results) {
                $latestPackageId = $results->first()?->psychological_test_id;
                $packageResults = $results->where('psychological_test_id', $latestPackageId)->values();
                $policy = $packageResults->first()?->test?->recognized_score_policy
                    ?: PsychologicalTestPolicyService::SCORE_POLICY_LATEST;

                return match ($policy) {
                    PsychologicalTestPolicyService::SCORE_POLICY_HIGHEST => $packageResults->sort(function ($a, $b): int {
                        return ($b->total_score <=> $a->total_score) ?: ($b->completed_at <=> $a->completed_at) ?: ($b->id <=> $a->id);
                    })->first(),
                    PsychologicalTestPolicyService::SCORE_POLICY_FIRST => $packageResults->sort(function ($a, $b): int {
                        return ($a->completed_at <=> $b->completed_at) ?: ($a->id <=> $b->id);
                    })->first(),
                    default => $packageResults->first(),
                };
            });

        $evaluated = $profiles
            ->map(function (JobseekerProfile $profile) use (
                $selectedJob,
                $filters,
                $effectiveCategory,
                $effectiveEducation,
                $effectiveLocation,
                $skillTerms,
                $requirementTerms,
                $allRequirementKeywords,
                $publishedJobs,
                $applicationStatuses,
                $latestTestScores,
                $hasAnyCriteria
            ): ?array {
                $evaluation = $this->evaluateCandidate(
                    $profile,
                    $effectiveCategory,
                    $effectiveEducation,
                    $effectiveLocation,
                    $skillTerms,
                    $requirementTerms,
                    $allRequirementKeywords,
                    $hasAnyCriteria
                );

                // Penyaringan ketat untuk filter eksplisit yang dimasukkan admin
                if ($filters['education'] !== null && ! $evaluation['education_matched']) {
                    return null;
                }
                if ($skillTerms !== [] && $evaluation['explicit_skill_matches'] === []) {
                    return null;
                }
                if ($requirementTerms !== [] && $evaluation['explicit_requirement_matches'] === []) {
                    return null;
                }
                if ($filters['location'] !== null && ! $evaluation['location_matched']) {
                    return null;
                }
                if ($filters['category'] !== null && $selectedJob === null && ! $evaluation['category_matched']) {
                    return null;
                }

                $recommendedJobs = $selectedJob === null
                    ? $this->recommendJobsForCandidate($profile, $publishedJobs, $effectiveCategory, $effectiveEducation)
                    : collect();

                $testResult = $latestTestScores->get($profile->id);

                return [
                    'profile' => $profile,
                    'score' => $evaluation['score'],
                    'level' => $this->matchLevel($evaluation['score']),
                    'highest_education' => $evaluation['highest_education'],
                    'education_matched' => $evaluation['education_matched'],
                    'category_matched' => $evaluation['category_matched'],
                    'matched_category_terms' => $evaluation['matched_category_terms'],
                    'matched_skills' => $evaluation['matched_skills'],
                    'matched_requirements' => $evaluation['matched_requirements'],
                    'location_matched' => $evaluation['location_matched'],
                    'application_status' => $applicationStatuses->get($profile->id),
                    'latest_psych_score' => $testResult?->total_score,
                    'recommended_jobs' => $recommendedJobs,
                ];
            })
            ->filter(fn (?array $item): bool => $item !== null && $item['score'] >= $effectiveMinScore)
            ->sortBy([
                ['score', 'desc'],
                fn (array $a, array $b): int => (int) $b['profile']->nik_verified <=> (int) $a['profile']->nik_verified,
                fn (array $a, array $b): int => $a['profile']->id <=> $b['profile']->id,
            ])
            ->values();

        $totalMatched = $evaluated->count();
        $highMatchCount = $evaluated->where('score', '>=', 75)->count();
        $mediumMatchCount = $evaluated->filter(fn (array $row): bool => $row['score'] >= 50 && $row['score'] < 75)->count();
        $avgScore = $totalMatched > 0 ? round((float) $evaluated->avg('score'), 1) : 0.0;

        $page = max(1, $page);
        $paginatedResults = new LengthAwarePaginator(
            $evaluated->forPage($page, $perPage)->values(),
            $totalMatched,
            $perPage,
            $page,
            [
                'path' => request()->url(),
                'query' => request()->query(),
            ]
        );

        // Daftar lowongan industri yang relevan dengan filter bidang/pendidikan/lokasi
        $matchingJobs = $publishedJobs->filter(function (JobPosting $job) use ($filters): bool {
            if ($filters['category'] !== null && mb_strtolower($job->category) !== mb_strtolower($filters['category'])) {
                return false;
            }
            if ($filters['education'] !== null && $filters['education'] !== 'Semua Jenjang'
                && mb_strtolower($job->education_requirement) !== mb_strtolower($filters['education'])) {
                return false;
            }
            if ($filters['location'] !== null
                && ! str_contains(mb_strtolower($job->location), mb_strtolower($filters['location']))) {
                return false;
            }

            return true;
        })->values();

        return [
            'filters' => $filters,
            'effectiveCriteria' => [
                'category' => $effectiveCategory,
                'education' => $effectiveEducation,
                'location' => $effectiveLocation,
                'skill_terms' => $skillTerms,
                'requirement_keywords' => array_slice($allRequirementKeywords, 0, 12),
                'min_score' => $effectiveMinScore,
            ],
            'selectedJob' => $selectedJob,
            'publishedJobs' => $publishedJobs,
            'matchingJobs' => $matchingJobs,
            'results' => $paginatedResults,
            'summary' => [
                'total_candidates_evaluated' => $profiles->count(),
                'total_matched' => $totalMatched,
                'high_match' => $highMatchCount,
                'medium_match' => $mediumMatchCount,
                'avg_score' => $avgScore,
                'published_jobs_count' => $publishedJobs->count(),
            ],
            'options' => $this->filterOptions($publishedJobs),
        ];
    }

    /**
     * @param  list<string>  $skillTerms
     * @param  list<string>  $requirementTerms
     * @param  list<string>  $allRequirementKeywords
     * @return array<string, mixed>
     */
    private function evaluateCandidate(
        JobseekerProfile $profile,
        ?string $category,
        ?string $requiredEducation,
        ?string $location,
        array $skillTerms,
        array $requirementTerms,
        array $allRequirementKeywords,
        bool $hasAnyCriteria
    ): array {
        $skillTexts = $profile->skills->map(fn ($s) => trim((string) $s->skill_name))->filter()->values()->all();
        $educationCorpus = $profile->educations
            ->map(fn ($e) => trim($e->degree.' '.$e->major.' '.$e->institution_name))
            ->implode(' ');
        $experienceCorpus = $profile->experiences
            ->map(fn ($x) => trim($x->position.' '.$x->company_name.' '.($x->description ?? '')))
            ->implode(' ');
        $fullCorpus = mb_strtolower(trim(
            implode(' ', $skillTexts).' '.$educationCorpus.' '.$experienceCorpus.' '.($profile->bio ?? '')
        ));

        // 1. Pendidikan (bobot 25)
        $highestEdu = $this->highestEducation($profile);
        $highestRank = $highestEdu !== null ? $this->educationRank($highestEdu->degree) : 0;
        $requiredRank = $requiredEducation !== null ? $this->educationRank($requiredEducation) : 0;

        if ($requiredEducation === null || $requiredRank === 0) {
            $educationMatched = true;
            $educationScore = $highestEdu !== null ? 25 : 12;
        } elseif ($highestEdu !== null && $highestRank >= $requiredRank) {
            $educationMatched = true;
            $educationScore = 25;
        } elseif ($highestEdu !== null && $highestRank === $requiredRank - 1) {
            $educationMatched = false;
            $educationScore = 10;
        } else {
            $educationMatched = false;
            $educationScore = 0;
        }

        // 2. Bidang / Kategori (bobot 20)
        $matchedCategoryTerms = [];
        if ($category === null) {
            $categoryMatched = true;
            $categoryScore = ($experienceCorpus !== '' || $educationCorpus !== '') ? 20 : 10;
        } else {
            $domainTerms = self::CATEGORY_KEYWORDS[$category] ?? $this->extractKeywords($category);
            foreach ($domainTerms as $term) {
                if (str_contains($fullCorpus, mb_strtolower($term))) {
                    $matchedCategoryTerms[] = $term;
                }
            }
            $matchedCategoryTerms = array_values(array_unique($matchedCategoryTerms));
            $categoryMatched = count($matchedCategoryTerms) > 0;
            $categoryScore = match (true) {
                count($matchedCategoryTerms) >= 3 => 20,
                count($matchedCategoryTerms) === 2 => 16,
                count($matchedCategoryTerms) === 1 => 11,
                default => 0,
            };
        }

        // 3. Kompetensi (bobot 35)
        $explicitSkillMatches = [];
        $matchedSkills = [];
        $competencyKeywords = array_values(array_unique(array_merge($skillTerms, $allRequirementKeywords)));

        foreach ($skillTerms as $term) {
            $needle = mb_strtolower($term);
            foreach ($profile->skills as $skill) {
                if (str_contains(mb_strtolower($skill->skill_name), $needle)) {
                    $explicitSkillMatches[] = $skill->skill_name;
                    break;
                }
            }
            if (! in_array($term, $explicitSkillMatches, true) && str_contains($fullCorpus, $needle)) {
                $explicitSkillMatches[] = $term;
            }
        }
        $explicitSkillMatches = array_values(array_unique($explicitSkillMatches));

        if ($competencyKeywords !== []) {
            foreach ($profile->skills as $skill) {
                $skillLower = mb_strtolower($skill->skill_name);
                foreach ($competencyKeywords as $kw) {
                    $kwLower = mb_strtolower($kw);
                    if (str_contains($skillLower, $kwLower) || str_contains($kwLower, $skillLower)) {
                        $matchedSkills[] = [
                            'name' => $skill->skill_name,
                            'proficiency' => $skill->proficiency_level,
                        ];
                        break;
                    }
                }
            }
        }

        if ($skillTerms !== []) {
            $ratio = count($explicitSkillMatches) / count($skillTerms);
            $competencyScore = (int) round(min(1, $ratio) * 35);
        } elseif ($allRequirementKeywords !== []) {
            $skillHitCount = count($matchedSkills);
            $proficiencyBonus = collect($matchedSkills)
                ->filter(fn (array $s): bool => in_array($s['proficiency'], ['Mahir', 'Ahli'], true))
                ->count() > 0 ? 5 : 0;
            $competencyScore = match (true) {
                $skillHitCount >= 3 => 35,
                $skillHitCount === 2 => min(35, 26 + $proficiencyBonus),
                $skillHitCount === 1 => min(35, 17 + $proficiencyBonus),
                default => 0,
            };
        } else {
            $competencyScore = $profile->skills->isNotEmpty() ? min(35, 15 + $profile->skills->count() * 7) : 0;
        }

        // 4. Persyaratan & Lokasi (bobot 20: 14 persyaratan + 6 lokasi)
        $explicitRequirementMatches = [];
        foreach ($requirementTerms as $term) {
            if (str_contains($fullCorpus, mb_strtolower($term))) {
                $explicitRequirementMatches[] = $term;
            }
        }
        $explicitRequirementMatches = array_values(array_unique($explicitRequirementMatches));

        $matchedRequirements = [];
        foreach ($allRequirementKeywords as $kw) {
            if (str_contains($fullCorpus, mb_strtolower($kw))) {
                $matchedRequirements[] = $kw;
            }
        }
        $matchedRequirements = array_values(array_unique($matchedRequirements));

        if ($allRequirementKeywords === []) {
            $requirementScore = 14;
        } else {
            $targetCount = max(1, min(4, count($allRequirementKeywords)));
            $requirementScore = (int) round(min(1, count($matchedRequirements) / $targetCount) * 14);
        }

        $locationMatched = false;
        if ($location === null) {
            $locationMatched = true;
            $locationScore = filled($profile->city) || filled($profile->province) ? 6 : 3;
        } else {
            $locNeedle = mb_strtolower($location);
            $cityLower = mb_strtolower((string) $profile->city);
            $provinceLower = mb_strtolower((string) $profile->province);
            if (($cityLower !== '' && (str_contains($cityLower, $locNeedle) || str_contains($locNeedle, $cityLower)))
                || ($provinceLower !== '' && (str_contains($provinceLower, $locNeedle) || str_contains($locNeedle, $provinceLower)))) {
                $locationMatched = true;
                $locationScore = 6;
            } else {
                $locationScore = 0;
            }
        }

        if (! $hasAnyCriteria) {
            $totalScore = min(100, $educationScore + $categoryScore + $competencyScore + $requirementScore + $locationScore);
        } else {
            $totalScore = min(100, max(0, $educationScore + $categoryScore + $competencyScore + $requirementScore + $locationScore));
        }

        return [
            'score' => $totalScore,
            'highest_education' => $highestEdu,
            'education_matched' => $educationMatched,
            'category_matched' => $categoryMatched,
            'matched_category_terms' => array_slice($matchedCategoryTerms, 0, 5),
            'matched_skills' => $matchedSkills,
            'explicit_skill_matches' => $explicitSkillMatches,
            'matched_requirements' => array_slice($matchedRequirements, 0, 6),
            'explicit_requirement_matches' => $explicitRequirementMatches,
            'location_matched' => $locationMatched,
        ];
    }

    /**
     * @param  Collection<int, JobPosting>  $publishedJobs
     * @return Collection<int, array{job: JobPosting, score: int}>
     */
    private function recommendJobsForCandidate(
        JobseekerProfile $profile,
        Collection $publishedJobs,
        ?string $categoryFilter,
        ?string $educationFilter
    ): Collection {
        return $publishedJobs
            ->filter(function (JobPosting $job) use ($categoryFilter, $educationFilter): bool {
                if ($categoryFilter !== null && mb_strtolower($job->category) !== mb_strtolower($categoryFilter)) {
                    return false;
                }
                if ($educationFilter !== null && $educationFilter !== 'Semua Jenjang'
                    && mb_strtolower($job->education_requirement) !== mb_strtolower($educationFilter)) {
                    return false;
                }

                return true;
            })
            ->map(function (JobPosting $job) use ($profile): array {
                $keywords = $this->extractKeywords($job->title.' '.$job->requirements.' '.$job->description);
                $eval = $this->evaluateCandidate(
                    $profile,
                    $job->category,
                    $job->education_requirement,
                    $job->location,
                    [],
                    [],
                    $keywords,
                    true
                );

                return ['job' => $job, 'score' => $eval['score']];
            })
            ->filter(fn (array $row): bool => $row['score'] >= 40)
            ->sortByDesc('score')
            ->take(2)
            ->values();
    }

    private function highestEducation(JobseekerProfile $profile): ?object
    {
        return $profile->educations
            ->sortByDesc(fn ($edu): int => $this->educationRank((string) $edu->degree))
            ->first();
    }

    private function educationRank(string $degree): int
    {
        $normalized = mb_strtolower(trim($degree));
        if (isset(self::EDUCATION_RANKS[$normalized])) {
            return self::EDUCATION_RANKS[$normalized];
        }

        foreach (['s3' => 8, 's2' => 7, 's1' => 6, 'd4' => 6, 'd3' => 5, 'd2' => 4, 'd1' => 4, 'smk' => 3, 'sma' => 3, 'smp' => 2, 'sd' => 1] as $needle => $rank) {
            if (str_contains($normalized, $needle)) {
                return $rank;
            }
        }

        return 0;
    }

    /**
     * @return list<string>
     */
    private function parseTerms(?string $input): array
    {
        if ($input === null || trim($input) === '') {
            return [];
        }

        return collect(preg_split('/[,;]+/', $input) ?: [])
            ->map(fn (string $part): string => trim($part))
            ->filter(fn (string $part): bool => $part !== '')
            ->unique(fn (string $part): string => mb_strtolower($part))
            ->values()
            ->all();
    }

    /**
     * @return list<string>
     */
    private function extractKeywords(string $text): array
    {
        $cleaned = preg_replace('/[^a-zA-Z0-9\+\#\s\/\-]/u', ' ', mb_strtolower($text)) ?? '';
        $tokens = preg_split('/[\s\/\-]+/', $cleaned) ?: [];

        return collect($tokens)
            ->map(fn (string $token): string => trim($token))
            ->filter(fn (string $token): bool => mb_strlen($token) >= 2 && ! is_numeric($token) && ! in_array($token, self::STOPWORDS, true))
            ->unique()
            ->take(25)
            ->values()
            ->all();
    }

    /**
     * @return array{label: string, badge: string}
     */
    private function matchLevel(int $score): array
    {
        return match (true) {
            $score >= 75 => ['label' => 'Sangat Sesuai', 'badge' => 'bg-success'],
            $score >= 50 => ['label' => 'Cukup Sesuai', 'badge' => 'bg-primary'],
            $score >= 25 => ['label' => 'Potensial', 'badge' => 'bg-warning text-dark'],
            default => ['label' => 'Rendah', 'badge' => 'bg-secondary'],
        };
    }

    /**
     * @param  Collection<int, JobPosting>  $publishedJobs
     * @return array<string, mixed>
     */
    private function filterOptions(Collection $publishedJobs): array
    {
        $jobCategories = $publishedJobs->pluck('category')->filter()->unique()->values();
        $categories = collect(array_keys(CompanyJobController::CATEGORIES))
            ->merge($jobCategories)
            ->unique()
            ->sort()
            ->values();

        $skills = JobseekerSkill::query()
            ->whereNotNull('skill_name')
            ->where('skill_name', '!=', '')
            ->distinct()
            ->orderBy('skill_name')
            ->pluck('skill_name');

        return [
            'categories' => $categories,
            'educations' => CompanyJobController::EDUCATIONS,
            'skills' => $skills,
            'min_scores' => [
                0 => 'Semua (≥ 0%)',
                25 => 'Potensial (≥ 25%)',
                50 => 'Cukup Sesuai (≥ 50%)',
                75 => 'Sangat Sesuai (≥ 75%)',
            ],
        ];
    }
}
