<?php

namespace App\Http\Resources;

use App\Models\WorkerComplaint;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use UnexpectedValueException;

class WorkerComplaintListResource extends JsonResource
{
    private const STATUS_LABELS = [
        'masuk' => 'Masuk',
        'diverifikasi' => 'Diverifikasi',
        'mediasi' => 'Mediasi',
        'tindak_lanjut' => 'Tindak lanjut',
        'selesai' => 'Selesai',
        'ditolak' => 'Ditolak',
    ];

    private const TYPE_LABELS = [
        'gaji_di_bawah_umr' => 'Gaji dilaporkan di bawah upah minimum',
        'keterlambatan_gaji' => 'Keterlambatan pembayaran gaji',
        'jam_kerja_berlebih' => 'Jam kerja berlebih',
        'pemutusan_sepihak' => 'Pemutusan hubungan kerja sepihak',
        'pelecehan_diskriminasi' => 'Pelecehan atau diskriminasi',
        'lainnya' => 'Lainnya',
    ];

    public function __construct(mixed $resource, private readonly bool $includeDetailUrl = false)
    {
        parent::__construct($resource);
    }

    public function toArray(Request $request): array
    {
        $data = $this->metadata($this->resource);
        if ($this->includeDetailUrl) {
            $data['detail_url'] = route('government.worker-complaints.api.show', ['complaint' => $this->resource->id], false);
        }

        return $data;
    }

    protected function metadata(object $row): array
    {
        $status = self::knownCode($row->status, WorkerComplaint::STATUSES);
        $type = self::knownCode($row->complaint_type, WorkerComplaint::COMPLAINT_TYPES);

        return [
            'ticket_number' => $row->ticket_number,
            'company_name' => $row->company_name,
            'status' => $status,
            'status_label' => self::STATUS_LABELS[$status] ?? 'Status tidak dikenal',
            'complaint_type' => $type,
            'complaint_type_label' => self::TYPE_LABELS[$type] ?? 'Jenis pengaduan tidak dikenal',
            'submitted_at' => self::date($row->created_at, config('app.timezone')),
        ];
    }

    protected static function knownCode(mixed $code, array $allowed): ?string
    {
        return in_array($code, $allowed, true) ? $code : null;
    }

    protected static function date(?string $value, string $timezone): ?string
    {
        if ($value === null) {
            return null;
        }

        $format = 'Y-m-d H:i:s';
        $date = DateTimeImmutable::createFromFormat('!'.$format, $value, new DateTimeZone($timezone));
        if ($date === false || $date->format($format) !== $value) {
            throw new UnexpectedValueException('Invalid worker complaint timestamp.');
        }

        return $date->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
    }
}
