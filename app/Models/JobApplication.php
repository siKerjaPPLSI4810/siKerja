<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class JobApplication extends Model
{
    use HasFactory;

    public const STATUS_TERKIRIM = 'terkirim';

    public const STATUS_REVIEW = 'review';

    public const STATUS_WAWANCARA = 'wawancara';

    public const STATUS_OFFERING = 'offering';

    public const STATUS_DITERIMA = 'diterima';

    public const STATUS_DITOLAK = 'ditolak';

    public const STATUS_LABELS = [
        self::STATUS_TERKIRIM => 'Terkirim',
        self::STATUS_REVIEW => 'Dalam Peninjauan',
        self::STATUS_WAWANCARA => 'Wawancara',
        self::STATUS_OFFERING => 'Penawaran',
        self::STATUS_DITERIMA => 'Diterima',
        self::STATUS_DITOLAK => 'Ditolak',
    ];

    public const SELECTION_STATUSES = [
        self::STATUS_TERKIRIM,
        self::STATUS_REVIEW,
        self::STATUS_WAWANCARA,
        self::STATUS_OFFERING,
        self::STATUS_DITOLAK,
    ];

    protected $fillable = [
        'job_posting_id',
        'jobseeker_profile_id',
        'status',
        'offered_salary',
        'applicant_notes',
        'applied_at',
    ];

    protected function casts(): array
    {
        return [
            'applied_at' => 'datetime',
            'offered_salary' => 'decimal:2',
        ];
    }

    public function jobPosting(): BelongsTo
    {
        return $this->belongsTo(JobPosting::class);
    }

    // Relasi Feature 2.4 (PBI 2.4.1 & 2.4.2 - Rifqi Ahmad Fauzy)
    public function hiredWorkers(): HasMany
    {
        return $this->hasMany(HiredWorker::class, 'company_profile_id');
    }

    public function salaryReports(): HasMany
    {
        return $this->hasMany(SalaryReport::class, 'company_profile_id');
    }

    public function jobseeker(): BelongsTo
    {
        return $this->belongsTo(JobseekerProfile::class, 'jobseeker_profile_id');
    }

    // Relasi ke catatan pekerja resmi jika kandidat diterima sudah dicatat (PBI 2.4.1 - Rifqi)
    public function hiredWorker(): HasOne
    {
        return $this->hasOne(HiredWorker::class, 'job_application_id');
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUS_LABELS[$this->status] ?? $this->status;
    }

    public function getStatusBadgeClassAttribute(): string
    {
        return match ($this->status) {
            self::STATUS_REVIEW => 'bg-info text-dark',
            self::STATUS_WAWANCARA => 'bg-warning text-dark',
            self::STATUS_OFFERING => 'bg-primary',
            self::STATUS_DITERIMA => 'bg-success',
            self::STATUS_DITOLAK => 'bg-danger',
            default => 'bg-secondary',
        };
    }

    public function getStatusAlertClassAttribute(): string
    {
        return match ($this->status) {
            self::STATUS_REVIEW => 'alert-info',
            self::STATUS_WAWANCARA => 'alert-warning',
            self::STATUS_OFFERING => 'alert-primary',
            self::STATUS_DITERIMA => 'alert-success',
            self::STATUS_DITOLAK => 'alert-danger',
            default => 'alert-secondary',
        };
    }

    #[Scope]
    protected function forUser(Builder $query, User $user): void
    {
        $query->whereHas('jobseeker', fn (Builder $profile) => $profile->where('user_id', $user->id));
    }

    #[Scope]
    protected function forCompany(Builder $query, CompanyProfile $company): void
    {
        $query->whereHas('jobPosting', fn (Builder $job) => $job->where('company_profile_id', $company->id));
    }
}
