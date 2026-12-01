@extends('layouts.app')

@section('title', 'Data unit')
@section('heading', 'Master unit alat')

@section('content')
    <div class="page-intro"><p class="muted">Daftarkan unit agar operator dapat menautkan aktivitas dan pengeluaran.</p></div>
    <section class="panel form-panel compact-panel">
        <h3>Tambah unit</h3>
        <form method="POST" action="{{ route('equipment.store') }}" class="form-stack">
            @csrf
            <div class="form-grid">
                <div class="field"><label for="code">Kode unit <span class="required">*</span></label><input id="code" name="code" value="{{ old('code') }}" maxlength="30" placeholder="Contoh: DT-01" required></div>
                <div class="field"><label for="name">Nama unit <span class="required">*</span></label><input id="name" name="name" value="{{ old('name') }}" maxlength="120" placeholder="Contoh: Dump Truck Hino" required></div>
                <div class="field"><label for="type">Jenis alat <span class="required">*</span></label><select id="type" name="type" required>@foreach ($types as $value => $label)<option value="{{ $value }}" @selected(old('type') === $value)>{{ $label }}</option>@endforeach</select></div>
                <div class="field"><label for="plate_number">Nomor polisi <span class="optional">(opsional)</span></label><input id="plate_number" name="plate_number" value="{{ old('plate_number') }}" maxlength="30" placeholder="Contoh: KT 1234 AB"></div>
            </div>
            <div class="form-actions"><button class="button button-primary" type="submit">Simpan unit <span>→</span></button></div>
        </form>
    </section>

    <section class="panel">
        <div class="panel-heading"><div><h3>Daftar unit</h3><p class="muted">{{ $equipment->total() }} unit terdaftar</p></div></div>
        @if ($equipment->isEmpty())
            <div class="empty-state"><span>⚙</span><strong>Belum ada unit</strong><p>Tambahkan unit pertama menggunakan formulir di atas.</p></div>
        @else
            <div class="table-wrap"><table>
                <thead><tr><th>Kode unit</th><th>Nama</th><th>Jenis</th><th>Nomor polisi</th><th>Status</th></tr></thead>
                <tbody>@foreach ($equipment as $unit)
                    <tr><td><strong>{{ $unit->code }}</strong></td><td>{{ $unit->name }}</td><td>{{ $types[$unit->type] ?? 'Lainnya' }}</td><td>{{ $unit->plate_number ?? '—' }}</td><td><span class="badge badge-approved">Aktif</span></td></tr>
                @endforeach</tbody>
            </table></div>
            <div class="pagination-wrap">{{ $equipment->links() }}</div>
        @endif
    </section>
@endsection
