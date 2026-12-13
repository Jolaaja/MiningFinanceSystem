@extends('layouts.app')

@section('title', 'Catat muat-bongkar')
@section('heading', 'Catat muat-bongkar')

@section('content')
    <div class="page-intro">
        <p class="muted">Catat pesanan, kendaraan terdaftar, sopir, dan bukti keberangkatan. Setelah muatan diterima, unggah foto tiba dan serah-terima sekaligus dari satu formulir.</p>
    </div>

    <details class="panel finance-feature-guide" open>
        <summary class="finance-guide-summary">
            <span>
                <strong>Cara mencatat muat-bongkar</strong>
                <small>Ikuti tiga tahap agar foto dan jumlah perjalanan tersimpan lengkap.</small>
            </span>
            <span aria-hidden="true">⌄</span>
        </summary>
        <div class="finance-guide-steps">
            <div>
                <span>1</span>
                <p><strong>Pilih pesanan dan kendaraan</strong><small>Pastikan DP pesanan sudah terpenuhi sebelum perjalanan dimulai.</small></p>
            </div>
            <div>
                <span>2</span>
                <p><strong>Ambil foto berangkat</strong><small>Kirim foto tiket/surat jalan dan muatan langsung dari kamera.</small></p>
            </div>
            <div>
                <span>3</span>
                <p><strong>Lengkapi saat tiba</strong><small>Setelah bongkar, kirim foto tiba dan serah-terima untuk verifikasi.</small></p>
            </div>
        </div>
    </details>

    <section class="panel finance-shortcuts" aria-labelledby="delivery-create-shortcuts-heading">
        <div class="panel-heading">
            <div>
                <h3 id="delivery-create-shortcuts-heading">Shortcut perjalanan</h3>
                <p class="muted">Buka data pendukung sebelum atau sesudah mencatat perjalanan.</p>
            </div>
        </div>
        <div class="finance-shortcut-grid">
            <a class="finance-shortcut" href="{{ route('delivery-orders.index') }}">
                <span aria-hidden="true">PS</span>
                <span><strong>Pesanan customer</strong><small>Periksa DP dan sisa pesanan</small></span>
                <span aria-hidden="true">›</span>
            </a>
            <a class="finance-shortcut" href="{{ route('vehicles.index') }}">
                <span aria-hidden="true">KD</span>
                <span><strong>Data kendaraan</strong><small>Pastikan kendaraan aktif terdaftar</small></span>
                <span aria-hidden="true">›</span>
            </a>
            <a class="finance-shortcut" href="{{ route('deliveries.index') }}">
                <span aria-hidden="true">MB</span>
                <span><strong>Daftar perjalanan</strong><small>Lihat status dan catatan sebelumnya</small></span>
                <span aria-hidden="true">›</span>
            </a>
        </div>
    </section>

    @if ($orders->isEmpty())
        <div class="panel empty-state">
            <span>▤</span>
            <strong>Belum ada pesanan yang bisa dikirim</strong>
            @if ($ordersAwaitingDepositCount > 0)
                <p>DP untuk {{ number_format($ordersAwaitingDepositCount, 0, ',', '.') }} pesanan belum terpenuhi. Minta Keuangan mencatat penerimaan dan bukti transfer sebelum memulai perjalanan.</p>
                <a class="button button-secondary" href="{{ route('delivery-orders.index') }}">Periksa pesanan dan DP</a>
            @else
                <p>Buat pesanan terlebih dahulu sebelum perjalanan muat-bongkar dilaporkan.</p>
            @endif
            @can('manage-delivery-orders')
                <a class="button button-primary" href="{{ route('delivery-orders.create') }}">Catat pesanan</a>
            @else
                <a class="button button-secondary" href="{{ route('delivery-orders.index') }}">Periksa pesanan pelanggan</a>
            @endcan
        </div>
    @elseif ($vehicles->isEmpty())
        <div class="panel empty-state">
            <span>🚚</span>
            <strong>Belum ada kendaraan aktif</strong>
            <p>Tambahkan atau aktifkan kendaraan di menu Kendaraan sebelum mencatat perjalanan.</p>
            <a class="button button-secondary" href="{{ route('vehicles.index') }}">Kelola kendaraan</a>
        </div>
    @else
        <section class="panel form-panel">
            <form method="POST" action="{{ route('deliveries.store') }}" enctype="multipart/form-data" class="form-stack">
                @csrf
                <div class="form-grid">
                    <div class="field field-full">
                        <label for="delivery_order_id">Pesanan <span class="required">*</span></label>
                        <select id="delivery_order_id" name="delivery_order_id" required>
                            <option value="">Pilih pesanan</option>
                            @foreach ($orders as $order)
                                @php($remaining = max(0, (float) $order->ordered_quantity - (float) ($order->reserved_deliveries_sum_billable_quantity ?? 0)))
                                <option value="{{ $order->id }}" @selected((string) old('delivery_order_id', request('delivery_order_id')) === (string) $order->id)>
                                    {{ $order->orderNumber() }} · {{ $order->customer_name }} · {{ $order->material_name }} · sisa {{ number_format($remaining, 2, ',', '.') }} {{ $order->unitLabel() }}
                                </option>
                            @endforeach
                        </select>
                        @error('delivery_order_id')<small class="field-error">{{ $message }}</small>@enderror
                    </div>
                    <div class="field">
                        @if ($isFieldManager)
                            <span class="field-label">Tanggal perjalanan</span>
                            <strong>{{ today()->translatedFormat('d F Y') }}</strong>
                            <small class="form-hint">Tanggal mulai ditetapkan otomatis oleh server.</small>
                        @else
                            <label for="delivery_date">Tanggal perjalanan <span class="required">*</span></label>
                            <input id="delivery_date" name="delivery_date" type="date" max="{{ today()->toDateString() }}" value="{{ old('delivery_date', today()->toDateString()) }}" required>
                            @error('delivery_date')<small class="field-error">{{ $message }}</small>@enderror
                        @endif
                    </div>
                    <div class="field field-full">
                        <label for="vehicle_id">Kendaraan <span class="required">*</span></label>
                        <select id="vehicle_id" name="vehicle_id" required>
                            <option value="">Pilih kendaraan</option>
                            @foreach ($vehicles as $vehicle)
                                <option value="{{ $vehicle->id }}" @selected((string) old('vehicle_id') === (string) $vehicle->id)>
                                    {{ $vehicleTypes[$vehicle->vehicle_type] ?? 'Jenis tidak valid' }} · {{ $vehicle->plate_number }}
                                </option>
                            @endforeach
                        </select>
                        <small class="form-hint">Jenis dan nomor kendaraan diambil dari daftar yang dikelola Manager Lapangan.</small>
                        @error('vehicle_id')<small class="field-error">{{ $message }}</small>@enderror
                    </div>
                    <div class="field">
                        <label for="driver_name">Nama sopir/operator <span class="required">*</span></label>
                        <input id="driver_name" name="driver_name" value="{{ old('driver_name', auth()->user()->name) }}" maxlength="255" required>
                        @error('driver_name')<small class="field-error">{{ $message }}</small>@enderror
                    </div>
                    <div class="field">
                        <label for="ticket_reference">Nomor tiket timbang / surat jalan <span class="optional">(opsional, isi sesuai foto)</span></label>
                        <input id="ticket_reference" name="ticket_reference" value="{{ old('ticket_reference') }}" maxlength="100" placeholder="Salin nomor yang terlihat pada foto">
                        @error('ticket_reference')<small class="field-error">{{ $message }}</small>@enderror
                    </div>
                    <x-live-camera-capture
                        name="ticket_evidence"
                        id="ticket_evidence"
                        label="Foto tiket timbang / surat jalan"
                        hint="Pastikan nomor dan informasi pada dokumen terlihat jelas. Ambil foto langsung dari kamera."
                    />
                    <x-live-camera-capture
                        name="departure_evidence"
                        id="departure_evidence"
                        label="Foto muatan sebelum berangkat"
                        hint="Foto kondisi muatan sebelum kendaraan meninggalkan lokasi muat. Ambil foto langsung dari kamera."
                    />
                    <div class="field">
                        <label for="loaded_quantity">Jumlah muat <span class="required">*</span></label>
                        <input id="loaded_quantity" name="loaded_quantity" type="number" min="0.01" max="999999.99" step="0.01" value="{{ old('loaded_quantity', '1') }}" required>
                        @error('loaded_quantity')<small class="field-error">{{ $message }}</small>@enderror
                    </div>
                    <div class="field">
                        <label for="unloaded_quantity">Jumlah bongkar diterima <span class="required">*</span></label>
                        <input id="unloaded_quantity" name="unloaded_quantity" type="number" min="0.01" max="999999.99" step="0.01" value="{{ old('unloaded_quantity', '1') }}" required>
                        <small class="form-hint">Untuk pesanan satuan ritase, satu catatan perjalanan dihitung sebagai 1 ritase.</small>
                        @error('unloaded_quantity')<small class="field-error">{{ $message }}</small>@enderror
                    </div>
                    <div class="field field-full">
                        <label for="note">Catatan lapangan <span class="optional">(opsional)</span></label>
                        <textarea id="note" name="note" rows="3" maxlength="1000" placeholder="Catatan singkat bila ada perbedaan muat dan bongkar">{{ old('note') }}</textarea>
                        @error('note')<small class="field-error">{{ $message }}</small>@enderror
                    </div>
                </div>
                <p class="form-hint">Ambil foto tiket dan muatan sebelum berangkat dengan kamera langsung. Waktu pencatatan mengikuti waktu server saat tahap dikirim.</p>
                <div class="form-actions">
                    <a class="button button-quiet" href="{{ route('deliveries.index') }}">Batal</a>
                    <button class="button button-primary" type="submit">Mulai perjalanan <span>→</span></button>
                </div>
            </form>
        </section>
    @endif
@endsection
