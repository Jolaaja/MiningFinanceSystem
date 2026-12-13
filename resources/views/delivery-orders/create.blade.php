@extends('layouts.app')

@section('title', $isEditing ? 'Ubah pesanan pelanggan' : 'Catat pesanan pasir')
@section('heading', $isEditing ? 'Ubah pesanan pelanggan' : 'Catat pesanan pasir')

@section('content')
    <div class="page-intro">
        <p class="muted">
            @if ($isEditing)
                Perbaiki rincian pesanan sesuai kesepakatan. Pesanan hanya dapat diubah sebelum perjalanan, pembayaran, atau invoice tercatat.
            @else
                Masukkan jumlah, tarif, dan persentase DP sesuai kesepakatan pelanggan. DP harus tercatat sebelum perjalanan pertama dimulai.
            @endif
        </p>
    </div>

    <details class="panel finance-feature-guide" open>
        <summary class="finance-guide-summary">
            <span>
                <strong>{{ $isEditing ? 'Cara memperbaiki pesanan pelanggan' : 'Cara membuat pesanan pelanggan' }}</strong>
                <small>Lengkapi kesepakatan, DP, satuan, dan dasar penghitungan pendapatan.</small>
            </span>
            <span aria-hidden="true">⌄</span>
        </summary>
        <div class="finance-guide-steps">
            <div>
                <span>1</span>
                <p><strong>Isi pelanggan dan material</strong><small>Tentukan nama pelanggan, jenis material, tujuan, dan tanggal pesanan.</small></p>
            </div>
            <div>
                <span>2</span>
                <p><strong>Tetapkan jumlah dan tarif</strong><small>Pilih ton, meter kubik, atau ritase sesuai kesepakatan.</small></p>
            </div>
            <div>
                <span>3</span>
                <p><strong>Tentukan DP dan dasar tagihan</strong><small>Keuangan mencatat penerimaan; pendapatan diperbarui setelah verifikasi.</small></p>
            </div>
        </div>
    </details>

    <section class="panel finance-shortcuts" aria-labelledby="order-create-shortcuts-heading">
        <div class="panel-heading">
            <div>
                <h3 id="order-create-shortcuts-heading">Shortcut pesanan</h3>
                <p class="muted">Buka data pendukung sebelum menyimpan pesanan.</p>
            </div>
        </div>
        <div class="finance-shortcut-grid">
            <a class="finance-shortcut" href="{{ route('delivery-orders.index') }}">
                <span aria-hidden="true">PS</span>
                <span><strong>Daftar pesanan</strong><small>Lihat pesanan dan status DP</small></span>
                <span aria-hidden="true">›</span>
            </a>
            <a class="finance-shortcut" href="{{ route('vehicles.index') }}">
                <span aria-hidden="true">KD</span>
                <span><strong>Data kendaraan</strong><small>Periksa kendaraan yang tersedia</small></span>
                <span aria-hidden="true">›</span>
            </a>
            <a class="finance-shortcut" href="{{ route('deliveries.index') }}">
                <span aria-hidden="true">MB</span>
                <span><strong>Daftar perjalanan</strong><small>Lihat perjalanan yang sudah berjalan</small></span>
                <span aria-hidden="true">›</span>
            </a>
        </div>
    </section>

    <section class="panel form-panel">
        <form method="POST" action="{{ $isEditing ? route('delivery-orders.update', $order) : route('delivery-orders.store') }}" class="form-stack">
            @csrf
            @if ($isEditing)
                @method('PUT')
            @endif
            <div class="form-grid">
                <div class="field">
                    <label for="customer_name">Nama pelanggan <span class="required">*</span></label>
                    <input id="customer_name" name="customer_name" value="{{ old('customer_name', $order?->customer_name ?? '') }}" maxlength="255" autocomplete="organization" required>
                    @error('customer_name')<small class="field-error">{{ $message }}</small>@enderror
                </div>
                <div class="field">
                    <label for="material_name">Jenis material <span class="required">*</span></label>
                    <input id="material_name" name="material_name" value="{{ old('material_name', $order?->material_name ?? 'Pasir') }}" maxlength="255" placeholder="Contoh: pasir urug" required>
                    @error('material_name')<small class="field-error">{{ $message }}</small>@enderror
                </div>
                <div class="field">
                    <label for="destination">Tujuan pengiriman <span class="optional">(opsional)</span></label>
                    <input id="destination" name="destination" value="{{ old('destination', $order?->destination ?? '') }}" maxlength="255" placeholder="Nama proyek atau lokasi">
                    @error('destination')<small class="field-error">{{ $message }}</small>@enderror
                </div>
                <div class="field">
                    <label for="order_date">Tanggal pesanan <span class="required">*</span></label>
                    <input id="order_date" name="order_date" type="date" value="{{ old('order_date', $order?->order_date?->toDateString() ?? today()->toDateString()) }}" required>
                    @error('order_date')<small class="field-error">{{ $message }}</small>@enderror
                </div>
                <div class="field">
                    <label for="ordered_quantity">Jumlah pesanan <span class="required">*</span></label>
                    <input id="ordered_quantity" name="ordered_quantity" type="number" min="0.01" max="999999.99" step="0.01" value="{{ old('ordered_quantity', $order?->ordered_quantity ?? '') }}" placeholder="Contoh: 120" required>
                    @error('ordered_quantity')<small class="field-error">{{ $message }}</small>@enderror
                </div>
                <div class="field">
                    <label for="quantity_unit">Satuan <span class="required">*</span></label>
                    <select id="quantity_unit" name="quantity_unit" required>
                        <option value="">Pilih satuan</option>
                        @foreach ($quantityUnits as $value => $label)
                            <option value="{{ $value }}" @selected(old('quantity_unit', $order?->quantity_unit) === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    <small class="form-hint">Pilih satuan yang dipakai dalam kesepakatan pesanan ini.</small>
                    @error('quantity_unit')<small class="field-error">{{ $message }}</small>@enderror
                </div>
                <div class="field">
                    <label for="unit_price">Tarif per satuan (Rp) <span class="required">*</span></label>
                    <input id="unit_price" name="unit_price" type="number" min="1" max="999999999" step="1" value="{{ old('unit_price', $order?->unit_price ?? '') }}" placeholder="Contoh: 150000" required>
                    @error('unit_price')<small class="field-error">{{ $message }}</small>@enderror
                </div>
                <div class="field">
                    <label for="deposit_percentage">DP sebelum pengiriman (%) <span class="required">*</span></label>
                    <input id="deposit_percentage" name="deposit_percentage" type="number" min="0" max="100" step="1" value="{{ old('deposit_percentage', $order?->deposit_percentage ?? '') }}" placeholder="Contoh: 30" required>
                    <small class="form-hint">0% berarti bayar sesuai pendapatan perjalanan yang disetujui Keuangan; 1–99% perlu dicatat sebelum perjalanan pertama; 100% berarti lunas sebelum pengiriman.</small>
                    @error('deposit_percentage')<small class="field-error">{{ $message }}</small>@enderror
                </div>
                <div class="field">
                    <label for="revenue_trigger">Pemasukan dihitung saat <span class="required">*</span></label>
                    <select id="revenue_trigger" name="revenue_trigger" required>
                        @foreach ($revenueTriggers as $value => $label)
                            <option value="{{ $value }}" @selected(old('revenue_trigger', $order?->revenue_trigger ?? 'accepted_unload') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    <small class="form-hint">Ikuti kesepakatan dengan pelanggan. Pilihan ini tidak mengubah jumlah uang yang benar-benar sudah diterima.</small>
                    @error('revenue_trigger')<small class="field-error">{{ $message }}</small>@enderror
                </div>
            </div>
            <div class="form-actions">
                <a class="button button-quiet" href="{{ $isEditing ? route('delivery-orders.show', $order) : route('delivery-orders.index') }}">Batal</a>
                <button class="button button-primary" type="submit">{{ $isEditing ? 'Simpan perubahan pesanan' : 'Simpan pesanan' }} <span>→</span></button>
            </div>
        </form>
    </section>
@endsection
