@extends('layouts.app')

@section('title', 'Pratinjau import unit')
@section('heading', 'Pratinjau import unit')

@section('content')
    <div class="page-intro">
        <p class="muted">Periksa semua baris sebelum menyimpan. Jika ada kesalahan atau kode duplikat, perbaiki file lalu unggah ulang; tidak ada unit yang akan diimpor sebagian.</p>
    </div>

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
                            <th>Hour meter / servis</th>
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
                                    @if (($row['data']['service_interval_hours'] ?? null) !== null)
                                        · servis tiap {{ $row['data']['service_interval_hours'] }} jam
                                    @endif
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
