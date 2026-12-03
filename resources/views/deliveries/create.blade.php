@extends('layouts.app')

@section('title', 'Catat muat-bongkar')
@section('heading', 'Catat muat-bongkar')

@section('content')
    <div class="page-intro">
        <p class="muted">Isi satu catatan untuk setiap perjalanan. Gunakan satuan pesanan yang dipilih, lalu Keuangan akan memeriksa catatan ini.</p>
    </div>

    @if ($orders->isEmpty())
        <div class="panel empty-state">
            <span>▤</span>
            <strong>Belum ada pesanan yang bisa dikirim</strong>
            <p>Pesanan perlu dicatat terlebih dahulu sebelum perjalanan muat-bongkar dapat dilaporkan.</p>
            @can('manage-delivery-orders')
                <a class="button button-primary" href="{{ route('delivery-orders.create') }}">Catat pesanan</a>
            @endcan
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
                                @php($remaining = max(0, (float) $order->ordered_quantity - (float) ($order->approved_deliveries_sum_billable_quantity ?? 0)))
                                <option value="{{ $order->id }}" @selected((string) old('delivery_order_id', request('delivery_order_id')) === (string) $order->id)>
                                    {{ $order->orderNumber() }} · {{ $order->customer_name }} · {{ $order->material_name }} · sisa {{ number_format($remaining, 2, ',', '.') }} {{ $order->unitLabel() }}
                                </option>
                            @endforeach
                        </select>
                        @error('delivery_order_id')<small class="field-error">{{ $message }}</small>@enderror
                    </div>
                    <div class="field">
                        <label for="delivery_date">Tanggal perjalanan <span class="required">*</span></label>
                        <input id="delivery_date" name="delivery_date" type="date" max="{{ today()->toDateString() }}" value="{{ old('delivery_date', today()->toDateString()) }}" required>
                        @error('delivery_date')<small class="field-error">{{ $message }}</small>@enderror
                    </div>
                    <div class="field">
                        <label for="vehicle_plate">Nomor kendaraan <span class="required">*</span></label>
                        <input id="vehicle_plate" name="vehicle_plate" value="{{ old('vehicle_plate') }}" maxlength="32" placeholder="Contoh: B 1234 XYZ" required>
                        @error('vehicle_plate')<small class="field-error">{{ $message }}</small>@enderror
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
                    <div class="field field-full">
                        <label for="ticket_evidence">Foto tiket timbang / surat jalan <span class="required">*</span></label>
                        <input id="ticket_evidence" name="ticket_evidence" type="file" accept="image/jpeg,image/png,image/webp" capture="environment" required>
                        <small class="form-hint">Pastikan nomor dan informasi pada dokumen terlihat jelas.</small>
                        @error('ticket_evidence')<small class="field-error">{{ $message }}</small>@enderror
                    </div>
                    <div class="field field-full">
                        <label for="departure_evidence">Foto muatan sebelum berangkat <span class="required">*</span></label>
                        <input id="departure_evidence" name="departure_evidence" type="file" accept="image/jpeg,image/png,image/webp" capture="environment" required>
                        <small class="form-hint">Ambil foto muatan sebelum kendaraan meninggalkan lokasi muat.</small>
                        @error('departure_evidence')<small class="field-error">{{ $message }}</small>@enderror
                    </div>
                    <div class="field field-full">
                        <label for="arrival_evidence">Foto setelah tiba di tujuan <span class="required">*</span></label>
                        <input id="arrival_evidence" name="arrival_evidence" type="file" accept="image/jpeg,image/png,image/webp" capture="environment" required>
                        <small class="form-hint">Ambil foto kendaraan dan muatan saat tiba di lokasi bongkar, sebelum muatan diturunkan.</small>
                        @error('arrival_evidence')<small class="field-error">{{ $message }}</small>@enderror
                    </div>
                    <div class="field field-full">
                        <label for="unloading_evidence">Foto setelah muatan dibongkar / diserahkan <span class="required">*</span></label>
                        <input id="unloading_evidence" name="unloading_evidence" type="file" accept="image/jpeg,image/png,image/webp" capture="environment" required>
                        <small class="form-hint">Ambil setelah muatan diterima konsumen atau saat bak kendaraan terlihat kosong.</small>
                        @error('unloading_evidence')<small class="field-error">{{ $message }}</small>@enderror
                    </div>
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
                <p class="form-hint">Keempat foto di atas wajib diunggah sebelum catatan perjalanan dapat dikirim. Format JPG, PNG, atau WebP, maksimal 5 MB per foto.</p>
                <div class="form-actions">
                    <a class="button button-quiet" href="{{ route('deliveries.index') }}">Batal</a>
                    <button class="button button-primary" type="submit">Kirim catatan <span>→</span></button>
                </div>
            </form>
        </section>
    @endif
@endsection
