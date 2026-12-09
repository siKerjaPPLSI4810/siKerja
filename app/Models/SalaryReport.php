<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Model SalaryReport (Tabel salary_reports) — Feature 2.4 / PBI 2.4.2.
 * untuk menyimpan laporan pembayaran gaji bulanan pekerja yang dilaporkan oleh perusahaan.
 * file ini berelasi dengan anggota: 
 * - PBI 2.4.1 (Rifqi): merujuk ke data pekerja resmi pada tabel hired_workers
 * - PBI 3.4.1 & 3.4.3 (Fadlan): dibaca oleh Admin Pemerintah untuk pemantauan gaji & UMK
 * - PBI 3.5.1 & 3.5.2 (Hasya): digunakan untuk dashboard & evaluasi kepatuhan perusahaan
 */
class SalaryReport extends Model
{
    use HasFactory;

    
    //Konstanta status konfirmasi penerimaan gaji dari pekerja.
    public const CONFIRM_PENDING = 'pending';
    public const CONFIRM_SESUAI = 'sesuai';
    public const CONFIRM_TIDAK_SESUAI = 'tidak_sesuai';

    
    //Pemetaan status konfirmasi pekerja ke label bahasa Indonesia.
    public const CONFIRMATION_LABELS = [
        self::CONFIRM_PENDING => 'Menunggu Konfirmasi',
        self::CONFIRM_SESUAI => 'Sesuai',
        self::CONFIRM_TIDAK_SESUAI => 'Tidak Sesuai',
    ];

    //Daftar nama bulan dalam bahasa Indonesia untuk tampilan periode gaji.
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
    
    //ini daftar kolom yang bisa diisi untuk model SalaryReport.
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


    //Casting tipe data periode, nominal gaji, tanggal bayar, dan snapshot UMK.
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

    //Relasi ke pekerja resmi yang dibayarkan gajinya (PBI 2.4.1 - Rifqi).
    public function hiredWorker(): BelongsTo
    {
        return $this->belongsTo(HiredWorker::class, 'hired_worker_id');
    }

    //Relasi ke profil perusahaan pelapor (PBI 2.1.1 - Abyan).
    public function company(): BelongsTo
    {
        return $this->belongsTo(CompanyProfile::class, 'company_profile_id');
    }

    //Accessor untuk menampilkan periode pembayaran gaji dalam format "Bulan Tahun".
    public function getPeriodLabelAttribute(): string
    {
        $monthName = self::MONTH_NAMES[$this->period_month] ?? (string) $this->period_month;

        return "{$monthName} {$this->period_year}";
    }

    //Accessor untuk menampilkan label status konfirmasi pekerja dalam bahasa Indonesia.
    public function getConfirmationLabelAttribute(): string
    {
        return self::CONFIRMATION_LABELS[$this->worker_confirmation_status] ?? ucfirst($this->worker_confirmation_status);
    }

    //Accessor untuk menentukan warna badge Bootstrap sesuai status konfirmasi pekerja.
    public function getConfirmationBadgeClassAttribute(): string
    {
        return match ($this->worker_confirmation_status) {
            self::CONFIRM_SESUAI => 'bg-success',
            self::CONFIRM_TIDAK_SESUAI => 'bg-danger',
            default => 'bg-warning text-dark',
        };
    }
}