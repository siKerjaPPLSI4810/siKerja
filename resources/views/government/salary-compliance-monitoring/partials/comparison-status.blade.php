@php
    [$label, $badge] = match ($status) {
        'below_standard' => ['Indikasi di bawah standar', 'text-bg-warning'],
        'equal_to_standard' => ['Nominal sama dengan standar', 'text-bg-success'],
        'above_standard' => ['Nominal di atas standar', 'text-bg-success'],
        'unavailable' => ['Tidak dapat dibandingkan', 'text-bg-secondary'],
        default => throw new \LogicException('Invalid salary presentation status.'),
    };
    $reasonLabels = [
        'missing_reported_amount' => 'Nominal laporan belum tersedia',
        'invalid_reported_amount' => 'Nominal laporan tidak valid',
        'duplicate_worker_period' => 'Terdapat beberapa laporan pada record kerja dan periode yang sama',
        'report_attribution_unavailable' => 'Data laporan belum dapat dipastikan',
        'missing_work_location' => 'Lokasi kerja belum tersedia',
        'ambiguous_work_location' => 'Lokasi pembanding belum dapat dipastikan',
        'unverified_location' => 'Lokasi kerja belum memenuhi syarat verifikasi',
        'minimum_wage_not_found' => 'Standar pembanding belum tersedia',
        'ambiguous_minimum_wage' => 'Standar pembanding belum dapat dipastikan',
        'invalid_minimum_wage' => 'Data standar pembanding tidak valid',
        'unverified_minimum_wage' => 'Standar pembanding belum terverifikasi',
        'minimum_wage_period_change' => 'Standar berubah dalam bulan laporan',
        'unsupported_wage_type' => 'Jenis standar belum didukung',
        'comparison_context_not_approved' => 'Konteks perbandingan belum disetujui',
        'unsupported_comparison_context' => 'Konteks perbandingan belum memenuhi ketentuan',
    ];
@endphp
<span class="badge {{ $badge }} text-wrap text-start" role="status">{{ $label }}</span>
@if ($reasons !== [])
    <ul class="small mb-0 mt-2 ps-3 text-break">
        @foreach ($reasons as $reason)
            <li>{{ $reasonLabels[$reason] ?? throw new \LogicException('Invalid salary presentation reason.') }}</li>
        @endforeach
    </ul>
@endif
