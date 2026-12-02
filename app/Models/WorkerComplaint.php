<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WorkerComplaint extends Model
{
    public const STATUS_MASUK = 'masuk';
    public const STATUS_DIVERIFIKASI = 'diverifikasi';
    public const STATUS_MEDIASI = 'mediasi';
    public const STATUS_TINDAK_LANJUT = 'tindak_lanjut';
    public const STATUS_SELESAI = 'selesai';
    public const STATUS_DITOLAK = 'ditolak';

    public const STATUSES = [
        self::STATUS_MASUK,
        self::STATUS_DIVERIFIKASI,
        self::STATUS_MEDIASI,
        self::STATUS_TINDAK_LANJUT,
        self::STATUS_SELESAI,
        self::STATUS_DITOLAK,
    ];

    public const TYPE_GAJI_DI_BAWAH_UMR = 'gaji_di_bawah_umr';
    public const TYPE_KETERLAMBATAN_GAJI = 'keterlambatan_gaji';
    public const TYPE_JAM_KERJA_BERLEBIH = 'jam_kerja_berlebih';
    public const TYPE_PEMUTUSAN_SEPIHAK = 'pemutusan_sepihak';
    public const TYPE_PELECEHAN_DISKRIMINASI = 'pelecehan_diskriminasi';
    public const TYPE_LAINNYA = 'lainnya';

    public const COMPLAINT_TYPES = [
        self::TYPE_GAJI_DI_BAWAH_UMR,
        self::TYPE_KETERLAMBATAN_GAJI,
        self::TYPE_JAM_KERJA_BERLEBIH,
        self::TYPE_PEMUTUSAN_SEPIHAK,
        self::TYPE_PELECEHAN_DISKRIMINASI,
        self::TYPE_LAINNYA,
    ];

    protected $guarded = ['*'];

    protected $hidden = ['evidence_file', 'description', 'handling_notes'];

    protected function casts(): array
    {
        return ['version' => 'integer'];
    }

    public function jobseeker(): BelongsTo
    {
        return $this->belongsTo(JobseekerProfile::class, 'jobseeker_profile_id');
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(CompanyProfile::class, 'company_profile_id');
    }

    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by');
    }

    public function histories(): HasMany
    {
        return $this->hasMany(WorkerComplaintHistory::class, 'worker_complaint_id');
    }
}
