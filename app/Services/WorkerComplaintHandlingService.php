<?php

namespace App\Services;

use App\Models\User;
use App\Models\WorkerComplaint;
use App\Models\WorkerComplaintHistory;
use Closure;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use PDOException;
use RuntimeException;
use Throwable;
use UnexpectedValueException;

class WorkerComplaintHandlingService
{
    public const MAX_VERSION = 4294967295;

    private const TRANSITIONS = [
        WorkerComplaint::STATUS_MASUK => [WorkerComplaint::STATUS_DIVERIFIKASI],
        WorkerComplaint::STATUS_DIVERIFIKASI => [WorkerComplaint::STATUS_MEDIASI, WorkerComplaint::STATUS_TINDAK_LANJUT],
        WorkerComplaint::STATUS_MEDIASI => [WorkerComplaint::STATUS_TINDAK_LANJUT],
        WorkerComplaint::STATUS_TINDAK_LANJUT => [WorkerComplaint::STATUS_SELESAI],
    ];

    public function __construct(private WorkerComplaintMonitoringQuery $query) {}

    public static function capability(mixed $action): ?string
    {
        return match ($action) {
            WorkerComplaintHistory::ACTION_STATUS_CHANGED => 'change_status',
            WorkerComplaintHistory::ACTION_NOTE_ADDED => 'add_note',
            default => null,
        };
    }

    public static function hasWriteAccess(array $permissions): bool
    {
        return in_array('read_detail', $permissions, true)
            && (in_array('change_status', $permissions, true) || in_array('add_note', $permissions, true));
    }

    public static function actions(string $status, int $version, array $permissions): ?array
    {
        if (! self::hasWriteAccess($permissions) || ! isset(self::TRANSITIONS[$status]) || $version === self::MAX_VERSION) {
            return null;
        }

        return [
            'expected_version' => $version,
            'can_add_note' => in_array('add_note', $permissions, true),
            'allowed_next_statuses' => in_array('change_status', $permissions, true) ? self::TRANSITIONS[$status] : [],
        ];
    }

    public function handle(User $actor, array $grant, WorkerComplaintAction $command): array
    {
        $this->authorizeHandling($actor, $grant, $command);

        return $this->handlingTransaction($grant, $command, function (Connection $db, RuntimeException $unapplied) use ($actor, $grant, $command): array {
            $case = $this->query->handlingCase($db, $grant, $command->complaintId);
            $previous = $this->currentStatus($case, $command);
            $status = $this->nextStatus($previous, $command, $grant['capabilities']);
            $time = now('UTC');
            $entry = $command->historyEntry($previous, $status, $time->format('Y-m-d H:i:s'));

            if (! $this->updateCase($case, $command->expectedVersion, $entry)) {
                throw $unapplied;
            }
            $this->appendHistory($db, $actor, $entry);

            return [
                'action' => $command->action,
                'previous_status' => $previous,
                'status' => $status,
                'version' => $entry['resulting_version'],
                'occurred_at' => $time->format('Y-m-d\TH:i:s\Z'),
            ];
        });
    }

    private function authorizeHandling(User $actor, array $grant, WorkerComplaintAction $command): void
    {
        Gate::forUser($actor)->authorize('access-government');
        abort_unless(config('worker_complaint_monitoring.enabled') === true, 503);
        $capability = self::capability($command->action);
        abort_if($capability === null || $command->expectedVersion < 1 || $command->expectedVersion > self::MAX_VERSION, 422);
        $permissions = $grant['capabilities'];
        abort_unless(in_array('read_detail', $permissions, true) && in_array($capability, $permissions, true), 403);
    }

    private function handlingTransaction(array $grant, WorkerComplaintAction $command, Closure $write): array
    {
        $db = DB::connection();
        $outermost = $db->transactionLevel() === 0;
        $pdo = $db->getPdo();
        $unapplied = new RuntimeException('Scoped complaint update did not affect one row.');
        try {
            return $db->transaction(fn () => $write($db, $unapplied));
        } catch (Throwable $error) {
            // Laravel can reset its transaction level on a failed commit while SQLite
            // still has the transaction open. Use the original handle before any fresh read.
            if ($outermost && $db->transactionLevel() === 0 && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $contention = $error instanceof RuntimeException && $this->isSqliteContention($db, $error);
            if ($error !== $unapplied && ! $contention) {
                throw $error;
            }

            $this->checkVersionAfterConflict($db, $grant, $command);
            abort_if($contention, 503);
            throw $error;
        }
    }

    private function checkVersionAfterConflict(Connection $db, array $grant, WorkerComplaintAction $command): void
    {
        try {
            $fresh = $this->query->handlingCase($db, $grant, $command->complaintId, checkSchema: false)->first(['complaint.version']);
        } catch (PDOException $lookupError) {
            abort_if($this->isSqliteContention($db, $lookupError), 503);
            throw $lookupError;
        }

        abort_if($fresh === null, 404);
        abort_if($this->query->version($fresh->version) !== $command->expectedVersion, 409);
    }

    private function currentStatus(Builder $case, WorkerComplaintAction $command): string
    {
        $row = (clone $case)->first(['complaint.status', 'complaint.version']);
        abort_if($row === null, 404);
        $version = $this->query->version($row->version);
        if (! in_array($row->status, WorkerComplaint::STATUSES, true)) {
            throw new UnexpectedValueException('Invalid complaint status.');
        }
        abort_if($version !== $command->expectedVersion || $version === self::MAX_VERSION, 409);
        $this->query->historyTotal($case->getConnection(), $command->complaintId, $version);

        return $row->status;
    }

    private function nextStatus(string $previous, WorkerComplaintAction $command, array $permissions): string
    {
        $available = self::actions($previous, $command->expectedVersion, $permissions);
        abort_if($available === null, 422);
        if ($command->action === WorkerComplaintHistory::ACTION_STATUS_CHANGED) {
            abort_unless(in_array($command->newStatus, $available['allowed_next_statuses'], true), 422);

            return $command->newStatus;
        }

        abort_unless($available['can_add_note'] && $command->newStatus === null, 422);

        return $previous;
    }

    private function updateCase(Builder $case, int $expectedVersion, array $entry): bool
    {
        return $case->where('complaint.version', $expectedVersion)->where('complaint.status', $entry['previous_status'])
            ->update([
                'status' => $entry['new_status'], 'handling_notes' => $entry['handling_note'],
                'version' => $entry['resulting_version'], 'updated_at' => $entry['occurred_at'],
            ]) === 1;
    }

    private function appendHistory(Connection $db, User $actor, array $entry): void
    {
        $appended = $db->table('worker_complaint_histories')->insert($entry + ['actor_id' => $actor->getKey()]);
        if (! $appended || ! $db->table('worker_complaint_histories')
            ->where('worker_complaint_id', $entry['worker_complaint_id'])->where('resulting_version', $entry['resulting_version'])->exists()) {
            throw new RuntimeException('Complaint history could not be appended.');
        }
    }

    private function isSqliteContention(Connection $db, RuntimeException $error): bool
    {
        return $db->getDriverName() === 'sqlite' && $error instanceof PDOException
            && in_array(((int) ($error->errorInfo[1] ?? 0)) & 255, [5, 6], true);
    }
}
