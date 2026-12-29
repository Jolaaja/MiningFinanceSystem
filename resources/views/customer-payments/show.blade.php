@extends('layouts.app')

@section('title', 'Detail Pembayaran')
@section('heading', 'Detail Pembayaran')

@section('content')
    <section class="panel">
        <div class="panel-heading">
            <div>
                <h3>PMT-{{ str_pad((string) $payment->id, 6, '0', STR_PAD_LEFT) }}</h3>
                <p class="muted">Pembayaran invoice pelanggan</p>
            </div>
            <span class="badge badge-approved">Tercatat</span>
        </div>

        <div class="stat-grid">
            <article class="stat-card">
                <div class="stat-label">Jumlah pembayaran</div>
                <div class="stat-value">Rp {{ number_format($payment->amount, 0, ',', '.') }}</div>
                <div class="stat-note">{{ $payment->paymentMethodLabel() }}</div>
            </article>
            <article class="stat-card">
                <div class="stat-label">Tanggal pembayaran</div>
                <div class="stat-value">{{ $payment->payment_date->translatedFormat('d M Y') }}</div>
                <div class="stat-note">{{ $payment->payment_reference ?: 'Tanpa referensi' }}</div>
            </article>
            <article class="stat-card">
                <div class="stat-label">Status invoice</div>
                <div class="stat-value">{{ $payment->invoice->paymentStatus() }}</div>
                <div class="stat-note">Sisa Rp {{ number_format($payment->invoice->remainingAmount(), 0, ',', '.') }}</div>
            </article>
        </div>

        <dl class="detail-grid">
            <div><dt>Nomor invoice</dt><dd><a class="text-link" href="{{ route('customer-invoices.show', $payment->invoice) }}">{{ $payment->invoice->invoiceNumber() }}</a></dd></div>
            <div><dt>Pelanggan</dt><dd>{{ $payment->invoice->customer_name ?? 'Pelanggan' }}</dd></div>
            <div><dt>Pencatat</dt><dd>{{ $payment->recorder?->name ?? 'Pencatat tidak tersedia' }}</dd></div>
            <div><dt>Tanggal tercatat</dt><dd>{{ $payment->created_at->translatedFormat('d M Y, H:i') }}</dd></div>
        </dl>

        <div class="field evidence-preview-field">
            <span class="field-label">Bukti pembayaran</span>
            <a class="button button-secondary" href="{{ route('customer-invoices.payments.evidence', [$payment->invoice, $payment]) }}" data-evidence-preview data-evidence-label="bukti pembayaran">Buka bukti pembayaran</a>
        </div>

        <div class="form-actions">
            <a class="button button-secondary" href="{{ route('customer-payments.index') }}">Kembali ke riwayat</a>
            <a class="button button-primary" href="{{ route('customer-invoices.show', $payment->invoice) }}">Lihat invoice</a>
        </div>
    </section>
@endsection
