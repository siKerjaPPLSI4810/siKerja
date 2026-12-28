<?php

namespace App\Services;

use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use PDOException;
use UnexpectedValueException;

class WorkerComplaintMonitoringQuery
{
    private const BASE_COLUMNS = ['id', 'ticket_number', 'company_profile_id', 'status', 'complaint_type', 'created_at'];

    private const HISTORY_COLUMNS = ['worker_complaint_id', 'action_type', 'previous_status', 'new_status', 'occurred_at', 'resulting_version'];

    public function paginate(array $grant, array $filters): array
    {
        return $this->read(function (Connection $db) use ($grant, $filters): array {
            $this->requireColumns($db, 'worker_complaints', self::BASE_COLUMNS);
            $this->requireColumns($db, 'company_profiles', ['id', 'company_name']);
            $query = $this->scopedCases($db, $grant);
            $search = $filters['q'] ?? '';
            if ($search !== '') {
                $pattern = '%'.strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
                $query->where(function (Builder $query) use ($pattern): void {
                    $query->whereRaw("complaint.ticket_number LIKE ? ESCAPE '!'", [$pattern])
                        ->orWhereRaw("company.company_name LIKE ? ESCAPE '!'", [$pattern]);
                });
            }

            foreach (['status', 'complaint_type'] as $field) {
                if (isset($filters[$field])) {
                    $column = 'complaint.'.$field;
                    if ($db->getDriverName() === 'mysql') {
                        // Match stored codes exactly even on a case-insensitive collation.
                        $query->whereRaw("CAST({$column} AS BINARY) = ?", [$filters[$field]]);
                    } else {
                        $query->where($column, $filters[$field]);
                    }
                }
            }

            $page = (int) ($filters['page'] ?? 1);
            $size = (int) ($filters['per_page'] ?? 15);
            $summary = (clone $query)->selectRaw(
                'COUNT(*) AS total, COUNT(CASE WHEN company.company_name IS NULL THEN 1 END) AS missing_company'
            )->first();
            $this->requireIntegrity((int) $summary->missing_company === 0);

            $rows = $this->selectMetadata($query)
                ->orderByRaw('CASE WHEN complaint.created_at IS NULL THEN 1 ELSE 0 END')
                ->orderByDesc('complaint.created_at')
                ->orderByDesc('complaint.id')
                ->forPage($page, $size)
                ->get();
            foreach ($rows as $row) {
                $this->requireIntegrity($row->company_name !== null);
            }

            return ['data' => $rows, 'meta' => $this->pageMeta($page, $size, (int) $summary->total)];
        });
    }

    public function detail(array $grant, int $id, int $historyPage): array
    {
        return $this->read(function (Connection $db) use ($grant, $id, $historyPage): array {
            $permissions = array_flip($grant['capabilities']);
            $canWrite = WorkerComplaintHandlingService::hasWriteAccess($grant['capabilities']);
            $canReadNotes = isset($permissions['read_detail'], $permissions['read_history'], $permissions['read_history_notes']);
            $columns = self::BASE_COLUMNS;
            if (isset($permissions['read_description'])) {
                array_push($columns, 'title', 'description');
            }
            if (isset($permissions['read_reporter_identity'])) {
                $columns[] = 'jobseeker_profile_id';
                $this->requireColumns($db, 'jobseeker_profiles', ['id', 'user_id']);
                $this->requireColumns($db, 'users', ['id', 'name']);
            }
            if (isset($permissions['download_evidence'])) {
                $columns[] = 'evidence_file';
            }
            if (isset($permissions['read_history']) || $canWrite) {
                $columns[] = 'version';
            }
            $this->requireColumns($db, 'worker_complaints', $columns);
            $this->requireColumns($db, 'company_profiles', ['id', 'company_name']);

            $scoped = $this->scopedCases($db, $grant)->where('complaint.id', $id);
            $query = $this->selectMetadata(clone $scoped);
            if (isset($permissions['read_description'])) {
                $query->addSelect('complaint.title', 'complaint.description');
            }
            if (isset($permissions['read_reporter_identity'])) {
                $query->leftJoin('jobseeker_profiles as reporter', 'reporter.id', '=', 'complaint.jobseeker_profile_id')
                    ->leftJoin('users as reporter_account', 'reporter_account.id', '=', 'reporter.user_id')
                    ->addSelect('reporter_account.name as reporter_name');
            }
            if (isset($permissions['download_evidence'])) {
                $query->selectRaw(
                    "CASE WHEN TRIM(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(COALESCE(complaint.evidence_file, ''), ?, ''), ?, ''), ?, ''), ?, ''), ?, '')) = '' THEN 0 ELSE 1 END AS evidence_present",
                    ["\t", "\n", "\r", "\v", "\f"]
                );
            }
            if (isset($permissions['read_history']) || $canWrite) {
                $query->addSelect('complaint.version');
            }

            $row = $query->first();
            abort_if($row === null, 404);
            $this->requireIntegrity($row->company_name !== null);

            if (isset($permissions['read_reporter_identity'])) {
                $this->requireIntegrity($row->reporter_name !== null);
            }

            $detail = ['complaint' => $row];
            $actions = $canWrite ? WorkerComplaintHandlingService::actions(
                $row->status, $this->version($row->version), $grant['capabilities']
            ) : null;

            if (isset($permissions['read_history'])) {
                $historyColumns = $canReadNotes ? [...self::HISTORY_COLUMNS, 'handling_note'] : self::HISTORY_COLUMNS;
                $this->requireColumns($db, 'worker_complaint_histories', $historyColumns);
                $version = $this->version($row->version);
                $detail['history'] = $this->history($db, $id, $version, $historyPage, $canReadNotes);
            } elseif ($actions !== null) {
                $this->requireColumns($db, 'worker_complaint_histories', ['worker_complaint_id', 'resulting_version']);
                $this->historyTotal($db, $id, $actions['expected_version']);
            }

            if ($actions !== null) {
                $detail['actions'] = $actions;
            }

            if (isset($detail['history']) || $actions !== null) {
                if ($db->getDriverName() === 'mysql') {
                    // A locking read sees the current scoped version even under REPEATABLE READ.
                    $current = $scoped->sharedLock()->value('complaint.version');
                    $this->requireIntegrity($current !== null && $this->version($current) === $this->version($row->version));
                }
            }

            return $detail;
        });
    }

    public function evidenceReference(array $grant, int $id): ?string
    {
        abort_unless(in_array('read_detail', $grant['capabilities'], true)
            && in_array('download_evidence', $grant['capabilities'], true), 403);

        return $this->read(function (Connection $db) use ($grant, $id): ?string {
            $this->requireColumns($db, 'worker_complaints', ['id', 'company_profile_id', 'evidence_file']);
            $row = $this->scopeComplaints($db, $grant)->useWritePdo()
                ->where('complaint.id', $id)->first(['complaint.evidence_file']);
            abort_if($row === null, 404);

            return $row->evidence_file;
        }, transactional: false);
    }

    public function hasDuplicateEvidence(int $id, string $key): bool
    {
        return $this->read(fn (Connection $db): bool => $db->table('worker_complaints')->useWritePdo()
            ->where('id', '<>', $id)->whereRaw('LOWER(evidence_file) = ?', [strtolower($key)])->exists(),
            transactional: false);
    }

    public function handlingCase(Connection $db, array $grant, int $id, bool $checkSchema = true): Builder
    {
        if ($checkSchema) {
            $this->requireColumns($db, 'worker_complaints', ['id', 'company_profile_id', 'status', 'version',
                'handling_notes', 'handled_by', 'updated_at']);
            $this->requireColumns($db, 'worker_complaint_histories', [...self::HISTORY_COLUMNS, 'actor_id', 'handling_note']);
        }

        return $this->scopeComplaints($db, $grant)->useWritePdo()->where('complaint.id', $id);
    }

    private function scopedCases(Connection $db, array $grant): Builder
    {
        return $this->scopeComplaints($db, $grant)
            ->leftJoin('company_profiles as company', 'company.id', '=', 'complaint.company_profile_id');
    }

    private function scopeComplaints(Connection $db, array $grant): Builder
    {
        $this->requireIntegrity(isset($grant['company_ids']) || isset($grant['complaint_ids']));
        $query = $db->table('worker_complaints as complaint');

        foreach (['company_ids' => 'complaint.company_profile_id', 'complaint_ids' => 'complaint.id'] as $scope => $column) {
            if (array_key_exists($scope, $grant)) {
                $query->whereIntegerInRaw($column, $grant[$scope]);
            }
        }

        return $query;
    }

    private function selectMetadata(Builder $query): Builder
    {
        return $query->select(
            'complaint.id', 'complaint.ticket_number', 'company.company_name',
            'complaint.status', 'complaint.complaint_type', 'complaint.created_at'
        );
    }

    public function historyTotal(Connection $db, int $id, int $version): int
    {
        $query = $db->table('worker_complaint_histories')->where('worker_complaint_id', $id);
        $invalidType = $db->getDriverName() === 'sqlite' ? " OR typeof(resulting_version) <> 'integer'" : '';
        $summary = (clone $query)->selectRaw(
            'COUNT(*) AS total, MIN(resulting_version) AS first_version, MAX(resulting_version) AS last_version, '
            .'COUNT(CASE WHEN resulting_version IS NULL OR resulting_version < 2 OR resulting_version > ?'
            .$invalidType.' THEN 1 END) AS invalid',
            [$version]
        )->first();

        $total = (int) $summary->total;
        $this->requireIntegrity((int) $summary->invalid === 0 && $total === $version - 1
            && ($total === 0 || ($this->version($summary->first_version) === 2
                && $this->version($summary->last_version) === $version)));

        return $total;
    }

    private function history(Connection $db, int $id, int $version, int $page, bool $canReadNotes): array
    {
        $total = $this->historyTotal($db, $id, $version);
        $columns = ['action_type', 'previous_status', 'new_status', 'occurred_at', 'resulting_version'];
        if ($canReadNotes) {
            $columns[] = 'handling_note';
        }
        $rows = $db->table('worker_complaint_histories')->where('worker_complaint_id', $id)
            ->orderByDesc('resulting_version')->forPage($page, 20)->get($columns);

        $offset = ($page - 1) * 20;
        $this->requireIntegrity($rows->count() === max(0, min(20, $total - $offset)));
        foreach ($rows as $index => $row) {
            $this->requireIntegrity($this->version($row->resulting_version) === $version - $offset - $index
                && $row->occurred_at !== null);
        }

        return ['data' => $rows, 'meta' => $this->pageMeta($page, 20, $total)];
    }

    public function version(mixed $value): int
    {
        $this->requireIntegrity(is_int($value) || (is_string($value) && preg_match('/\A[1-9][0-9]{0,9}\z/', $value)));
        $version = (int) $value;
        $this->requireIntegrity($version >= 1 && $version <= WorkerComplaintHandlingService::MAX_VERSION);

        return $version;
    }

    private function requireIntegrity(bool $valid): void
    {
        if (! $valid) {
            throw new UnexpectedValueException('Invalid worker complaint data.');
        }
    }

    private function requireColumns(Connection $db, string $table, array $columns): void
    {
        $available = $db->getSchemaBuilder()->getColumnListing($table);
        abort_if(array_diff($columns, $available) !== [], 503);
    }

    private function pageMeta(int $page, int $size, int $total): array
    {
        return ['page' => $page, 'per_page' => $size, 'total' => $total, 'last_page' => max(1, (int) ceil($total / $size))];
    }

    private function read(callable $operation, bool $transactional = true): mixed
    {
        try {
            $db = DB::connection();

            return $transactional ? $db->transaction(fn () => $operation($db)) : $operation($db);
        } catch (PDOException $error) {
            $state = (string) ($error->errorInfo[0] ?? $error->getCode());
            $code = (int) ($error->errorInfo[1] ?? 0);
            abort_if(str_starts_with($state, '08') || ($state === 'HY000' && in_array($code, [2002, 2003, 2006, 2013], true)), 503);

            throw $error;
        }
    }
}
