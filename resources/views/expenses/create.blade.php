@extends('layouts.app')

@section('title', 'Catat pengeluaran')
@section('heading', 'Catat pengeluaran')

@section('content')
    <div class="page-intro"><p class="muted">Pengajuan akan berstatus menunggu sampai diperiksa oleh tim keuangan.</p></div>
    <section class="panel form-panel">
        <form method="POST" action="{{ route('expenses.store') }}" enctype="multipart/form-data" class="form-stack">
            @csrf
            <div class="form-grid">
                <div class="field">
                    <label for="expense_category_id">Kategori pengeluaran <span class="required">*</span></label>
                    <select id="expense_category_id" name="expense_category_id" required>
                        <option value="">Pilih kategori</option>
                        @foreach ($categories as $category)
                            <option value="{{ $category->id }}" @selected(old('expense_category_id') == $category->id)>{{ $category->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="field">
                    <label for="equipment_id">Unit terkait <span class="optional">(opsional)</span></label>
                    <select id="equipment_id" name="equipment_id">
                        <option value="">Pengeluaran umum</option>
                        @foreach ($equipment as $unit)
                            <option value="{{ $unit->id }}" @selected(old('equipment_id') == $unit->id)>{{ $unit->code }} — {{ $unit->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="field">
                    <label for="amount">Jumlah (Rp) <span class="required">*</span></label>
                    <input id="amount" name="amount" type="number" min="1" step="1" value="{{ old('amount') }}" placeholder="Contoh: 250000" required>
                </div>
                <div class="field">
                    <label for="expense_date">Tanggal transaksi <span class="required">*</span></label>
                    <input id="expense_date" name="expense_date" type="date" max="{{ today()->toDateString() }}" value="{{ old('expense_date', today()->toDateString()) }}" required>
                </div>
                <div class="field field-full">
                    <label for="description">Keterangan <span class="required">*</span></label>
                    <textarea id="description" name="description" rows="4" maxlength="2000" placeholder="Jelaskan kebutuhan atau rincian pengeluaran..." required>{{ old('description') }}</textarea>
                </div>
                <div class="field field-full">
                    <label for="evidence">Foto nota / bukti transaksi <span class="optional">(wajib jika tersedia · JPG, PNG, WebP maks. 5 MB)</span></label>
                    <input id="evidence" name="evidence" type="file" accept="image/jpeg,image/png,image/webp">
                </div>
                <div class="field field-full">
                    <label for="evidence_missing_reason">Alasan tanpa foto bukti <span class="optional">(wajib jika tidak mengunggah foto)</span></label>
                    <textarea id="evidence_missing_reason" name="evidence_missing_reason" rows="2" maxlength="500" placeholder="Contoh: transaksi tunai di lokasi tanpa nota">{{ old('evidence_missing_reason') }}</textarea>
                </div>
            </div>
            <div class="form-actions"><a class="button button-quiet" href="{{ route('expenses.index') }}">Batal</a><button class="button button-primary" type="submit">Kirim untuk ditinjau <span>→</span></button></div>
        </form>
    </section>
@endsection
