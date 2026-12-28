@extends('government.layouts.app')

@section('title', 'Pemantauan Kesesuaian Gaji - SIkERJA')

@section('content')
    @php
        $disabled = $dataState === 'disabled';
        $filters = $filters ?? [];
        $money = \App\Support\SalaryComplianceMoneyFormatter::class;
    @endphp
    <header class="mb-4">
        <h1 class="h3">Pemantauan Kesesuaian Gaji</h1>
        <p class="text-muted mb-0">Pantau perbandingan nominal gaji yang dilaporkan dengan standar pembanding berdasarkan lokasi dan periode.</p>
    </header>

    <div class="alert alert-info" role="note">
        Hasil menunjukkan perbandingan numerik antara gaji yang dilaporkan dan standar pembanding. Hasil bukan keputusan pelanggaran.
        Standar pembanding menggunakan benchmark umum UMP/UMK.
    </div>

    <section class="card mb-4" aria-labelledby="salary-compliance-filters-heading">
        <div class="card-body">
            <h2 class="h5" id="salary-compliance-filters-heading">Filter perbandingan</h2>
            <p class="text-muted small" id="salary-compliance-filter-help">Filter provinsi, kabupaten/kota, dan status perbandingan belum tersedia.</p>
            <form method="GET" action="{{ route('government.salary-compliance-monitoring.index') }}">
            <fieldset @disabled($disabled) aria-describedby="salary-compliance-filter-help">
                <legend class="visually-hidden">Filter perusahaan, lokasi, periode, dan status</legend>
                <div class="row g-3">
                    <div class="col-12 col-sm-6 col-lg-4">
                        <label for="salary-compliance-company" class="form-label">Nama perusahaan</label>
                        <input type="search" id="salary-compliance-company" name="q" maxlength="255"
                            class="form-control @error('q') is-invalid @enderror" value="{{ $filters['q'] ?? '' }}"
                            @error('q') aria-invalid="true" aria-describedby="salary-compliance-q-error" @enderror>
                        @error('q') <div class="invalid-feedback" id="salary-compliance-q-error">{{ $message }}</div> @enderror
                    </div>
                    @foreach ([
                        'period_month' => ['Bulan laporan', 'Semua bulan', \App\Models\SalaryReport::MONTH_NAMES],
                        'period_year' => ['Tahun laporan', 'Semua tahun', array_combine(range(2035, 2020), range(2035, 2020))],
                    ] as $field => [$label, $placeholder, $options])
                        <div class="col-12 col-sm-6 col-lg-4">
                            <label for="salary-compliance-{{ $field }}" class="form-label">{{ $label }}</label>
                            <select id="salary-compliance-{{ $field }}" name="{{ $field }}"
                                class="form-select @error($field) is-invalid @enderror"
                                @error($field) aria-invalid="true" aria-describedby="salary-compliance-{{ $field }}-error" @enderror>
                                <option value="">{{ $placeholder }}</option>
                                @unless ($disabled)
                                    @foreach ($options as $value => $name)
                                        <option value="{{ $value }}" @selected((string) ($filters[$field] ?? '') === (string) $value)>{{ $name }}</option>
                                    @endforeach
                                @endunless
                            </select>
                            @error($field) <div class="invalid-feedback" id="salary-compliance-{{ $field }}-error">{{ $message }}</div> @enderror
                        </div>
                    @endforeach
                    @foreach ([
                        'province' => ['Provinsi', 'Semua provinsi'],
                        'city' => ['Kabupaten/Kota', 'Semua wilayah'],
                        'comparison_status' => ['Status perbandingan', 'Semua status'],
                    ] as $field => [$label, $placeholder])
                        <div class="col-12 col-sm-6 col-lg-4">
                            <label for="salary-compliance-{{ $field }}" class="form-label">{{ $label }}</label>
                            <select id="salary-compliance-{{ $field }}" class="form-select" disabled>
                                <option value="">{{ $placeholder }}</option>
                            </select>
                        </div>
                    @endforeach
                    <div class="col-12 d-flex flex-wrap gap-2">
                        @isset($filters['per_page'])
                            <input type="hidden" name="per_page" value="{{ $filters['per_page'] }}">
                        @endisset
                        <button type="submit" class="btn btn-primary">Terapkan filter</button>
                        @if ($disabled)
                            <button type="button" class="btn btn-outline-secondary">Reset filter</button>
                        @else
                            <a href="{{ route('government.salary-compliance-monitoring.index') }}" class="btn btn-outline-secondary">Reset filter</a>
                        @endif
                    </div>
                </div>
            </fieldset>
            </form>
        </div>
    </section>

    @unless ($dataState === 'invalid')
    <section class="card" aria-labelledby="salary-compliance-table-heading">
        <div class="card-header">
            <h2 class="h5 mb-0" id="salary-compliance-table-heading">Hasil perbandingan</h2>
        </div>
        @if ($dataState === 'all_unavailable')
            <p class="small text-muted px-3 pt-3 mb-2">Kelompok pada halaman ini belum dapat dibandingkan.</p>
        @endif
        <div class="table-responsive focus-ring" role="region" aria-labelledby="salary-compliance-table-heading" tabindex="0">
            <table class="table align-middle mb-0">
                <caption class="visually-hidden">Perbandingan gaji yang dilaporkan dengan standar pembanding per lokasi dan periode.</caption>
                <thead class="table-light">
                    <tr>
                        <th scope="col">Perusahaan</th>
                        <th scope="col">Lokasi pembanding</th>
                        <th scope="col">Periode laporan</th>
                        <th scope="col" class="text-end">Gaji dilaporkan</th>
                        <th scope="col" class="text-end">Standar pembanding</th>
                        <th scope="col" class="text-end">Selisih nominal</th>
                        <th scope="col">Status dan keterangan</th>
                    </tr>
                </thead>
                <tbody>
                    @if (in_array($dataState, ['disabled', 'empty', 'no_results', 'page_out_of_range'], true))
                        <tr>
                            <td colspan="7" class="p-3">
                                <p class="fw-semibold mb-0">{{ match ($dataState) {
                                    'disabled' => 'Pemantauan kesesuaian gaji belum tersedia.',
                                    'empty' => 'Belum ada laporan gaji dalam cakupan akses Anda.',
                                    'no_results' => 'Tidak ada laporan yang cocok dengan filter.',
                                    'page_out_of_range' => 'Halaman ini tidak tersedia.',
                                } }}</p>
                                @if ($dataState === 'page_out_of_range')
                                    <a href="{{ $firstPageUrl }}">Kembali ke halaman pertama</a>
                                @endif
                            </td>
                        </tr>
                    @else
                        @foreach ($groups as $group)
                            @php
                                $location = $group['comparison_location'];
                                $reference = $group['standard_source_reference'];
                                $interval = $group['standard_effective_period'];
                            @endphp
                            <tr>
                                <th scope="row" class="text-break">{{ $group['company_name'] }}</th>
                                <td>
                                    @if ($location === null)
                                        <span aria-hidden="true">—</span><span class="visually-hidden">Belum tersedia</span>
                                    @elseif ($location['administrative_region_type'] === 'province')
                                        Provinsi {{ $location['province_code'] }}
                                    @else
                                        {{ $location['administrative_region_type'] === 'city' ? 'Kota' : 'Kabupaten' }} {{ $location['city_code'] }},
                                        Provinsi {{ $location['province_code'] }}
                                    @endif
                                </td>
                                <td class="text-nowrap">{{ $group['period_label'] }}</td>
                                <td class="text-end text-nowrap">
                                    @if ($group['reported_amount'] === null)
                                        <span aria-hidden="true">—</span><span class="visually-hidden">Belum tersedia</span>
                                    @else
                                        {{ $money::format($group['reported_amount'], $group['currency']) }}
                                    @endif
                                </td>
                                <td class="text-end">
                                    @if ($group['minimum_wage_amount'] === null)
                                        <span aria-hidden="true">—</span><span class="visually-hidden">Belum tersedia</span>
                                    @else
                                        <span class="text-nowrap">{{ $group['wage_type'] }} {{ $money::format($group['minimum_wage_amount'], $group['currency']) }}</span>
                                        @if ($reference !== null)
                                            <details class="small text-break">
                                                <summary>{{ $reference['document_number'] }}</summary>
                                                <div>{{ $reference['issuer'] }} · {{ $reference['locator'] }}</div>
                                                @if ($interval !== null)
                                                    <div>Mulai {{ $interval['from'] }}, sebelum {{ $interval['until'] }}</div>
                                                @endif
                                            </details>
                                        @endif
                                    @endif
                                </td>
                                <td class="text-end text-nowrap">
                                    @if ($group['difference_amount'] === null)
                                        <span aria-hidden="true">—</span><span class="visually-hidden">Belum tersedia</span>
                                    @else
                                        {{ $money::format($group['difference_amount'], $group['currency'], true) }}
                                    @endif
                                </td>
                                <td>@include('government.salary-compliance-monitoring.partials.comparison-status', ['status' => $group['comparison_status'], 'reasons' => $group['reason_codes']])</td>
                            </tr>
                        @endforeach
                    @endif
                </tbody>
            </table>
        </div>
        @isset($groups)
            <div class="card-footer">
                <p class="small mb-2">Total dalam cakupan: {{ $groups->total() }} kelompok</p>
                @if ($dataState !== 'page_out_of_range')
                    {{ $groups->links('pagination::bootstrap-5') }}
                @endif
            </div>
        @endisset
    </section>
    @endunless
@endsection
