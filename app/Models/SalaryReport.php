<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * MODEL: SalaryReport (Tabel salary_reports)
 * Penanggung Jawab: Rifqi Ahmad Fauzy (Feature 2.4 - PBI 2.4.2: Melaporkan Pembayaran Gaji Pekerja)
 * Terhubung dengan:
 * - Rifqi Ahmad Fauzy (PBI 2.4.1): merujuk ke data pekerja resmi di tabel hired_workers
 * - Fadlan Rayhan Kevio (PBI 3.4.1 & 3.4.3): dibaca oleh Admin Pemerintah untuk pemantauan gaji & UMK
 * - Amirza Hasya Rahimi (PBI 3.5.1 & 3.5.2): dipakai untuk dashboard & evaluasi kepatuhan perusahaan
 */
class SalaryReport extends Model
{
    use HasFactory;

    public const CONFIRM_PENDING = 'pending';
    public const CONFIRM_SESUAI = 'sesuai';
    public const CONFIRM_TIDAK_SESUAI = 'tidak_sesuai';

    public const CONFIRMATION_LABELS = [
        self::CONFIRM_PENDING => 'Menunggu Konfirmasi',
        self::CONFIRM_SESUAI => 'Sesuai',
        self::CONFIRM_TIDAK_SESUAI => 'Tidak Sesuai',
    ];

    public const MONTH_NAMES = [
        1 => 'Januari',
        2 => 'Februari',
        3 => 'Maret',
        4 => 'April',
        5 => 'Mei',
        6 => 'Juni',
        7 => 'Juli',
        8 => 'Agustus',
        9 => 'September',
        10 => 'Oktober',
        11 => 'November',
        12 => 'Desember',
    ];

    protected $fillable = [
        'hired_worker_id',
        'company_profile_id',
        'period_month',
        'period_year',
        'reported_amount',
        'payment_date',
        'payment_proof_file',
        'worker_confirmation_status',
        'worker_confirmation_notes',
        'minimum_wage_snapshot',
    ];

    protected function casts(): array
    {
        return [
            'period_month' => 'integer',
            'period_year' => 'integer',
            'reported_amount' => 'decimal:2',
            'payment_date' => 'date',
            'minimum_wage_snapshot' => 'decimal:2',
        ];
    }

    // Relasi ke pekerja yang dibayarkan gajinya (PBI 2.4.1 - Rifqi)
    public function hiredWorker(): BelongsTo
    {
        return $this->belongsTo(HiredWorker::class, 'hired_worker_id');
    }

    // Relasi ke perusahaan pelapor (PBI 2.1.1 - Abyan)
    public function company(): BelongsTo
    {
        return $this->belongsTo(CompanyProfile::class, 'company_profile_id');
    }

    public function getPeriodLabelAttribute(): string
    {
        $monthName = self::MONTH_NAMES[$this->period_month] ?? (string) $this->period_month;

        return "{$monthName} {$this->period_year}";
    }

    public function getConfirmationLabelAttribute(): string
    {
        return self::CONFIRMATION_LABELS[$this->worker_confirmation_status] ?? ucfirst($this->worker_confirmation_status);
    }

    public function getConfirmationBadgeClassAttribute(): string
    {
        return match ($this->worker_confirmation_status) {
            self::CONFIRM_SESUAI => 'bg-success',
            self::CONFIRM_TIDAK_SESUAI => 'bg-danger',
            default => 'bg-warning text-dark',
        };
    }
}
