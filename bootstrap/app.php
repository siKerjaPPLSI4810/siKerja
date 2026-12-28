<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

$isComplaintApi = static fn (Request $request): bool => $request->is(
    'pemerintah/api/pengaduan-pekerja', 'pemerintah/api/pengaduan-pekerja/*'
);
$isComplaintWeb = static fn (Request $request): bool => preg_match(
    '~\Apemerintah/pengaduan-pekerja(?:/[^/]+(?:/(?:bukti|penanganan))?)?\z~', $request->decodedPath()
) === 1;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) use ($isComplaintApi, $isComplaintWeb): void {
        $middleware->trimStrings(except: [$isComplaintApi, $isComplaintWeb]);

        $middleware->redirectGuestsTo(function (Request $request): string {
            if ($request->is('perusahaan*')) {
                return route('company.login');
            }

            return route('login');
        });
    })
    ->withExceptions(function (Exceptions $exceptions) use ($isComplaintApi, $isComplaintWeb): void {
        $salaryMonitoringPath = 'pemerintah/api/monitoring-laporan-gaji';
        $salaryCompliancePath = 'pemerintah/api/monitoring-kesesuaian-gaji';
        $salaryComplianceWebPath = 'pemerintah/monitoring-kesesuaian-gaji';
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => ! $isComplaintWeb($request) && ! $request->is($salaryComplianceWebPath)
                && ($isComplaintApi($request) || $request->is($salaryMonitoringPath, $salaryCompliancePath, 'api/*', 'pemerintah/api/pemeriksaan-perusahaan', 'pemerintah/api/pemeriksaan-perusahaan/*', 'pemerintah/api/status-verifikasi-perusahaan', 'pemerintah/api/status-verifikasi-perusahaan/*', 'pemerintah/api/pemeriksaan-lowongan', 'pemerintah/api/pemeriksaan-lowongan/*', 'pemerintah/api/monitoring-lowongan', 'pemerintah/api/monitoring-lowongan/*') || $request->expectsJson()),
        );
        $exceptions->render(function (ValidationException $error, Request $request) use ($isComplaintWeb) {
            if ($isComplaintWeb($request)) {
                // Avoid the default HTML validation redirect and input flash.
                return response('', 422);
            }
        });
        $exceptions->report(function (Throwable $error) use ($isComplaintApi, $isComplaintWeb, $salaryCompliancePath, $salaryComplianceWebPath) {
            if (app()->bound('request') && ($isComplaintApi(request()) || $isComplaintWeb(request()))) {
                $event = $isComplaintApi(request()) ? 'worker_complaint_monitoring_failed' : 'worker_complaint_web_failed';
                Log::error($event, ['category' => match (true) {
                    $error instanceof PDOException => 'database',
                    $error instanceof UnexpectedValueException => 'contract',
                    default => 'internal',
                }]);

                return false;
            }

            if (app()->bound('request') && request()->is($salaryCompliancePath, $salaryComplianceWebPath)) {
                $event = request()->is($salaryComplianceWebPath)
                    ? 'salary_compliance_monitoring_web_failed' : 'salary_compliance_monitoring_failed';
                Log::error($event, ['exception_type' => $error::class]);

                return false;
            }
        });
        $exceptions->respond(function (\Symfony\Component\HttpFoundation\Response $response, Throwable $error) use ($isComplaintApi, $isComplaintWeb, $salaryMonitoringPath, $salaryCompliancePath, $salaryComplianceWebPath) {
            $request = request();
            $status = $response->getStatusCode();
            $complaintConflict = 'Data pengaduan telah berubah atau tidak dapat diperbarui dengan versi tersebut. Silakan buka kembali detail pengaduan.';

            if ($isComplaintWeb($request)) {
                if ($response->isRedirect() && $error instanceof \Illuminate\Auth\AuthenticationException) {
                    redirect()->setIntendedUrl(route('government.worker-complaints.index'));
                    $response->headers->set('Cache-Control', 'private, no-store');

                    return $response;
                }

                if ($status === 409 && $request->routeIs('government.worker-complaints.update')) {
                    return response()->view('government.worker-complaints.show', [
                        'conflictMessage' => $complaintConflict,
                        'reloadUrl' => route('government.worker-complaints.show', ['complaint' => $request->route('complaint')]),
                        'showComplaintListLink' => false,
                    ], 409, ['Cache-Control' => 'private, no-store', 'Content-Type' => 'text/html; charset=UTF-8']);
                }

                return response()->view('government.worker-complaints.error', [
                    'message' => match ($status) {
                        403 => 'Akses pengaduan ditolak.',
                        404 => str_ends_with($request->decodedPath(), '/bukti') && substr_count($request->decodedPath(), '/') === 3
                            ? 'Bukti pengaduan tidak tersedia.' : 'Data pengaduan tidak ditemukan.',
                        405 => 'Metode permintaan tidak diizinkan.',
                        419 => 'Sesi formulir tidak valid. Silakan muat ulang halaman.',
                        422 => 'Parameter permintaan tidak valid.',
                        503 => 'Layanan pengaduan belum tersedia.',
                        default => 'Data pengaduan gagal dimuat.',
                    },
                ], $status, ['Cache-Control' => 'private, no-store', 'Content-Type' => 'text/html; charset=UTF-8']
                    + ($status === 405 ? ['Allow' => $response->headers->get('Allow')] : []));
            }

            if ($isComplaintApi($request)) {
                $errors = [];
                if ($status === 422 && $error instanceof ValidationException) {
                    $validationErrors = $error->errors();
                    foreach (['q', 'status', 'complaint_type', 'page', 'per_page', 'history_page', 'filters',
                        'action', 'expected_version', 'new_status', 'handling_note', 'request'] as $field) {
                        if (array_key_exists($field, $validationErrors)) {
                            $errors[$field] = ['Parameter tidak valid.'];
                        }
                    }
                }

                return response()->json([
                    'message' => match ($status) {
                        401 => 'Autentikasi diperlukan.',
                        403 => 'Akses pengaduan ditolak.',
                        404 => 'Data pengaduan tidak ditemukan.',
                        405 => 'Metode permintaan tidak diizinkan.',
                        409 => $complaintConflict,
                        419 => 'Sesi formulir tidak valid. Silakan muat ulang halaman.',
                        422 => 'Parameter permintaan tidak valid.',
                        503 => 'Layanan pengaduan belum tersedia.',
                        default => 'Data pengaduan gagal dimuat.',
                    },
                    'errors' => (object) $errors,
                ], $status, ['Cache-Control' => 'private, no-store']
                    + ($status === 405 ? ['Allow' => $response->headers->get('Allow')] : []));
            }

            if ($request->is($salaryComplianceWebPath)) {
                if ($response->isRedirect() || ($error instanceof HttpResponseException && in_array($status, [200, 422], true))) {
                    $response->headers->set('Cache-Control', 'private, no-store');

                    return $response;
                }

                return response()->view('government.salary-compliance-monitoring.error', [
                    'message' => match ($status) {
                        403 => 'Akses pemantauan kesesuaian gaji ditolak.',
                        503 => 'Data pemantauan belum dapat dimuat. Coba lagi.',
                        default => 'Data pemantauan kesesuaian gaji gagal dimuat.',
                    },
                    'retry' => $status >= 500,
                ], $status, ['Cache-Control' => 'private, no-store']
                    + ($status === 405 ? ['Allow' => $response->headers->get('Allow')] : []));
            }

            if ($request->is($salaryCompliancePath)) {
                $body = $status === 422 ? json_decode($response->getContent(), true) : [];

                return response()->json([
                    'message' => match ($status) {
                        401 => 'Autentikasi diperlukan.',
                        403 => 'Akses monitoring kesesuaian gaji ditolak.',
                        405 => 'Metode permintaan tidak diizinkan.',
                        422 => 'Parameter permintaan tidak valid.',
                        503 => 'Layanan monitoring kesesuaian gaji belum tersedia.',
                        default => 'Data monitoring kesesuaian gaji gagal dimuat.',
                    },
                    'errors' => (object) ($body['errors'] ?? []),
                ], $status, ['Cache-Control' => 'private, no-store']
                    + ($status === 405 ? ['Allow' => $response->headers->get('Allow')] : []));
            }

            if ($request->is($salaryMonitoringPath)) {
                $body = $status === 422 ? json_decode($response->getContent(), true) : [];

                return response()->json([
                    'message' => match ($status) {
                        401 => 'Autentikasi diperlukan.',
                        403 => 'Akses hanya untuk Admin Pemerintah aktif.',
                        404 => 'Data tidak ditemukan.',
                        405 => 'Metode permintaan tidak diizinkan.',
                        422 => 'Parameter permintaan tidak valid.',
                        default => 'Data laporan gagal dimuat.',
                    },
                    'errors' => (object) ($body['errors'] ?? []),
                ], $status, ['Cache-Control' => 'no-store, private']
                    + ($status === 405 ? ['Allow' => $response->headers->get('Allow')] : []));
            }

            if (($request->is('pemerintah/api/pemeriksaan-perusahaan', 'pemerintah/api/pemeriksaan-perusahaan/*', 'pemerintah/api/status-verifikasi-perusahaan', 'pemerintah/api/status-verifikasi-perusahaan/*', 'pemerintah/api/pemeriksaan-lowongan', 'pemerintah/api/pemeriksaan-lowongan/*', 'pemerintah/api/monitoring-lowongan', 'pemerintah/api/monitoring-lowongan/*')
                    || ($request->is('pemerintah/pemeriksaan-perusahaan/*/hasil') && $request->expectsJson()))
                && in_array($status, [401, 403, 404, 409, 422], true)) {
                $body = json_decode($response->getContent(), true);

                return response()->json([
                    'message' => match ($status) {
                        401 => 'Autentikasi diperlukan.',
                        403 => 'Akses hanya untuk Admin Pemerintah aktif.',
                        404 => 'Data tidak ditemukan.',
                        409 => 'Data berubah atau keputusan final sudah tersimpan. Muat ulang dan periksa kembali.',
                        422 => 'Parameter permintaan tidak valid.',
                    },
                    'errors' => $status === 422 ? (object) ($body['errors'] ?? []) : (object) [],
                ], $status, ['Cache-Control' => 'no-store, private']);
            }

            return $response;
        });
    })->create();
