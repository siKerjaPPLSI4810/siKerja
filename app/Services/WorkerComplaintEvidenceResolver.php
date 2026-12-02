<?php

namespace App\Services;

class WorkerComplaintEvidenceResolver
{
    private const MAX_BYTES = 5 * 1024 * 1024;

    private const TYPES = [
        'pdf' => 'application/pdf',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
    ];

    public function __construct(private WorkerComplaintEvidenceProvenanceProvider $provenance) {}

    public function referenceState(WorkerComplaintMonitoringQuery $query, int $id, ?string $key): string
    {
        if ($key === null || trim($key, " \t\n\r\v\f") === '') {
            return 'absent';
        }
        if (! preg_match('~\Av1/'.$id.'/[a-f0-9]{32}\.(pdf|jpe?g|png)\z~', $key)) {
            return 'unavailable';
        }
        if (! $this->provenance->verifies($id, $key)) {
            return 'recorded_unverified';
        }

        return $query->hasDuplicateEvidence($id, $key) ? 'unavailable' : 'verified_reference';
    }

    public function attachment(WorkerComplaintMonitoringQuery $query, array $grant, int $id): array
    {
        $key = $query->evidenceReference($grant, $id);
        abort_unless($this->referenceState($query, $id, $key) === 'verified_reference', 404);

        $attachment = $this->readAttachment($key);

        abort_unless($query->evidenceReference($grant, $id) === $key
            && $this->referenceState($query, $id, $key) === 'verified_reference', 404);

        return $attachment;
    }

    private function readAttachment(string $key): array
    {
        $windows = PHP_OS_FAMILY === 'Windows';
        // On the audited PHP Windows build, lstat opens reparse points without following
        // the last component and does not classify them as normal directories or files.
        abort_unless(PHP_OS_FAMILY === 'Linux' || ($windows && PHP_VERSION_ID === 80427 && PHP_INT_SIZE === 8), 404);

        $disk = config('filesystems.disks.complaint_evidence');
        $root = $disk['root'] ?? null;
        abort_unless(($disk['driver'] ?? null) === 'local' && is_string($root), 404);
        $root = rtrim($windows ? str_replace('\\', '/', $root) : $root, '/');
        abort_unless($windows ? preg_match('~\A[A-Za-z]:/[^/]+~', $root)
            : $root !== '' && str_starts_with($root, '/'), 404);
        $target = $root.'/'.$key;
        $before = $this->verifiedStat($root, $target);
        $handle = @fopen($target, 'rb');
        abort_if($handle === false, 404);

        try {
            $opened = fstat($handle);
            abort_unless($this->sameFile($before, $opened)
                && $opened['size'] > 0 && $opened['size'] <= self::MAX_BYTES, 404);

            $bytes = @stream_get_contents($handle, self::MAX_BYTES + 1);
            $after = fstat($handle);
            abort_unless(is_string($bytes) && strlen($bytes) === $opened['size']
                && $this->sameFile($opened, $after)
                && $this->sameFile($opened, $this->verifiedStat($root, $target)), 404);
        } finally {
            fclose($handle);
        }

        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
        $extension = pathinfo($key, PATHINFO_EXTENSION);
        abort_unless($mime === self::TYPES[$extension], 404);

        return [
            'bytes' => $bytes,
            'mime' => $mime,
            'filename' => 'bukti-pengaduan.'.($extension === 'jpeg' ? 'jpg' : $extension),
        ];
    }

    private function verifiedStat(string $root, string $target): array
    {
        clearstatcache(true);
        $windows = PHP_OS_FAMILY === 'Windows';
        $path = $windows ? substr($target, 0, 2) : '';
        foreach (explode('/', substr(dirname($target), $windows ? 3 : 1)) as $component) {
            $path .= '/'.$component;
            $stat = @lstat($path);
            abort_unless($stat !== false && ($stat['mode'] & 0170000) === 0040000
                && (! $windows || $stat['ino'] !== 0), 404);
        }

        $stat = @lstat($target);
        abort_unless($stat !== false && ($stat['mode'] & 0170000) === 0100000
            && $stat['nlink'] === 1 && $stat['ino'] !== 0, 404);

        $resolvedRoot = realpath($root);
        $resolved = realpath($target);
        abort_if($resolvedRoot === false || $resolved === false, 404);
        if ($windows) {
            $resolvedRoot = str_replace('\\', '/', $resolvedRoot);
            $resolved = str_replace('\\', '/', $resolved);
        }
        abort_unless($resolvedRoot === $root && $resolved === $target
            && str_starts_with($resolved, $root.'/'), 404);

        return $stat;
    }

    private function sameFile(array $expected, array|false $actual): bool
    {
        return $actual !== false && ($actual['mode'] & 0170000) === 0100000
            && $actual['nlink'] === 1 && $actual['dev'] === $expected['dev']
            && $actual['ino'] === $expected['ino'] && $actual['size'] === $expected['size']
            && $actual['mtime'] === $expected['mtime'] && $actual['ctime'] === $expected['ctime'];
    }
}
