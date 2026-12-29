<?php

namespace App\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class SalaryComplianceMonitoringQuery
{
    private const MAX_CANDIDATES = 5000;

    public function __construct(
        private MinimumWageResolver $resolver,
        private SalaryComplianceLocationProvider $locations,
        private SalaryComplianceEvaluator $evaluator,
    ) {}

    public function paginate(array $grant, array $filters, ?array $approvedContext = null): LengthAwarePaginator
    {
        return DB::transaction(function () use ($grant, $filters, $approvedContext) {
            abort_unless(DB::getSchemaBuilder()->hasTable('minimum_wage_benchmarks'), 503);

            $source = $this->source($grant['company_ids'], $filters);
            $page = DB::query()->fromSub($this->groups(clone $source), 'worker_periods')
                ->orderByDesc('period_year')->orderByDesc('period_month')
                ->orderBy('company_name')->orderBy('company_profile_id')->orderBy('hired_worker_id')
                ->paginate((int) ($filters['per_page'] ?? 15), ['*'], 'page', (int) ($filters['page'] ?? 1));

            $groups = $page->getCollection()->keyBy($this->key(...))->all();
            $expected = min($page->perPage(), max(0, $page->total() - ($page->currentPage() - 1) * $page->perPage()));
            abort_unless(count($groups) === $expected, 503);
            if ($groups === []) {
                return $page;
            }

            $amounts = $this->reports($source, $groups);
            $type = $grant['wage_type'];
            [$lookups, $candidates] = $this->benchmarksForPage($groups, $type);

            return $page->through(function (object $group) use ($amounts, $lookups, $candidates, $type, $grant, $approvedContext): array {
                $key = $this->key($group);
                [$amount, $reportReason] = $amounts[$key];
                [$location, $lookup] = $lookups[$key];
                $region = $lookup['key'] ?? null;
                $month = (int) $group->period_month;
                $year = (int) $group->period_year;
                $standard = $this->resolver->resolve($location, $month, $year,
                    $type, $region === null ? [] : $candidates->get($region, []));
                $status = $location['location_resolution_status'] ?? 'unavailable';
                if (! in_array($status, ['verified', 'candidate', 'proxy', 'ambiguous', 'unavailable'], true)
                    || ($status === 'verified' && $region === null)) {
                    $status = 'unavailable';
                }

                $reportStatus = $amount === null ? 'unavailable' : 'available';
                $comparison = $this->evaluator->evaluate([
                    'company_id' => (int) $group->company_profile_id,
                    'period_month' => $month,
                    'period_year' => $year,
                    'wage_type' => $type,
                    'reported_amount' => $amount,
                    'report_data_status' => $reportStatus,
                    'recorded_report_count' => (int) $group->recorded_report_count,
                    'report_currency' => $grant['report_currency'],
                    'location_resolution_status' => $status,
                    'location_period' => $region === null ? null : substr($lookup['month_start'], 0, 7),
                    ...$this->benchmarkComparisonFields($standard, $year, $month),
                    'reason_codes' => $reportReason === null ? $standard['reason_codes'] : [$reportReason, ...$standard['reason_codes']],
                ], $approvedContext);

                return [
                    'company_name' => $group->company_name,
                    'period_month' => $month,
                    'period_year' => $year,
                    'recorded_report_count' => (int) $group->recorded_report_count,
                    'reported_amount' => $amount,
                    'report_data_status' => $reportStatus,
                    'currency' => $grant['report_currency'],
                    'comparison_location' => $region === null ? null : [
                        'region_key' => $region,
                        'region_code_edition' => $location['region_code_edition'],
                        'province_code' => $location['province_code'],
                        'city_code' => $type === 'UMK' ? $location['city_code'] : null,
                        'administrative_region_type' => $type === 'UMK' ? $location['administrative_region_type'] : 'province',
                    ],
                    'location_source' => $region === null ? null : MinimumWageResolver::LOCATION_SOURCE,
                    'location_resolution_status' => $status,
                    'wage_type' => $type,
                    'standard' => $standard,
                ] + $comparison;
            });
        });
    }

    private function benchmarksForPage(array $groups, string $type): array
    {
        $contexts = $this->locations->forGroups($groups);
        abort_if(array_diff_key($contexts, $groups) !== [], 503);
        $lookups = [];
        $keys = [];
        foreach ($groups as $key => $group) {
            $evidence = $contexts[$key] ?? [];
            abort_unless(is_array($evidence) && array_is_list($evidence)
                && array_filter($evidence, static fn ($context) => ! is_array($context)) === [], 503);
            $location = match (count($evidence)) {
                0 => ['location_resolution_status' => 'unavailable'],
                1 => $evidence[0],
                default => ['location_resolution_status' => 'ambiguous'],
            };
            $lookup = $this->resolver->lookup($location, (int) $group->period_month, (int) $group->period_year, $type);
            $lookups[$key] = [$location, $lookup];
            if (isset($lookup['key'])) {
                $keys[$lookup['key']] = true;
            }
        }

        $candidates = collect();
        if ($keys !== []) {
            $rows = $this->resolver->candidatesForRegions($type, array_keys($keys))
                ->limit(self::MAX_CANDIDATES + 1)->get();
            abort_if($rows->count() > self::MAX_CANDIDATES, 503);
            $candidates = $rows->groupBy('region_key');
        }

        return [$lookups, $candidates];
    }

    private function benchmarkComparisonFields(array $standard, int $year, int $month): array
    {
        return [
            'standard_resolution_status' => $standard['resolution_status'] ?? null,
            'minimum_wage_amount' => $standard['amount'] ?? null,
            'standard_currency' => $standard['currency'] ?? null,
            'standard_wage_type' => $standard['wage_type'] ?? null,
            'amount_basis' => $standard['amount_basis'] ?? null,
            'verification_status' => $standard['verification_status'] ?? null,
            'standard_period' => ($standard['resolution_status'] ?? null) === 'resolved' ? sprintf('%04d-%02d', $year, $month) : null,
            'standard_effective_from' => $standard['effective_from'] ?? null,
            'standard_effective_until' => $standard['effective_until'] ?? null,
        ];
    }

    private function source(array $companies, array $filters): Builder
    {
        $source = DB::table('salary_reports as reports')
            ->join('hired_workers as workers', 'workers.id', '=', 'reports.hired_worker_id')
            ->join('company_profiles as companies', 'companies.id', '=', 'reports.company_profile_id')
            ->whereColumn('workers.company_profile_id', 'reports.company_profile_id')
            ->whereIntegerInRaw('companies.id', $companies);

        if (($filters['q'] ?? null) !== null) {
            $search = strtr($filters['q'], ['!' => '!!', '%' => '!%', '_' => '!_']);
            $source->whereRaw("companies.company_name LIKE ? ESCAPE '!'", ['%'.$search.'%']);
        }

        foreach (['period_month' => [1, 12], 'period_year' => [2020, 2035]] as $field => $range) {
            $source->whereBetween('reports.'.$field, $range);
            if ($source->getConnection()->getDriverName() === 'sqlite') {
                $source->whereRaw("typeof(reports.$field) = 'integer'");
            }
            if (isset($filters[$field])) {
                $source->where('reports.'.$field, (int) $filters[$field]);
            }
        }

        return $source;
    }

    private function groups(Builder $source): Builder
    {
        $columns = ['reports.hired_worker_id', 'reports.period_year', 'reports.period_month', 'reports.company_profile_id', 'companies.company_name'];

        return $source->select($columns)->selectRaw('COUNT(*) AS recorded_report_count')->groupBy($columns);
    }

    private function reports(Builder $source, array $groups): array
    {
        $summary = DB::query()->fromSub($this->groups($this->matchTuples(clone $source, $groups)), 'page_groups')
            ->select('page_groups.*')->selectSub($this->blocker('page_groups')->selectRaw('1')->limit(1), 'blocked')
            ->get()->keyBy($this->key(...))->all();

        abort_unless(count($summary) === count($groups), 503);
        $results = [];
        $singletons = [];
        foreach ($groups as $key => $expected) {
            $row = $summary[$key] ?? null;
            abort_unless($row !== null && $row->company_profile_id === $expected->company_profile_id
                && $row->company_name === $expected->company_name
                && (int) $row->recorded_report_count === (int) $expected->recorded_report_count, 503);

            if ((int) $row->blocked !== 0) {
                $results[$key] = [null, 'report_attribution_unavailable'];
            } elseif ((int) $row->recorded_report_count !== 1) {
                $results[$key] = [null, 'duplicate_worker_period'];
            } else {
                $singletons[$key] = $row;
            }
        }

        if ($singletons !== []) {
            $rows = $this->matchTuples($source, $singletons)
                ->whereNotExists($this->blocker('reports')->selectRaw('1'))
                ->limit(count($singletons) + 1)
                ->get(['reports.hired_worker_id', 'reports.period_year', 'reports.period_month',
                    'reports.company_profile_id', 'reports.reported_amount']);
            abort_unless($rows->count() === count($singletons), 503);
            foreach ($rows as $row) {
                $key = $this->key($row);
                $expected = $singletons[$key] ?? null;
                abort_unless($expected !== null && $row->company_profile_id === $expected->company_profile_id, 503);
                unset($singletons[$key]);
                $results[$key] = $this->reportedAmount($row->reported_amount);
            }
        }

        return $results;
    }

    private function blocker(string $source): Builder
    {
        return DB::table('salary_reports as anomaly')
            ->whereColumn('anomaly.hired_worker_id', $source.'.hired_worker_id')
            ->whereColumn('anomaly.period_year', $source.'.period_year')
            ->whereColumn('anomaly.period_month', $source.'.period_month')
            ->where(fn (Builder $query) => $query->whereNull('anomaly.company_profile_id')
                ->orWhereColumn('anomaly.company_profile_id', '<>', $source.'.company_profile_id'));
    }

    private function matchTuples(Builder $query, array $groups): Builder
    {
        return $query->where(function (Builder $batch) use ($groups): void {
            foreach ($groups as $group) {
                $batch->orWhere(fn (Builder $tuple) => $tuple
                    ->where('reports.hired_worker_id', $group->hired_worker_id)
                    ->where('reports.period_year', $group->period_year)
                    ->where('reports.period_month', $group->period_month));
            }
        });
    }

    private function key(object $group): string
    {
        return $group->hired_worker_id.':'.$group->period_year.':'.$group->period_month;
    }

    private function reportedAmount(mixed $raw): array
    {
        if ($raw === null || (is_string($raw) && trim($raw) === '')) {
            return [null, 'missing_reported_amount'];
        }

        if (is_float($raw) && ini_get('serialize_precision') === '-1') {
            $raw = json_encode($raw);
        } elseif (is_int($raw)) {
            $raw = (string) $raw;
        }

        // Producer range: 1 through 999999999999.99.
        if (! is_string($raw) || ! preg_match('/\A([1-9][0-9]{0,11})(?:\.([0-9]{1,2}))?\z/', $raw, $parts)) {
            return [null, 'invalid_reported_amount'];
        }

        return [$parts[1].'.'.str_pad($parts[2] ?? '', 2, '0'), null];
    }
}
