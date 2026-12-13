@extends('government.layouts.app')

@section('title', 'Detail Pengaduan - SIkERJA')

@section('content')
    @isset($conflictMessage)
        <h1 class="h3">Konflik penanganan pengaduan</h1>
        <p role="alert">{{ $conflictMessage }}</p>
        <a href="{{ $reloadUrl }}">Buka kembali detail pengaduan</a>
    @else
    <header class="mb-4">
        @if ($showComplaintListLink ?? false)
            <nav aria-label="Jejak navigasi">
                <ol class="breadcrumb">
                    <li class="breadcrumb-item"><a href="{{ route('government.worker-complaints.index') }}">Kembali ke daftar</a></li>
                    <li class="breadcrumb-item active" aria-current="page">Detail</li>
                </ol>
            </nav>
        @endif
        <h1 class="h3">Detail Pengaduan</h1>
        <p>Informasi pengaduan merupakan laporan yang memerlukan pemeriksaan lebih lanjut.</p>
    </header>

    <div class="row g-3">
        <div class="col-12 col-lg-7">
            <section class="card mb-3" aria-labelledby="complaint-identity-heading">
                <div class="card-body">
                    <h2 class="h5" id="complaint-identity-heading">Identitas pengaduan</h2>
                    <dl class="row mb-0">
                        @foreach ([
                            'Nomor tiket' => $complaint['ticket_number'],
                            'Perusahaan' => $complaint['company_name'],
                            'Jenis pengaduan' => $complaint['complaint_type_label'],
                            'Tanggal masuk' => $complaint['submitted_at'] ? substr($complaint['submitted_at'], 0, 10) : 'Tanggal belum tersedia',
                            'Status' => $complaint['status_label'],
                        ] as $label => $value)
                            <dt class="col-sm-5">{{ $label }}</dt>
                            <dd class="col-sm-7 text-break">{{ $value }}</dd>
                        @endforeach
                        @isset($complaint['reporter'])
                            <dt class="col-sm-5">Pelapor</dt>
                            <dd class="col-sm-7 text-break">{{ $complaint['reporter']['display_name'] }}</dd>
                        @endisset
                    </dl>
                </div>
            </section>
            @isset($complaint['description'])
                <section class="card mb-3" aria-labelledby="complaint-chronology-heading">
                    <div class="card-body">
                        <h2 class="h5" id="complaint-chronology-heading">Kronologi</h2>
                        <h3 class="h6 text-break">{{ $complaint['title'] }}</h3>
                        <p class="mb-0 text-break" style="white-space: pre-wrap">{{ $complaint['description'] }}</p>
                    </div>
                </section>
            @endisset
            @isset($complaint['evidence'])
                <section class="card" aria-labelledby="complaint-evidence-heading">
                    <div class="card-body">
                        <h2 class="h5" id="complaint-evidence-heading">Bukti pendukung</h2>
                        @switch($complaint['evidence']['state'])
                            @case('verified_reference')
                                <p>File akan diperiksa ketika unduhan diminta.</p>
                                <a class="btn btn-outline-primary" href="{{ $complaint['evidence']['url'] }}">Periksa dan unduh bukti</a>
                                @break
                            @case('absent')
                                <p class="mb-0">Belum ada referensi bukti.</p>
                                @break
                            @case('recorded_unverified')
                                <p class="mb-0">Referensi bukti tercatat dan belum terverifikasi.</p>
                                @break
                            @default
                                <p class="mb-0">Bukti pengaduan tidak tersedia.</p>
                        @endswitch
                    </div>
                </section>
            @endisset
        </div>
        <div class="col-12 col-lg-5">
            @isset($complaint['history'])
                <section class="card mb-3" aria-labelledby="complaint-history-heading">
                    <div class="card-body">
                        <h2 class="h5" id="complaint-history-heading">Riwayat penanganan</h2>
                        @php($history = $complaint['history'])
                        @if ($history->isEmpty())
                            @if ($history->total() === 0)
                                <p class="mb-0">Belum ada riwayat penanganan yang tercatat.</p>
                            @else
                                <p class="mb-0">Halaman riwayat di luar hasil. <a href="{{ $history->url(1) }}">Kembali ke halaman pertama</a></p>
                            @endif
                        @else
                            <ol class="list-group list-group-numbered mb-3">
                                @foreach ($history as $event)
                                    <li class="list-group-item">
                                        <strong>{{ match ($event['action_type']) {
                                            'status_changed' => 'Perubahan status',
                                            'note_added' => 'Catatan ditambahkan',
                                            default => 'Tindakan tidak dikenal',
                                        } }}</strong>
                                        @if ($event['action_type'] === 'status_changed')
                                            <p class="mb-1">{{ ucfirst(str_replace('_', ' ', $event['previous_status'] ?? 'Status tidak dikenal')) }}
                                                → {{ ucfirst(str_replace('_', ' ', $event['new_status'] ?? 'Status tidak dikenal')) }}</p>
                                        @endif
                                        <time class="d-block small" datetime="{{ $event['occurred_at'] }}">{{ str_replace(['T', 'Z'], [' ', ' UTC'], $event['occurred_at']) }}</time>
                                        @if (isset($event['handling_note']))
                                            <p class="mb-0 mt-2 text-break" style="white-space: pre-wrap">{{ $event['handling_note'] }}</p>
                                        @endif
                                    </li>
                                @endforeach
                            </ol>
                            @if ($history->hasPages())
                                <nav class="d-flex flex-wrap gap-2" aria-label="Halaman riwayat penanganan">
                                    @if ($history->previousPageUrl())
                                        <a href="{{ $history->previousPageUrl() }}" rel="prev">Riwayat sebelumnya</a>
                                    @endif
                                    <span>Halaman {{ $history->currentPage() }}</span>
                                    @if ($history->currentPage() < 10000 && $history->nextPageUrl())
                                        <a href="{{ $history->nextPageUrl() }}" rel="next">Riwayat berikutnya</a>
                                    @endif
                                </nav>
                            @endif
                        @endif
                    </div>
                </section>
            @endisset
            <section class="card mb-3" aria-labelledby="complaint-handling-heading">
                <div class="card-body">
                    <h2 class="h5" id="complaint-handling-heading">Penanganan pengaduan</h2>
                    @isset($complaint['actions'])
                        @php($actions = $complaint['actions'])
                        @if ($actions['allowed_next_statuses'])
                            <form method="post" action="{{ $handlingUrl }}" class="mb-3">
                                @csrf
                                @method('PATCH')
                                <input type="hidden" name="action" value="status_changed">
                                <input type="hidden" name="expected_version" value="{{ $actions['expected_version'] }}">
                                <label class="form-label" for="complaint-status-update">Status berikutnya</label>
                                <select class="form-select mb-2" id="complaint-status-update" name="new_status" required>
                                    <option value="">Pilih status</option>
                                    @foreach ($actions['allowed_next_statuses'] as $status)
                                        <option value="{{ $status }}">{{ ucfirst(str_replace('_', ' ', $status)) }}</option>
                                    @endforeach
                                </select>
                                <label class="form-label" for="complaint-status-note">Catatan perubahan status</label>
                                <textarea class="form-control mb-2" id="complaint-status-note" name="handling_note" maxlength="2000" rows="3" required></textarea>
                                <button class="btn btn-primary" type="submit">Simpan perubahan status</button>
                            </form>
                        @endif
                        @if ($actions['can_add_note'])
                            <form method="post" action="{{ $handlingUrl }}">
                                @csrf
                                @method('PATCH')
                                <input type="hidden" name="action" value="note_added">
                                <input type="hidden" name="expected_version" value="{{ $actions['expected_version'] }}">
                                <label class="form-label" for="complaint-note">Catatan tindak lanjut</label>
                                <textarea class="form-control mb-2" id="complaint-note" name="handling_note" maxlength="2000" rows="3" required></textarea>
                                <button class="btn btn-primary" type="submit">Simpan catatan</button>
                            </form>
                        @endif
                    @else
                    <p id="complaint-handling-help">{{ in_array($complaint['status'] ?? null, ['selesai', 'ditolak'], true)
                        ? 'Pengaduan telah mencapai status akhir.' : 'Kontrol penanganan belum tersedia.' }}</p>
                    <fieldset disabled aria-describedby="complaint-handling-help">
                        <legend class="visually-hidden">Kontrol tindak lanjut</legend>
                        <div class="mb-3">
                            <label class="form-label" for="complaint-next-status">Status berikutnya</label>
                            <select class="form-select" id="complaint-next-status"><option value="">Pilih status</option></select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="complaint-follow-up">Catatan tindak lanjut</label>
                            <textarea class="form-control" id="complaint-follow-up" rows="3"></textarea>
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="complaint-reason">Alasan tindakan</label>
                            <textarea class="form-control" id="complaint-reason" rows="3"></textarea>
                        </div>
                        <button type="button" class="btn btn-primary">Simpan tindak lanjut</button>
                    </fieldset>
                    @endisset
                </div>
            </section>
        </div>
    </div>
    @endisset
@endsection
