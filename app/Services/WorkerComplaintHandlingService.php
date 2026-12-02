<?php

namespace App\Services;

use App\Models\User;
use App\Models\WorkerComplaint;
use App\Models\WorkerComplaintHistory;
use Illuminate\Database\Connection;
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

    public function handle(
        User $actor,
        array $grant,
        int $complaintId,
        string $action,
        int $expectedVersion,
        string $handlingNote,
        ?string $newStatus = null,
    ): array {
        Gate::forUser($actor)->authorize('access-government');
        abort_unless(config('worker_complaint_monitoring.enabled') === true, 503);
        $capability = self::capability($action);
        abort_if($capability === null || $expectedVersion < 1 || $expectedVersion > self::MAX_VERSION, 422);
        $permissions = $grant['capabilities'];
        abort_unless(in_array('read_detail', $permissions, true) && in_array($capability, $permissions, true), 403);

        $db = DB::connection();
        $outermost = $db->transactionLevel() === 0;
        $pdo = $db->getPdo();
        $unapplied = new RuntimeException('Scoped complaint update did not affect one row.');
        try {
            return $db->transaction(function () use (
                $db, $grant, $complaintId, $expectedVersion, $action, $newStatus, $handlingNote, $actor, $unapplied, $permissions
            ): array {
                $case = $this->query->handlingCase($db, $grant, $complaintId);
                $row = (clone $case)->first(['complaint.status', 'complaint.version']);
                abort_if($row === null, 404);

                $version = $this->query->version($row->version);
                if (! in_array($row->status, WorkerComplaint::STATUSES, true)) {
                    throw new UnexpectedValueException('Invalid complaint status.');
                }
                abort_if($version !== $expectedVersion || $version === self::MAX_VERSION, 409);
                $this->query->historyTotal($db, $complaintId, $version);

                $available = self::actions($row->status, $version, $permissions);
                abort_if($available === null, 422);
                if ($action === WorkerComplaintHistory::ACTION_STATUS_CHANGED) {
                    abort_unless(in_array($newStatus, $available['allowed_next_statuses'], true), 422);
                    $status = $newStatus;
                } else {
                    abort_unless($available['can_add_note'] && $newStatus === null, 422);
                    $status = $row->status;
                }

                $timestamp = now('UTC');
                $storedTime = $timestamp->format('Y-m-d H:i:s');
                $nextVersion = $version + 1;
                $affected = $case->where('complaint.version', $expectedVersion)->where('complaint.status', $row->status)
                    ->update([
                        'status' => $status, 'handling_notes' => $handlingNote,
                        'version' => $nextVersion, 'updated_at' => $storedTime,
                    ]);
                if ($affected !== 1) {
                    throw $unapplied;
                }

                $appended = $db->table('worker_complaint_histories')->insert([
                    'worker_complaint_id' => $complaintId,
                    'actor_id' => $actor->getKey(),
                    'action_type' => $action,
                    'previous_status' => $row->status,
                    'new_status' => $status,
                    'handling_note' => $handlingNote,
                    'resulting_version' => $nextVersion,
                    'occurred_at' => $storedTime,
                ]);
                if (! $appended || ! $db->table('worker_complaint_histories')
                    ->where('worker_complaint_id', $complaintId)->where('resulting_version', $nextVersion)->exists()) {
                    throw new RuntimeException('Complaint history could not be appended.');
                }

                return [
                    'action' => $action,
                    'previous_status' => $row->status,
                    'status' => $status,
                    'version' => $nextVersion,
                    'occurred_at' => $timestamp->format('Y-m-d\TH:i:s\Z'),
                ];
            });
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

            try {
                $fresh = $this->query->handlingCase($db, $grant, $complaintId, checkSchema: false)->first(['complaint.version']);
            } catch (PDOException $lookupError) {
                abort_if($this->isSqliteContention($db, $lookupError), 503);
                throw $lookupError;
            }

            abort_if($fresh === null, 404);
            abort_if($this->query->version($fresh->version) !== $expectedVersion, 409);
            abort_if($contention, 503);
            throw $error;
        }
    }

    private function isSqliteContention(Connection $db, RuntimeException $error): bool
    {
        return $db->getDriverName() === 'sqlite' && $error instanceof PDOException
            && in_array(((int) ($error->errorInfo[1] ?? 0)) & 255, [5, 6], true);
    }
}
