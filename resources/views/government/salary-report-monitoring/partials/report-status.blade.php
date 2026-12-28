@php
    [$label, $badgeClass] = match ($status) {
        'recorded' => ['Laporan tercatat', 'bg-success'],
        'not_recorded' => ['Laporan belum tercatat', 'bg-warning text-dark'],
        default => ['Status tidak tersedia', 'bg-secondary'],
    };
@endphp

<span class="badge {{ $badgeClass }} text-wrap">{{ $label }}</span>
