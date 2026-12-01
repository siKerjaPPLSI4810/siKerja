<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * MODEL: HiredWorker (Tabel hired_workers)
 * Penanggung Jawab: Rifqi Ahmad Fauzy (Feature 2.4 - PBI 2.4.1: Mencatat Data Pekerja yang Diterima)
 * Terhubung dengan:
 * - Abyan Sapta Ramadhan (PBI 2.3.3): mengambil kandidat berstatus 'diterima' dari job_applications
 * - Rifqi Ahmad Fauzy (PBI 2.4.2): menjadi induk data bagi pelaporan pembayaran gaji (salary_reports)
 */
class HiredWorker extends Model
{
    use HasFactory;

    public const STATUS_AKTIF = 'aktif';
    public const STATUS_CUTI = 'cuti';
    public const STATUS_SELESAI = 'selesai';
    public const STATUS_PHK = 'phk';

    public const STATUS_LABELS = [
        self::STATUS_AKTIF => 'Aktif Bekerja',
        self::STATUS_CUTI => 'Cuti',
        self::STATUS_SELESAI => 'Kontrak Selesai',
        self::STATUS_PHK => 'Berhenti / PHK',
    ];

    protected $fillable = [
        'company_profile_id',
        'jobseeker_profile_id',
        'job_application_id',
        'position',
        'agreed_salary',
        'start_date',
        'employment_status',
        'contract_file',
    ];

    protected function casts(): array
    {
        return [
            'agreed_salary' => 'decimal:2',
            'start_date' => 'date',
        ];
    }

    // Relasi ke profil perusahaan pemberi kerja (PBI 2.1.1 - Abyan)
    public function company(): BelongsTo
    {
        return $this->belongsTo(CompanyProfile::class, 'company_profile_id');
    }

    // Relasi ke profil pencari kerja yang diterima menjadi pekerja (PBI 1.1.2 - Bagaskoro)
    public function jobseeker(): BelongsTo
    {
        return $this->belongsTo(JobseekerProfile::class, 'jobseeker_profile_id');
    }

    // Relasi ke lamaran asal yang ditetapkan diterima + offering gaji (PBI 2.3.3 - Abyan)
    public function application(): BelongsTo
    {
        return $this->belongsTo(JobApplication::class, 'job_application_id');
    }

    // Relasi ke seluruh riwayat laporan pembayaran gaji pekerja ini (PBI 2.4.2 - Rifqi)
    public function salaryReports(): HasMany
    {
        return $this->hasMany(SalaryReport::class, 'hired_worker_id');
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUS_LABELS[$this->employment_status] ?? ucfirst($this->employment_status);
    }

    public function getStatusBadgeClassAttribute(): string
    {
        return match ($this->employment_status) {
            self::STATUS_AKTIF => 'bg-success',
            self::STATUS_CUTI => 'bg-warning text-dark',
            self::STATUS_SELESAI => 'bg-secondary',
            self::STATUS_PHK => 'bg-danger',
            default => 'bg-secondary',
        };
    }
}