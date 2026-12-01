<?php

namespace App\Services;

use App\Http\Requests\Government\WorkforceStatisticsRequest;
use App\Models\JobseekerEducation;
use App\Models\JobseekerProfile;
use App\Models\JobseekerSkill;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class WorkforceStatisticsService
{
    /**
     * Normalisasi parameter filter yang diterima dari request.
     *
     * @param  array<string, mixed>  $validated
     * @return array<string, string|null>
     */
    public function normalizeFilters(array $validated): array
    {
        $period = (string) ($validated['period'] ?? 'all');
        if (! array_key_exists($period, WorkforceStatisticsRequest::PERIOD_OPTIONS)) {
            $period = 'all';
        }

        $startDate = filled($validated['start_date'] ?? null) ? trim((string) $validated['start_date']) : null;
        $endDate = filled($validated['end_date'] ?? null) ? trim((string) $validated['end_date']) : null;

        if (($startDate !== null || $endDate !== null) && $period === 'all') {
            $period = 'custom';
        }

        $categoryType = (string) ($validated['category_type'] ?? 'all');
        if (! array_key_exists($categoryType, WorkforceStatisticsRequest::CATEGORY_TYPE_OPTIONS)) {
            $categoryType = 'all';
        }

        return [
            'period' => $period,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'category_type' => $categoryType,
            'province' => filled($validated['province'] ?? null) ? trim((string) $validated['province']) : null,
            'degree' => filled($validated['degree'] ?? null) ? trim((string) $validated['degree']) : null,
            'skill' => filled($validated['skill'] ?? null) ? trim((string) $validated['skill']) : null,
            'proficiency' => filled($validated['proficiency'] ?? null) ? trim((string) $validated['proficiency']) : null,
            'nik_status' => filled($validated['nik_status'] ?? null) ? trim((string) $validated['nik_status']) : null,
        ];
    }

    /**
     * Mengumpulkan seluruh statistik pencari kerja menurut lokasi, pendidikan, dan kompetensi.
     *
     * @param  array<string, string|null>  $filters
     * @return array<string, mixed>
     */
    public function buildDashboard(array $filters): array
    {
        [$periodStart, $periodEnd, $periodLabel] = $this->resolvePeriodRange($filters);

        $baseQuery = $this->filteredProfilesQuery($filters, $periodStart, $periodEnd);
        $profileIds = (clone $baseQuery)->pluck('jobseeker_profiles.id');
        $totalJobseekers = $profileIds->count();

        $summary = $this->buildSummary($baseQuery, $profileIds, $totalJobseekers);
        $locationStats = $this->buildLocationStatistics($profileIds, $totalJobseekers);
        $educationStats = $this->buildEducationStatistics($profileIds, $totalJobseekers);
        $skillStats = $this->buildSkillStatistics($profileIds, $totalJobseekers);
        $jobseekers = $this->paginateJobseekers($baseQuery);

        return [
            'filters' => $filters,
            'periodLabel' => $periodLabel,
            'summary' => $summary,
            'locationStats' => $locationStats,
            'educationStats' => $educationStats,
            'skillStats' => $skillStats,
            'jobseekers' => $jobseekers,
            'options' => $this->filterOptions(),
        ];
    }

    /**
     * @param  array<string, string|null>  $filters
     * @return array{0: Carbon|null, 1: Carbon|null, 2: string}
     */
    private function resolvePeriodRange(array $filters): array
    {
        return match ($filters['period']) {
            '7_days' => [
                now()->subDays(6)->startOfDay(),
                now()->endOfDay(),
                '7 Hari Terakhir ('.now()->subDays(6)->format('d M Y').' – '.now()->format('d M Y').')',
            ],
            '30_days' => [
                now()->subDays(29)->startOfDay(),
                now()->endOfDay(),
                '30 Hari Terakhir ('.now()->subDays(29)->format('d M Y').' – '.now()->format('d M Y').')',
            ],
            '90_days' => [
                now()->subDays(89)->startOfDay(),
                now()->endOfDay(),
                '90 Hari Terakhir ('.now()->subDays(89)->format('d M Y').' – '.now()->format('d M Y').')',
            ],
            'this_year' => [
                now()->startOfYear(),
                now()->endOfDay(),
                'Tahun '.now()->format('Y'),
            ],
            'custom' => $this->resolveCustomRange($filters['start_date'], $filters['end_date']),
            default => [null, null, 'Semua Periode'],
        };
    }

    /**
     * @return array{0: Carbon|null, 1: Carbon|null, 2: string}
     */
    private function resolveCustomRange(?string $startDate, ?string $endDate): array
    {
        $start = $startDate !== null ? Carbon::createFromFormat('Y-m-d', $startDate)->startOfDay() : null;
        $end = $endDate !== null ? Carbon::createFromFormat('Y-m-d', $endDate)->endOfDay() : null;

        if ($start !== null && $end !== null) {
            $label = $start->format('d M Y').' – '.$end->format('d M Y');
        } elseif ($start !== null) {
            $label = 'Mulai '.$start->format('d M Y');
        } elseif ($end !== null) {
            $label = 'Sampai '.$end->format('d M Y');
        } else {
            $label = 'Rentang Kustom (Semua Tanggal)';
        }

        return [$start, $end, $label];
    }

    /**
     * @param  array<string, string|null>  $filters
     */
    private function filteredProfilesQuery(array $filters, ?Carbon $periodStart, ?Carbon $periodEnd): Builder
    {
        $query = JobseekerProfile::query()
            ->whereHas('user', fn (Builder $q) => $q->where('role', 'pencari_kerja'));

        if ($periodStart !== null) {
            $query->where('jobseeker_profiles.created_at', '>=', $periodStart);
        }

        if ($periodEnd !== null) {
            $query->where('jobseeker_profiles.created_at', '<=', $periodEnd);
        }

        if ($filters['province'] !== null) {
            $query->where('province', $filters['province']);
        }

        if ($filters['degree'] !== null) {
            $degree = $filters['degree'];
            $query->whereHas('educations', fn (Builder $q) => $q->where('degree', $degree));
        }

        if ($filters['skill'] !== null) {
            $escaped = $this->escapeLike($filters['skill']);
            $query->whereHas('skills', fn (Builder $q) => $q->where('skill_name', 'like', '%'.$escaped.'%'));
        }

        if ($filters['proficiency'] !== null) {
            $proficiency = $filters['proficiency'];
            $query->whereHas('skills', fn (Builder $q) => $q->where('proficiency_level', $proficiency));
        }

        if ($filters['nik_status'] === 'verified') {
            $query->where('nik_verified', true);
        } elseif ($filters['nik_status'] === 'unverified') {
            $query->where('nik_verified', false);
        }

        return $query;
    }

    /**
     * @param  Collection<int, int>  $profileIds
     * @return array<string, int|float|null>
     */
    private function buildSummary(Builder $baseQuery, Collection $profileIds, int $totalJobseekers): array
    {
        if ($totalJobseekers === 0) {
            return [
                'total_jobseekers' => 0,
                'verified_nik' => 0,
                'verified_nik_pct' => 0.0,
                'with_education' => 0,
                'with_education_pct' => 0.0,
                'with_skill' => 0,
                'with_skill_pct' => 0.0,
                'with_experience' => 0,
                'with_experience_pct' => 0.0,
                'provinces_covered' => 0,
                'avg_expected_salary' => null,
            ];
        }

        $verifiedNik = (clone $baseQuery)->where('nik_verified', true)->count();
        $withEducation = DB::table('jobseeker_educations')
            ->whereIn('jobseeker_profile_id', $profileIds)
            ->distinct('jobseeker_profile_id')
            ->count('jobseeker_profile_id');
        $withSkill = DB::table('jobseeker_skills')
            ->whereIn('jobseeker_profile_id', $profileIds)
            ->distinct('jobseeker_profile_id')
            ->count('jobseeker_profile_id');
        $withExperience = DB::table('jobseeker_experiences')
            ->whereIn('jobseeker_profile_id', $profileIds)
            ->distinct('jobseeker_profile_id')
            ->count('jobseeker_profile_id');
        $provincesCovered = (clone $baseQuery)
            ->whereNotNull('province')
            ->where('province', '!=', '')
            ->distinct('province')
            ->count('province');
        $avgSalary = (clone $baseQuery)->whereNotNull('expected_salary')->avg('expected_salary');

        return [
            'total_jobseekers' => $totalJobseekers,
            'verified_nik' => $verifiedNik,
            'verified_nik_pct' => round(($verifiedNik / $totalJobseekers) * 100, 1),
            'with_education' => $withEducation,
            'with_education_pct' => round(($withEducation / $totalJobseekers) * 100, 1),
            'with_skill' => $withSkill,
            'with_skill_pct' => round(($withSkill / $totalJobseekers) * 100, 1),
            'with_experience' => $withExperience,
            'with_experience_pct' => round(($withExperience / $totalJobseekers) * 100, 1),
            'provinces_covered' => $provincesCovered,
            'avg_expected_salary' => $avgSalary !== null ? round((float) $avgSalary) : null,
        ];
    }

    /**
     * @param  Collection<int, int>  $profileIds
     * @return array{by_province: Collection<int, array<string, mixed>>, by_city: Collection<int, array<string, mixed>>}
     */
    private function buildLocationStatistics(Collection $profileIds, int $totalJobseekers): array
    {
        if ($totalJobseekers === 0) {
            return ['by_province' => collect(), 'by_city' => collect()];
        }

        $byProvince = DB::table('jobseeker_profiles')
            ->whereIn('id', $profileIds)
            ->selectRaw("COALESCE(NULLIF(TRIM(province), ''), 'Belum Diisi') as label")
            ->selectRaw('COUNT(*) as total')
            ->selectRaw('SUM(CASE WHEN nik_verified = 1 THEN 1 ELSE 0 END) as verified_count')
            ->groupByRaw("COALESCE(NULLIF(TRIM(province), ''), 'Belum Diisi')")
            ->orderByDesc('total')
            ->orderBy('label')
            ->get()
            ->map(fn (object $row): array => [
                'label' => $row->label,
                'total' => (int) $row->total,
                'verified_count' => (int) $row->verified_count,
                'percentage' => round(((int) $row->total / $totalJobseekers) * 100, 1),
                'is_filterable' => $row->label !== 'Belum Diisi',
            ]);

        $byCity = DB::table('jobseeker_profiles')
            ->whereIn('id', $profileIds)
            ->selectRaw("COALESCE(NULLIF(TRIM(city), ''), 'Belum Diisi') as city_label")
            ->selectRaw("COALESCE(NULLIF(TRIM(province), ''), 'Belum Diisi') as province_label")
            ->selectRaw('COUNT(*) as total')
            ->groupByRaw("COALESCE(NULLIF(TRIM(city), ''), 'Belum Diisi'), COALESCE(NULLIF(TRIM(province), ''), 'Belum Diisi')")
            ->orderByDesc('total')
            ->orderBy('city_label')
            ->limit(10)
            ->get()
            ->map(fn (object $row): array => [
                'city' => $row->city_label,
                'province' => $row->province_label,
                'total' => (int) $row->total,
                'percentage' => round(((int) $row->total / $totalJobseekers) * 100, 1),
            ]);

        return [
            'by_province' => $byProvince,
            'by_city' => $byCity,
        ];
    }

    /**
     * @param  Collection<int, int>  $profileIds
     * @return array{by_degree: Collection<int, array<string, mixed>>, by_major: Collection<int, array<string, mixed>>, without_education: int}
     */
    private function buildEducationStatistics(Collection $profileIds, int $totalJobseekers): array
    {
        if ($totalJobseekers === 0) {
            return ['by_degree' => collect(), 'by_major' => collect(), 'without_education' => 0];
        }

        $byDegree = DB::table('jobseeker_educations')
            ->whereIn('jobseeker_profile_id', $profileIds)
            ->selectRaw("COALESCE(NULLIF(TRIM(degree), ''), 'Lainnya') as label")
            ->selectRaw('COUNT(DISTINCT jobseeker_profile_id) as total')
            ->groupByRaw("COALESCE(NULLIF(TRIM(degree), ''), 'Lainnya')")
            ->orderByDesc('total')
            ->orderBy('label')
            ->get()
            ->map(fn (object $row): array => [
                'label' => $row->label,
                'total' => (int) $row->total,
                'percentage' => round(((int) $row->total / $totalJobseekers) * 100, 1),
            ]);

        $byMajor = DB::table('jobseeker_educations')
            ->whereIn('jobseeker_profile_id', $profileIds)
            ->whereNotNull('major')
            ->whereRaw("TRIM(major) != ''")
            ->selectRaw('TRIM(major) as label')
            ->selectRaw('COUNT(DISTINCT jobseeker_profile_id) as total')
            ->groupByRaw('TRIM(major)')
            ->orderByDesc('total')
            ->orderBy('label')
            ->limit(10)
            ->get()
            ->map(fn (object $row): array => [
                'label' => $row->label,
                'total' => (int) $row->total,
                'percentage' => round(((int) $row->total / $totalJobseekers) * 100, 1),
            ]);

        $withEducation = DB::table('jobseeker_educations')
            ->whereIn('jobseeker_profile_id', $profileIds)
            ->distinct('jobseeker_profile_id')
            ->count('jobseeker_profile_id');

        return [
            'by_degree' => $byDegree,
            'by_major' => $byMajor,
            'without_education' => max(0, $totalJobseekers - $withEducation),
        ];
    }

    /**
     * @param  Collection<int, int>  $profileIds
     * @return array{by_skill: Collection<int, array<string, mixed>>, by_proficiency: Collection<int, array<string, mixed>>, total_skill_entries: int}
     */
    private function buildSkillStatistics(Collection $profileIds, int $totalJobseekers): array
    {
        if ($totalJobseekers === 0) {
            return ['by_skill' => collect(), 'by_proficiency' => collect(), 'total_skill_entries' => 0];
        }

        $totalSkillEntries = DB::table('jobseeker_skills')
            ->whereIn('jobseeker_profile_id', $profileIds)
            ->count();

        $bySkill = DB::table('jobseeker_skills')
            ->whereIn('jobseeker_profile_id', $profileIds)
            ->whereNotNull('skill_name')
            ->whereRaw("TRIM(skill_name) != ''")
            ->selectRaw('TRIM(skill_name) as label')
            ->selectRaw('COUNT(DISTINCT jobseeker_profile_id) as total')
            ->groupByRaw('TRIM(skill_name)')
            ->orderByDesc('total')
            ->orderBy('label')
            ->limit(15)
            ->get()
            ->map(fn (object $row): array => [
                'label' => $row->label,
                'total' => (int) $row->total,
                'percentage' => round(((int) $row->total / $totalJobseekers) * 100, 1),
            ]);

        $proficiencyCounts = DB::table('jobseeker_skills')
            ->whereIn('jobseeker_profile_id', $profileIds)
            ->selectRaw("COALESCE(NULLIF(TRIM(proficiency_level), ''), 'Menengah') as label")
            ->selectRaw('COUNT(*) as entries')
            ->selectRaw('COUNT(DISTINCT jobseeker_profile_id) as jobseekers')
            ->groupByRaw("COALESCE(NULLIF(TRIM(proficiency_level), ''), 'Menengah')")
            ->get()
            ->keyBy('label');

        $byProficiency = collect(WorkforceStatisticsRequest::PROFICIENCY_OPTIONS)
            ->map(function (string $level) use ($proficiencyCounts, $totalSkillEntries): array {
                $row = $proficiencyCounts->get($level);
                $entries = $row !== null ? (int) $row->entries : 0;

                return [
                    'label' => $level,
                    'entries' => $entries,
                    'jobseekers' => $row !== null ? (int) $row->jobseekers : 0,
                    'percentage' => $totalSkillEntries > 0 ? round(($entries / $totalSkillEntries) * 100, 1) : 0.0,
                ];
            });

        return [
            'by_skill' => $bySkill,
            'by_proficiency' => $byProficiency,
            'total_skill_entries' => $totalSkillEntries,
        ];
    }

    private function paginateJobseekers(Builder $baseQuery): LengthAwarePaginator
    {
        return (clone $baseQuery)
            ->with(['user:id,name,email,phone', 'educations', 'skills'])
            ->orderByDesc('jobseeker_profiles.created_at')
            ->orderByDesc('jobseeker_profiles.id')
            ->paginate(10);
    }

    /**
     * @return array<string, mixed>
     */
    private function filterOptions(): array
    {
        $provinces = JobseekerProfile::query()
            ->whereHas('user', fn (Builder $q) => $q->where('role', 'pencari_kerja'))
            ->whereNotNull('province')
            ->where('province', '!=', '')
            ->distinct()
            ->orderBy('province')
            ->pluck('province');

        $degrees = JobseekerEducation::query()
            ->whereNotNull('degree')
            ->where('degree', '!=', '')
            ->distinct()
            ->orderBy('degree')
            ->pluck('degree');

        $skills = JobseekerSkill::query()
            ->whereNotNull('skill_name')
            ->where('skill_name', '!=', '')
            ->distinct()
            ->orderBy('skill_name')
            ->pluck('skill_name');

        return [
            'periods' => WorkforceStatisticsRequest::PERIOD_OPTIONS,
            'category_types' => WorkforceStatisticsRequest::CATEGORY_TYPE_OPTIONS,
            'proficiencies' => WorkforceStatisticsRequest::PROFICIENCY_OPTIONS,
            'provinces' => $provinces,
            'degrees' => $degrees,
            'skills' => $skills,
        ];
    }

    private function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }
}
