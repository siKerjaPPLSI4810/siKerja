@php
    $qualityLabels = [
        'company_mismatch' => 'Ketidaksesuaian relasi perusahaan',
        'missing_worker_reference' => 'Referensi pekerja tidak tersedia',
        'duplicate_worker_period' => 'Laporan ganda untuk pekerja dan periode yang sama',
        'period_before_employment' => 'Periode laporan sebelum pekerja mulai bekerja',
        'unknown_confirmation' => 'Status konfirmasi tidak dikenali',
        'invalid_period' => 'Periode laporan tidak valid dan dapat memengaruhi penilaian snapshot',
    ];
    $visibleFlags = array_intersect_key($qualityLabels, array_flip($group['data_quality_flags']));
@endphp

@if ($visibleFlags !== [])
    <div class="small mt-2">
        @if ($policy->reviewEnabled && array_intersect(\App\Services\SalaryReportPopulationPolicy::REVIEW_FLAGS, array_keys($visibleFlags)))
            <span class="badge bg-warning text-dark">Perlu ditinjau</span>
        @endif
        <span class="fw-semibold">Kualitas data</span>
        <ul class="mb-0 ps-3">
            @foreach ($visibleFlags as $flag => $label)
                <li>
                    {{ $label }}
                    @if ($flag === 'duplicate_worker_period')
                        ({{ $group['recorded_report_count'] }} laporan untuk {{ $group['distinct_reported_worker_count'] }} record kerja)
                    @endif
                </li>
            @endforeach
        </ul>
    </div>
@endif
