<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MinimumWageBenchmark extends Model
{
    protected $fillable = [
        'wage_type', 'region_key', 'region_code_edition',
        'province_code', 'province_name', 'city_code', 'city_name', 'administrative_region_type',
        'year', 'amount', 'currency', 'amount_basis', 'effective_from', 'effective_until',
        'source_document_number', 'source_document_title', 'source_issuer', 'source_url',
        'source_locator', 'document_enacted_at', 'version', 'supersedes_id',
    ];

    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'amount' => 'decimal:2',
            'effective_from' => 'immutable_date',
            'effective_until' => 'immutable_date',
            'document_enacted_at' => 'immutable_date',
            'verified_at' => 'immutable_datetime',
            'version' => 'integer',
            'supersedes_id' => 'integer',
        ];
    }

    public function supersedes(): BelongsTo
    {
        return $this->belongsTo(self::class, 'supersedes_id');
    }
}
