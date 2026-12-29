@extends('layouts.app')

@section('title', 'Catat Pembayaran')
@section('heading', 'Catat Pembayaran')

@section('content')
    <div class="page-intro">
        <p class="muted">Pilih invoice, periksa sisa tagihan, lalu catat jumlah pembayaran beserta bukti.</p>
    </div>

    <section class="panel form-panel">
        <div class="panel-heading">
            <div>
                <h3>Informasi pembayaran</h3>
                <p class="muted">Pembayaran invoice DT/CD dan invoice manual dicatat langsung. Invoice berbasis pesanan dialokasikan dari penerimaan pesanan.</p>
            </div>
        </div>

        @if ($invoices->isEmpty())
            <div class="empty-state">
                <strong>Tidak ada invoice manual yang belum lunas</strong>
                <p>Pembayaran invoice berbasis pesanan dicatat melalui detail pesanan.</p>
                <a class="button button-secondary" href="{{ route('customer-payments.index') }}">Lihat riwayat pembayaran</a>
            </div>
        @else
            <form method="POST" action="{{ route('customer-payments.store') }}" enctype="multipart/form-data" class="form-stack">
                @csrf
                <div class="form-grid">
                    <div class="field field-full">
                        <label for="customer_invoice_id">Nomor invoice <span class="required">*</span></label>
                        <select id="customer_invoice_id" name="customer_invoice_id" required>
                            <option value="">Pilih invoice</option>
                            @foreach ($invoices as $invoice)
                                <option value="{{ $invoice->id }}" data-remaining="{{ $invoice->remainingAmount() }}" @selected(old('customer_invoice_id', $selectedInvoice?->id) == $invoice->id)>
                                    {{ $invoice->invoiceNumber() }} · {{ $invoice->customer_name ?? 'Pelanggan' }} · Sisa Rp {{ number_format($invoice->remainingAmount(), 0, ',', '.') }}
                                </option>
                            @endforeach
                        </select>
                        @error('customer_invoice_id')<small class="field-error">{{ $message }}</small>@enderror
                    </div>
                    <div class="field">
                        <label for="payment-date">Tanggal pembayaran <span class="required">*</span></label>
                        <input id="payment-date" name="payment_date" type="date" max="{{ today()->toDateString() }}" value="{{ old('payment_date', today()->toDateString()) }}" required>
                        @error('payment_date')<small class="field-error">{{ $message }}</small>@enderror
                    </div>
                    <div class="field">
                        <label for="payment-amount">Jumlah diterima (Rp) <span class="required">*</span></label>
                        <input id="payment-amount" name="amount" type="number" min="1" max="{{ $selectedInvoice?->remainingAmount() }}" step="1" value="{{ old('amount') }}" inputmode="numeric" data-payment-amount required>
                        @error('amount')<small class="field-error">{{ $message }}</small>@enderror
                        @if ($selectedInvoice)
                            <small class="form-hint">Sisa tagihan Rp {{ number_format($selectedInvoice->remainingAmount(), 0, ',', '.') }}</small>
                        @endif
                    </div>
                    <div class="field">
                        <label for="payment-method">Metode <span class="required">*</span></label>
                        <select id="payment-method" name="payment_method" required>
                            <option value="">Pilih metode</option>
                            <option value="transfer" @selected(old('payment_method') === 'transfer')>Transfer bank</option>
                            <option value="cash" @selected(old('payment_method') === 'cash')>Tunai</option>
                        </select>
                        @error('payment_method')<small class="field-error">{{ $message }}</small>@enderror
                    </div>
                    <div class="field">
                        <label for="payment-reference">Referensi <span class="optional">(opsional)</span></label>
                        <input id="payment-reference" name="payment_reference" value="{{ old('payment_reference') }}" maxlength="255" placeholder="Nomor transfer atau catatan">
                        @error('payment_reference')<small class="field-error">{{ $message }}</small>@enderror
                    </div>
                    <div class="field field-full evidence-upload-field">
                        <label for="payment-evidence">Foto bukti pembayaran <span class="required">*</span></label>
                        <input id="payment-evidence" name="payment_evidence" type="file" accept="image/jpeg,image/png,image/webp" capture="environment" required>
                        <small class="form-hint">JPG, PNG, atau WebP; maksimal 5 MB.</small>
                        @error('payment_evidence')<small class="field-error">{{ $message }}</small>@enderror
                    </div>
                </div>
                <div class="form-actions">
                    <a class="button button-quiet" href="{{ route('customer-payments.index') }}">Batal</a>
                    <button class="button button-primary" type="submit">Simpan pembayaran</button>
                </div>
            </form>
        @endif
    </section>
@endsection
