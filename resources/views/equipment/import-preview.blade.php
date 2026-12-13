@extends('layouts.app')

@section('title', 'Pratinjau import unit')
@section('heading', 'Pratinjau import unit')

@section('content')
    <div class="page-intro">
        <p class="muted">Periksa semua baris sebelum menyimpan. Jika ada kesalahan atau kode duplikat, perbaiki file lalu unggah ulang; tidak ada unit yang akan diimpor sebagian.</p>
    </div>

    <details class="panel finance-feature-guide" open>
        <summary class="finance-guide-summary">
            <span>
                <strong>Cara memeriksa pratinjau import</strong>
                <small>Periksa semua baris sampai tidak ada kesalahan atau kode duplikat.</small>
            </span>
            <span aria-hidden="true">⌄</span>
        </summary>
        <div class="finance-guide-steps">
            <div>
                <span>1</span>
                <p><strong>Periksa baris CSV</strong><small>Cocokkan kode, nama, jenis, nomor polisi, dan hour meter.</small></p>
            </div>
            <div>
                <span>2</span>
                <p><strong>Perbaiki baris bermasalah</strong><small>Unggah ulang file sebelum memakai tombol impor.</small></p>
            </div>
            <div>
                <span>3</span>
                <p><strong>Impor hanya jika valid</strong><small>Tombol impor tersedia jika semua baris siap disimpan.</small></p>
            </div>
        </div>
    </details>

    <section class="panel finance-shortcuts" aria-labelledby="import-preview-shortcuts-heading">
        <div class="panel-heading">
            <div>
                <h3 id="import-preview-shortcuts-heading">Shortcut import unit</h3>
                <p class="muted">Buka daftar unit atau unduh template lagi jika perlu.</p>
            </div>
        </div>
        <div class="finance-shortcut-grid">
            <a class="finance-shortcut" href="{{ route('equipment.index') }}">
                <span aria-hidden="true">UN</span>
                <span><strong>Daftar unit</strong><small>Kembali ke master unit</small></span>
                <span aria-hidden="true">›</span>
            </a>
            <a class="finance-shortcut" href="{{ route('equipment.import-template') }}">
                <span aria-hidden="true">CSV</span>
                <span><strong>Template CSV</strong><small>Unduh format impor terbaru</small></span>
                <span aria-hidden="true">›</span>
            </a>
        </div>
    </section>

    <details class="panel finance-feature-guide" open>
        <summary class="finance-guide-summary">
            <span>
                <strong>Cara memeriksa pratinjau import</strong>
                <small>Periksa semua baris sampai tidak ada kesalahan atau kode duplikat.</small>
            </span>
            <span aria-hidden="true">⌄</span>
        </summary>
        <div class="finance-guide-steps">
            <div>
                <span>1</span>
                <p><strong>Periksa baris CSV</strong><small>Cocokkan kode, nama, jenis, nomor polisi, dan hour meter.</small></p>
            </div>
            <div>
                <span>2</span>
                <p><strong>Perbaiki baris bermasalah</strong><small>Unggah ulang file sebelum memakai tombol impor.</small></p>
            </div>
            <div>
                <span>3</span>
                <p><strong>Impor hanya jika valid</strong><small>Tombol impor tersedia jika semua baris siap disimpan.</small></p>
            </div>
        </div>
    </details>

    <section class="panel finance-shortcuts" aria-labelledby="import-preview-shortcuts-heading">
        <div class="panel-heading">
            <div>
                <h3 id="import-preview-shortcuts-heading">Shortcut import unit</h3>
                <p class="muted">Buka daftar unit atau unduh template lagi jika perlu.</p>
            </div>
        </div>
        <div class="finance-shortcut-grid">
            <a class="finance-shortcut" href="{{ route('equipment.index') }}">
                <span aria-hidden="true">UN</span>
                <span><strong>Daftar unit</strong><small>Kembali ke master unit</small></span>
                <span aria-hidden="true">›</span>
            </a>
            <a class="finance-shortcut" href="{{ route('equipment.import-template') }}">
                <span aria-hidden="true">CSV</span>
                <span><strong>Template CSV</strong><small>Unduh format impor terbaru</small></span>
                <span aria-hidden="true">›</span>
            </a>
        </div>
    </section>

    @if ($generalErrors !== [])
        <div class="alert alert-error" role="alert">
            <ul>
                @foreach ($generalErrors as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <section class="panel">
        <div class="panel-heading">
            <div>
                <h3>Hasil pratinjau</h3>
                <p class="muted">{{ count($previewRows) }} baris data ditemukan</p>
            </div>
        </div>

        @if ($previewRows !== [])
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Baris CSV</th>
                            <th>Kode unit</th>
                            <th>Nama</th>
                            <th>Jenis alat</th>
                            <th>Nomor polisi</th>
                            <th>Hour meter</th>
                            <th>Hasil</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($previewRows as $row)
                            <tr>
                                <td>{{ $row['line'] }}</td>
                                <td>{{ $row['data']['code'] ?? '' }}</td>
                                <td>{{ $row['data']['name'] ?? '' }}</td>
                                <td>{{ $types[$row['data']['type'] ?? ''] ?? ($row['data']['type'] ?? '') }}</td>
                                <td>{{ $row['data']['plate_number'] ?? '—' }}</td>
                                <td>
                                    {{ ($row['data']['uses_hour_meter'] ?? '') === '1' ? 'Ya' : 'Tidak' }}
                                </td>
                                <td>
                                    @if ($row['errors'] !== [])
                                        <ul class="field-error">
                                            @foreach ($row['errors'] as $error)
                                                <li>{{ $error }}</li>
                                            @endforeach
                                        </ul>
                                    @else
                                        <span class="badge badge-approved">Siap diimpor</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        <div class="form-actions">
            <a class="button button-quiet" href="{{ route('equipment.index') }}">Kembali</a>
            @if ($previewToken !== null)
                <form method="POST" action="{{ route('equipment.import') }}">
                    @csrf
                    <input type="hidden" name="preview_token" value="{{ $previewToken }}">
                    <button class="button button-primary" type="submit">Impor {{ count($previewRows) }} unit <span>→</span></button>
                </form>
            @else
                <p class="form-hint">Perbaiki kesalahan di atas sebelum mengimpor.</p>
            @endif
        </div>
    </section>
@endsection
