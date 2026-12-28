<div class="col-12 col-md-6">
    <label for="salary-report-scope" class="form-label">Cakupan monitoring</label>
    <select class="form-select @error('population_scope') is-invalid @enderror" id="salary-report-scope" name="population_scope" aria-describedby="salary-report-scope-help @error('population_scope') salary-report-scope-error @enderror" @error('population_scope') aria-invalid="true" @enderror>
        <option value="existing_reports">Laporan aktual</option>
        <option value="current_snapshot" @selected(($filters['population_scope'] ?? null) === 'current_snapshot')>Snapshot record kerja aktif</option>
    </select>
    <div class="form-text" id="salary-report-scope-help">
        Snapshot hanya tersedia untuk periode berjalan. Pilih bulan dan tahun {{ \App\Models\SalaryReport::MONTH_NAMES[$policy->asOf->month] }} {{ $policy->asOf->year }} (WIB).
    </div>
    @error('population_scope') <div class="invalid-feedback" id="salary-report-scope-error">{{ $message }}</div> @enderror
</div>

@if (($filters['population_scope'] ?? null) === 'current_snapshot' && $policy->supportsSnapshot($filters['period_month'], $filters['period_year']))
    <div class="col-12 col-md-6">
        <label for="salary-report-status" class="form-label">Status laporan</label>
        <select class="form-select @error('report_status') is-invalid @enderror" id="salary-report-status" name="report_status" aria-describedby="salary-report-status-help @error('report_status') salary-report-status-error @enderror" @error('report_status') aria-invalid="true" @enderror>
            @foreach (\App\Services\SalaryReportPopulationPolicy::STATUS_LABELS as $value => $label)
                <option value="{{ $value }}" @selected(($filters['report_status'] ?? 'recorded') === $value)>{{ $label }}</option>
            @endforeach
        </select>
        <div class="form-text" id="salary-report-status-help">Pilih Laporan tercatat saat kembali ke cakupan laporan aktual, atau gunakan Reset filter.</div>
        @error('report_status') <div class="invalid-feedback" id="salary-report-status-error">{{ $message }}</div> @enderror
    </div>
@endif
