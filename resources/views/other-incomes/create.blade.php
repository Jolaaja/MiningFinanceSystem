@extends('layouts.app')

@section('title', 'Catat pemasukan lain')
@section('heading', 'Catat pemasukan lain')

@section('content')
    <div class="page-intro">
        <p class="muted">Gunakan formulir ini hanya untuk uang masuk yang tidak terkait pembayaran pesanan pelanggan. Setiap transaksi wajib memiliki foto bukti.</p>
    </div>

    <details class="panel finance-feature-guide" open>
        <summary class="finance-guide-summary">
            <span>
                <strong>Cara mencatat pemasukan lain</strong>
                <small>Pilih jenis, lengkapi rincian, unggah bukti, lalu tunggu tinjauan Keuangan.</small>
            </span>
            <span aria-hidden="true">⌄</span>
        </summary>
        <div class="finance-guide-steps">
            <div>
                <span>1</span>
                <p><strong>Pilih jenis dan asal</strong><small>Gunakan jenis yang benar dan jelaskan asal penerimaan.</small></p>
            </div>
            <div>
                <span>2</span>
                <p><strong>Lengkapi nominal</strong><small>Isi pihak penerima, tanggal, jumlah, dan keterangan dengan tepat.</small></p>
            </div>
            <div>
                <span>3</span>
                <p><strong>Unggah bukti</strong><small>Bukti wajib agar Keuangan dapat menyetujui atau menolak dengan jelas.</small></p>
            </div>
        </div>
    </details>

    <section class="panel finance-shortcuts" aria-labelledby="other-income-create-shortcuts-heading">
        <div class="panel-heading">
            <div>
                <h3 id="other-income-create-shortcuts-heading">Shortcut pemasukan lainnya</h3>
                <p class="muted">Buka daftar status atau catatan yang sudah diajukan.</p>
            </div>
        </div>
        <div class="finance-shortcut-grid">
            <a class="finance-shortcut" href="{{ route('other-incomes.index') }}">
                <span aria-hidden="true">ALL</span>
                <span><strong>Semua pemasukan</strong><small>Lihat status semua catatan</small></span>
                <span aria-hidden="true">›</span>
            </a>
            <a class="finance-shortcut" href="{{ route('other-incomes.index', ['status' => 'pending']) }}">
                <span aria-hidden="true">◷</span>
                <span><strong>Menunggu tinjauan</strong><small>Periksa catatan yang belum diputuskan</small></span>
                <span aria-hidden="true">›</span>
            </a>
            <a class="finance-shortcut" href="{{ route('other-incomes.index', ['status' => 'rejected']) }}">
                <span aria-hidden="true">×</span>
                <span><strong>Yang ditolak</strong><small>Buat catatan baru dengan nomor PM lama</small></span>
                <span aria-hidden="true">›</span>
            </a>
        </div>
    </section>

    <section class="panel form-panel">
        <form method="POST" action="{{ route('other-incomes.store') }}" enctype="multipart/form-data" class="form-stack">
            @csrf
            <div class="form-grid">
                <div class="field">
                    <label for="income_type">Jenis pemasukan <span class="required">*</span></label>
                    <select id="income_type" name="income_type" required>
                        <option value="">Pilih jenis</option>
                        @foreach ($incomeTypes as $value => $label)
                            <option value="{{ $value }}" @selected(old('income_type') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('income_type')<small class="field-error">{{ $message }}</small>@enderror
                </div>
                <div class="field">
                    <label for="source">Asal pemasukan <span class="required">*</span></label>
                    <input id="source" name="source" value="{{ old('source') }}" maxlength="255" placeholder="Contoh: pengembalian dari pemasok" required>
                    @error('source')<small class="field-error">{{ $message }}</small>@enderror
                </div>
                <div class="field">
                    <label for="received_from">Diterima dari <span class="optional">(opsional)</span></label>
                    <input id="received_from" name="received_from" value="{{ old('received_from') }}" maxlength="255" placeholder="Nama orang atau perusahaan">
                    @error('received_from')<small class="field-error">{{ $message }}</small>@enderror
                </div>
                <div class="field">
                    <label for="income_date">Tanggal diterima <span class="required">*</span></label>
                    <input id="income_date" name="income_date" type="date" max="{{ today()->toDateString() }}" value="{{ old('income_date', today()->toDateString()) }}" required>
                    @error('income_date')<small class="field-error">{{ $message }}</small>@enderror
                </div>
                <div class="field">
                    <label for="amount">Jumlah diterima (Rp) <span class="required">*</span></label>
                    <input id="amount" name="amount" type="number" min="1" max="999999999999999" step="1" value="{{ old('amount') }}" required>
                    @error('amount')<small class="field-error">{{ $message }}</small>@enderror
                </div>
                <div class="field field-full">
                    <label for="description">Keterangan <span class="required">*</span></label>
                    <textarea id="description" name="description" rows="3" maxlength="1000" required>{{ old('description') }}</textarea>
                    @error('description')<small class="field-error">{{ $message }}</small>@enderror
                </div>
                <div class="field field-full evidence-upload-field">
                    <label for="evidence">Foto bukti penerimaan <span class="required">* wajib</span></label>
                    <input id="evidence" name="evidence" type="file" accept="image/jpeg,image/png,image/webp" capture="environment" required>
                    <small class="form-hint">Unggah foto kuitansi, bukti transfer, atau serah-terima tunai · JPG, PNG, atau WebP maks. 5 MB.</small>
                    @error('evidence')<small class="field-error">{{ $message }}</small>@enderror
                </div>
            </div>
            <div class="form-actions">
                <a class="button button-quiet" href="{{ route('other-incomes.index') }}">Batal</a>
                <button class="button button-primary" type="submit">Ajukan pemasukan <span>→</span></button>
            </div>
        </form>
    </section>
@endsection
