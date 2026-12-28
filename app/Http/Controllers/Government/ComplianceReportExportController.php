<?php

namespace App\Http\Controllers\Government;

use App\Http\Controllers\Controller;
use App\Http\Requests\Government\ComplianceReportRequest;
use App\Services\ComplianceEvaluationService;
use App\Services\ComplianceReportService;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ComplianceReportExportController extends Controller
{
    private const VERIFICATION_LABELS = [
        'verified' => 'Terverifikasi',
        'pending' => 'Menunggu',
        'rejected' => 'Ditolak',
    ];

    private const HEADERS = [
        'Periode', 'Perusahaan', 'Provinsi', 'Status verifikasi', 'Lowongan aktif', 'Lowongan ditolak',
        'Pekerja aktif', 'Pekerja sudah dilaporkan', 'Jumlah laporan gaji', 'Konfirmasi tidak sesuai',
        'Pengaduan belum selesai', 'Jumlah temuan', 'Temuan', 'Hasil evaluasi',
    ];

    /**
     * PBI 3.5.2 - Sub-task 3.5.2.5: ekspor laporan kepatuhan ke CSV dengan filter yang sama dengan halaman.
     * Pemisah titik koma (;) dan BOM UTF-8 dipakai agar file langsung terbaca rapi di Excel berbahasa Indonesia.
     */
    public function __invoke(ComplianceReportRequest $request, ComplianceReportService $service): StreamedResponse
    {
        $period = $request->period();
        $report = $service->report($request->period(), $request->filters());
        $fileName = sprintf('laporan-kepatuhan-%04d-%02d.csv', $period['year'], $period['month']);

        return response()->streamDownload(function () use ($report): void {
            $output = fopen('php://output', 'w');
            fwrite($output, "\xEF\xBB\xBF");

            fputcsv($output, self::HEADERS, ';');

            foreach ($report['companies'] as $company) {
                fputcsv($output, array_map($this->safeCell(...), $this->row($report['period']['label'], $company)), ';');
            }

            fclose($output);
        }, $fileName, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    /**
     * Isi satu baris CSV, dengan urutan yang sama dengan HEADERS.
     *
     * @param  array<string, mixed>  $company
     * @return list<int|string>
     */
    private function row(string $periodLabel, array $company): array
    {
        $evaluation = $company['evaluation'];
        $findings = array_map(
            fn (string $finding): string => ComplianceEvaluationService::FINDINGS[$finding]['label'] ?? $finding,
            $evaluation['findings']
        );

        return [
            $periodLabel,
            $company['company_name'],
            $company['province'] ?? '',
            self::VERIFICATION_LABELS[$company['verification_status']] ?? 'Tidak diketahui',
            $company['active_jobs'],
            $company['rejected_jobs'],
            $company['active_workers'],
            $company['active_workers'] - $company['unreported_workers'],
            $company['salary_reports'],
            $company['disputed_reports'],
            $company['open_complaints'],
            $evaluation['finding_count'],
            implode(', ', $findings),
            $evaluation['result_label'],
        ];
    }

    /**
     * Mencegah teks yang diawali =, +, -, atau @ dibaca sebagai rumus oleh Excel (CSV injection).
     */
    private function safeCell(mixed $value): string|int
    {
        if (is_int($value)) {
            return $value;
        }

        $text = (string) $value;

        return preg_match('/^[=+\-@\t\r]/', $text) === 1 ? "'".$text : $text;
    }
}
