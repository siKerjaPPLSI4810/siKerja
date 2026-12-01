<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use UnexpectedValueException;

class SalaryReportMonitoringQuery
{
    public function __construct(private SalaryReportIndicatorEvaluator $evaluator) {}

    private const ATTRIBUTION_FLAGS = ['company_mismatch', 'missing_worker_reference', 'invalid_period'];

    public function paginate(array $filters, int $page, int $perPage, ?SalaryReportPopulationPolicy $policy = null): LengthAwarePaginator
    {
        $snapshot = null;
        if (($filters['population_scope'] ?? null) === SalaryReportPopulationPolicy::SNAPSHOT) {
            if (! $policy?->supportsSnapshot($filters['period_month'], $filters['period_year'])) {
                throw new UnexpectedValueException('Salary monitoring snapshot is outside its supported scope.');
            }
            $snapshot = $policy;
        }

        return DB::transaction(function () use ($filters, $page, $perPage, $snapshot) {
            $source = $this->attributableReports($filters);
            $groups = (clone $source)
                ->select('reports.company_profile_id', 'reports.period_year', 'reports.period_month', 'companies.company_name')
                ->selectRaw('COUNT(*) AS source_report_count')
                ->groupBy('reports.company_profile_id', 'reports.period_year', 'reports.period_month', 'companies.company_name');
            if ($snapshot !== null) {
                $groups = $this->snapshotGroups($source, $filters, $snapshot);
            }

            $paginator = DB::query()->fromSub($groups, 'report_groups')
                ->orderByDesc('period_year')->orderByDesc('period_month')
                ->orderBy('company_name')->orderBy('company_profile_id')
                ->paginate($perPage, ['*'], 'page', $page)
                ->appends(array_filter($filters, fn ($value) => $value !== null) + ['per_page' => $perPage]);

            $pageGroups = $paginator->getCollection();
            if ($pageGroups->isEmpty()) {
                return $paginator;
            }

            $records = $source->where(fn (Builder $query) => $this->matchPageTuples($query, $pageGroups, 'reports.company_profile_id'))
                ->get([
                    'reports.id', 'reports.company_profile_id', 'reports.period_year', 'reports.period_month',
                    'reports.hired_worker_id', 'reports.worker_confirmation_status', 'workers.start_date',
                ])
                ->groupBy(fn (object $record) => $this->groupKey($record->company_profile_id, $record));
            $attributionFlags = $snapshot === null ? $this->attributionFlags($pageGroups) : [];
            $population = $snapshot === null ? collect() : $this->snapshotRoster($snapshot)
                ->whereIn('company_profile_id', $pageGroups->pluck('company_profile_id'))
                ->get()->groupBy('company_profile_id');

            return $paginator->through(function (object $group) use ($records, $attributionFlags, $snapshot, $population): array {
                $companyId = $this->positiveId($group->company_profile_id);
                $key = $this->groupKey($companyId, $group);
                $groupRecords = $records->get($key, collect());
                if ($groupRecords->count() !== (int) $group->source_report_count) {
                    throw new UnexpectedValueException('Salary report group changed during retrieval.');
                }

                $flags = $attributionFlags[$key] ?? [];
                $expectedIds = null;
                if ($snapshot !== null) {
                    foreach (self::ATTRIBUTION_FLAGS as $flag) {
                        if ((bool) $group->{$flag}) {
                            $flags[$flag] = true;
                        }
                    }
                    $roster = $population->get($companyId, collect());
                    $eligible = $roster->where('eligibility', 'eligible');
                    $ambiguous = $roster->contains('eligibility', 'ambiguous');
                    if ($eligible->count() !== (int) $group->eligible_count || $ambiguous !== (bool) $group->ambiguous) {
                        throw new UnexpectedValueException('Salary monitoring population changed during retrieval.');
                    }
                    $expectedIds = $ambiguous ? null : $eligible->map(fn (object $worker) => $this->positiveId($worker->id))->values()->all();
                }
                $reliable = $flags === [];
                $year = (int) $group->period_year;
                $month = (int) $group->period_month;
                $nextMonth = $month === 12 ? sprintf('%04d-01-01', $year + 1) : sprintf('%04d-%02d-01', $year, $month + 1);
                $workerIds = [];
                foreach ($groupRecords as $record) {
                    $workerIds[] = $this->positiveId($record->hired_worker_id);
                    if ($record->start_date >= $nextMonth) {
                        $flags['period_before_employment'] = true;
                    }
                    if (! in_array($record->worker_confirmation_status, ['pending', 'sesuai', 'tidak_sesuai'], true)) {
                        $flags['unknown_confirmation'] = true;
                    }
                }

                $indicators = $this->evaluator->evaluate($workerIds, $expectedIds, $reliable, array_keys($flags));
                if ($snapshot !== null && $group->projected_status !== $indicators['report_existence_status']) {
                    throw new UnexpectedValueException('Salary monitoring status projection disagrees with evaluation.');
                }

                return [
                    'company_profile_id' => $companyId,
                    'company_name' => $group->company_name,
                    'period_year' => $year,
                    'period_month' => $month,
                ] + $indicators;
            });
        });
    }

    private function attributableReports(array $filters): Builder
    {
        $query = $this->validPeriods(DB::table('salary_reports as reports'))
            ->join('hired_workers as workers', 'workers.id', '=', 'reports.hired_worker_id')
            ->join('company_profiles as companies', 'companies.id', '=', 'reports.company_profile_id')
            ->whereColumn('workers.company_profile_id', 'reports.company_profile_id');

        $this->filterCompany($query, $filters['q']);
        foreach (['period_month', 'period_year'] as $field) {
            if ($filters[$field] !== null) {
                $query->where('reports.'.$field, $filters[$field]);
            }
        }

        return $query;
    }

    private function validPeriods(Builder $query): Builder
    {
        return $query->whereRaw($this->periodPredicate($query, 'period_month').' AND '.$this->periodPredicate($query, 'period_year'));
    }

    private function periodPredicate(Builder $query, string $field): string
    {
        $column = 'reports.'.$field;
        $range = $field === 'period_month' ? '1 AND 12' : '2020 AND 2035';
        $integer = $query->getConnection()->getDriverName() === 'sqlite' ? "typeof($column) = 'integer' AND " : '';

        return "(COALESCE($integer$column BETWEEN $range, 0))";
    }

    private function filterCompany(Builder $query, ?string $search): void
    {
        if ($search !== null) {
            $literal = strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']);
            $query->whereRaw("companies.company_name LIKE ? ESCAPE '!'", ['%'.$literal.'%']);
        }
    }

    private function snapshotRoster(SalaryReportPopulationPolicy $policy): Builder
    {
        $workers = DB::table('hired_workers as workers');
        $driver = $workers->getConnection()->getDriverName();
        $date = 'workers.start_date';
        $status = 'workers.employment_status';
        $validDate = match ($driver) {
            // Eloquent's date cast persists midnight timestamps in SQLite.
            'sqlite' => "date($date, '+0 days') = substr($date, 1, 10)
                AND ($date = substr($date, 1, 10) OR $date = substr($date, 1, 10) || ' 00:00:00')
                AND substr($date, 1, 10) >= '0001-01-01'",
            'mysql', 'mariadb' => "$date >= '0001-01-01' AND DAY($date) BETWEEN 1 AND DAY(LAST_DAY($date))",
            default => "$date >= '0001-01-01'",
        };
        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            $status = 'BINARY '.$status;
        }
        $startDay = $driver === 'sqlite' ? "substr($date, 1, 10)" : $date;

        return DB::query()->fromSub($workers->select('workers.id', 'workers.company_profile_id')
            ->selectRaw("CASE
                WHEN $status IN ('cuti', 'selesai', 'phk') THEN 'excluded'
                WHEN ($validDate) AND $startDay > ? THEN 'excluded'
                WHEN ($validDate) AND $status = ? THEN 'eligible'
                ELSE 'ambiguous'
            END AS eligibility", [$policy->asOf->toDateString(), SalaryReportPopulationPolicy::INCLUDED_STATUSES[0]]), 'roster')
            ->where('eligibility', '<>', 'excluded');
    }

    private function snapshotGroups(Builder $source, array $filters, SalaryReportPopulationPolicy $policy): Builder
    {
        // UNION ALL preserves source facts. Aggregating by company collapses them into one tuple for the selected month.
        $facts = (clone $source)->select('reports.company_profile_id')
            ->selectRaw('COUNT(*) AS report_count, 0 AS eligible_count, 0 AS ambiguous, 0 AS company_mismatch, 0 AS missing_worker_reference, 0 AS invalid_period')
            ->groupBy('reports.company_profile_id');
        $roster = $this->snapshotRoster($policy)->select('company_profile_id')
            ->selectRaw("0, SUM(CASE WHEN eligibility = 'eligible' THEN 1 ELSE 0 END), MAX(CASE WHEN eligibility = 'ambiguous' THEN 1 ELSE 0 END), 0, 0, 0")
            ->groupBy('company_profile_id');
        $facts->unionAll($roster);

        foreach (['reports.company_profile_id', 'workers.company_profile_id'] as $company) {
            $facts->unionAll($this->snapshotBlockers($policy, $company));
        }

        $aggregated = DB::query()->fromSub($facts, 'source_facts')
            ->select('company_profile_id')
            ->selectRaw('SUM(report_count) AS source_report_count, SUM(eligible_count) AS eligible_count, MAX(ambiguous) AS ambiguous')
            ->selectRaw('MAX(company_mismatch) AS company_mismatch, MAX(missing_worker_reference) AS missing_worker_reference, MAX(invalid_period) AS invalid_period')
            ->groupBy('company_profile_id');

        $projected = DB::query()->fromSub($aggregated, 'facts')
            ->join('company_profiles as companies', 'companies.id', '=', 'facts.company_profile_id')
            ->select('facts.*', 'companies.company_name')
            ->selectRaw('? AS period_year, ? AS period_month', [$policy->asOf->year, $policy->asOf->month])
            ->selectRaw("CASE
                WHEN source_report_count > 0 THEN 'recorded'
                WHEN eligible_count > 0 AND ambiguous = 0 AND company_mismatch = 0
                    AND missing_worker_reference = 0 AND invalid_period = 0 THEN 'not_recorded'
                ELSE 'unavailable'
            END AS projected_status")
            ->where(fn (Builder $query) => $query->where('source_report_count', '>', 0)
                ->orWhere('eligible_count', '>', 0)->orWhere('ambiguous', '=', 1));
        $this->filterCompany($projected, $filters['q']);

        $groups = DB::query()->fromSub($projected, 'snapshot_groups');
        if ($filters['report_status'] !== 'all') {
            $groups->where('projected_status', $filters['report_status']);
        }

        return $groups;
    }

    private function snapshotBlockers(SalaryReportPopulationPolicy $policy, string $company): Builder
    {
        $query = DB::table('salary_reports as reports')
            ->leftJoin('hired_workers as workers', 'workers.id', '=', 'reports.hired_worker_id');
        $month = $this->periodPredicate($query, 'period_month');
        $year = $this->periodPredicate($query, 'period_year');
        $invalid = "NOT ($month AND $year)";
        $mismatch = 'workers.company_profile_id <> reports.company_profile_id';

        return $query->whereNotNull($company)
            ->whereRaw("(NOT $month OR reports.period_month = ?) AND (NOT $year OR reports.period_year = ?)", [$policy->asOf->month, $policy->asOf->year])
            ->whereRaw("($invalid OR workers.id IS NULL OR $mismatch)")
            ->select($company)
            ->selectRaw("0, 0, 0, CASE WHEN $mismatch THEN 1 ELSE 0 END,
                CASE WHEN workers.id IS NULL THEN 1 ELSE 0 END, CASE WHEN $invalid THEN 1 ELSE 0 END")
            ->distinct();
    }

    private function matchPageTuples(Builder $query, Collection $groups, string $companyColumn): void
    {
        foreach ($groups as $group) {
            $query->orWhere(fn (Builder $tuple) => $tuple
                ->where($companyColumn, $group->company_profile_id)
                ->where('reports.period_year', $group->period_year)
                ->where('reports.period_month', $group->period_month));
        }
    }

    private function attributionFlags(Collection $pageGroups): array
    {
        $pageKeys = $pageGroups->mapWithKeys(fn (object $group) => [$this->groupKey($group->company_profile_id, $group) => true]);
        $anomalies = $this->validPeriods(DB::table('salary_reports as reports'))
            ->leftJoin('hired_workers as workers', 'workers.id', '=', 'reports.hired_worker_id')
            ->where(fn (Builder $query) => $query->whereNull('workers.id')
                ->orWhereColumn('workers.company_profile_id', '<>', 'reports.company_profile_id'))
            ->where(function (Builder $query) use ($pageGroups): void {
                $query->where(fn (Builder $reported) => $this->matchPageTuples($reported, $pageGroups, 'reports.company_profile_id'))
                    ->orWhere(fn (Builder $worker) => $this->matchPageTuples($worker, $pageGroups, 'workers.company_profile_id'));
            })
            ->select('reports.company_profile_id', 'reports.period_year', 'reports.period_month', 'workers.company_profile_id as worker_company_id')
            ->distinct()
            ->get();

        $flags = [];
        foreach ($anomalies as $anomaly) {
            $flag = $anomaly->worker_company_id === null ? 'missing_worker_reference' : 'company_mismatch';
            foreach ([$anomaly->company_profile_id, $anomaly->worker_company_id] as $companyId) {
                $key = $this->groupKey($companyId, $anomaly);
                if ($pageKeys->has($key)) {
                    $flags[$key][$flag] = true;
                }
            }
        }

        return $flags;
    }

    private function groupKey(int|string|null $companyId, object $row): string
    {
        return $companyId.':'.$row->period_year.':'.$row->period_month;
    }

    private function positiveId(mixed $value): int
    {
        if (is_int($value) && $value > 0) {
            return $value;
        }
        if (is_string($value) && preg_match('/\A[0-9]+\z/', $value)) {
            $digits = ltrim($value, '0');
            $max = (string) PHP_INT_MAX;
            if ($digits !== '' && (strlen($digits) < strlen($max) || (strlen($digits) === strlen($max) && strcmp($digits, $max) <= 0))) {
                return (int) $digits;
            }
        }

        throw new UnexpectedValueException('Invalid salary monitoring identifier.');
    }
}
