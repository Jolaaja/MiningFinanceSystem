@extends('layouts.app')

@section('title', 'Rincian penggajian')
@section('heading', 'Rincian penggajian')

@section('content')
    <div class="page-intro page-intro-between">
        <p class="muted">{{ $payroll->employee_name }} · {{ $payroll->payroll_month->translatedFormat('F Y') }}</p>
        <div class="report-downloads">
            <a class="button button-secondary" href="{{ route('payrolls.index', ['month' => $payroll->payroll_month->format('Y-m')]) }}">Kembali ke daftar</a>
            @if ($payroll->status === \App\Models\Payroll::STATUS_UNPAID)
                <a class="button button-primary" href="{{ route('payrolls.edit', $payroll) }}">Ubah rincian</a>
            @endif
        </div>
    </div>

    <section class="stat-grid report-stats" aria-label="Ringkasan penggajian">
        <article class="stat-card">
            <div class="stat-label">Gaji pokok snapshot</div>
            <div class="stat-value">Rp {{ number_format($payroll->base_salary_amount, 0, ',', '.') }}</div>
            <div class="stat-note">Nilai pada saat penggajian disusun</div>
        </article>
        <article class="stat-card">
            <div class="stat-label">Penghasilan tambahan</div>
            <div class="stat-value">Rp {{ number_format($payroll->earningTotal(), 0, ',', '.') }}</div>
            <div class="stat-note">Komponen tambahan yang dimasukkan manual</div>
        </article>
        <article class="stat-card">
            <div class="stat-label">Potongan</div>
            <div class="stat-value">Rp {{ number_format($payroll->deductionTotal(), 0, ',', '.') }}</div>
            <div class="stat-note">Komponen potongan yang dimasukkan manual</div>
        </article>
        <article class="stat-card">
            <div class="stat-label">Total bersih</div>
            <div class="stat-value">Rp {{ number_format($payroll->netAmount(), 0, ',', '.') }}</div>
            <div class="stat-note">Jumlah yang dibayarkan</div>
        </article>
    </section>

    <section class="panel" aria-labelledby="payroll-components-heading">
        <div class="panel-heading">
            <div>
                <h3 id="payroll-components-heading">Rincian komponen</h3>
                <p class="muted">Gaji pokok + penghasilan tambahan − potongan</p>
            </div>
            @if ($payroll->status === \App\Models\Payroll::STATUS_PAID)
                <span class="badge badge-approved">Sudah dibayar</span>
            @else
                <span class="badge badge-pending">Belum dibayar</span>
            @endif
        </div>
        @if ($payroll->items->isEmpty())
            <p class="muted">Tidak ada komponen tambahan atau potongan untuk penggajian ini.</p>
        @else
            <div class="table-wrap">
                <table>
                    <thead><tr><th>Jenis</th><th>Keterangan</th><th>Nominal</th></tr></thead>
                    <tbody>
                    @foreach ($payroll->items as $item)
                        <tr>
                            <td>{{ $item->item_type === \App\Models\PayrollItem::TYPE_EARNING ? 'Penghasilan tambahan' : 'Potongan' }}</td>
                            <td>{{ $item->description }}</td>
                            <td class="amount">Rp {{ number_format($item->amount, 0, ',', '.') }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    <section class="panel">
        <div class="panel-heading">
            <div>
                <h3>Pembayaran</h3>
                @if ($payroll->status === \App\Models\Payroll::STATUS_PAID)
                    <p class="muted">{{ $payroll->paid_date->translatedFormat('d F Y') }} · {{ $payroll->paymentMethodLabel() }}@if ($payroll->payer) · dicatat oleh {{ $payroll->payer->name }}@endif</p>
                @else
                    <p class="muted">Pencatatan pembayaran bersifat satu kali dan mengunci rincian penggajian.</p>
                @endif
            </div>
        </div>
        @if ($payroll->status === \App\Models\Payroll::STATUS_PAID)
            @if ($payroll->payment_evidence_path)
                <x-photo-evidence :record="$payroll" type="payroll_payment" label="pembayaran gaji" />
            @else
                <p class="evidence-note">Bukti pembayaran tidak tersedia.</p>
            @endif
        @else
            <form method="POST" action="{{ route('payrolls.payment.store', $payroll) }}" enctype="multipart/form-data" class="form-stack">
                @csrf
                <div class="form-grid">
                    <div class="field">
                        <label for="payroll-paid-date">Tanggal pembayaran <span class="required">*</span></label>
                        <input id="payroll-paid-date" name="paid_date" type="date" max="{{ today()->toDateString() }}" value="{{ old('paid_date', today()->toDateString()) }}" required>
                        @error('paid_date')<small class="field-error">{{ $message }}</small>@enderror
                    </div>
                    <div class="field">
                        <label for="payroll-payment-method">Metode pembayaran <span class="required">*</span></label>
                        <select id="payroll-payment-method" name="payment_method" required>
                            <option value="">Pilih metode</option>
                            <option value="transfer" @selected(old('payment_method') === 'transfer')>Transfer</option>
                            <option value="cash" @selected(old('payment_method') === 'cash')>Tunai</option>
                        </select>
                        @error('payment_method')<small class="field-error">{{ $message }}</small>@enderror
                    </div>
                    <div class="field">
                        <label for="payroll-payment-evidence">Foto bukti pembayaran <span class="required">*</span></label>
                        <input id="payroll-payment-evidence" name="payment_evidence" type="file" accept="image/jpeg,image/png,image/webp" capture="environment" required>
                        @error('payment_evidence')<small class="field-error">{{ $message }}</small>@enderror
                    </div>
                </div>
                <p class="form-hint">Setelah disimpan, tanggal, metode, nominal, dan rincian penggajian akan terkunci.</p>
                <div class="form-actions"><button class="button button-primary" type="submit">Catat pembayaran gaji</button></div>
            </form>
        @endif
    </section>
@endsection
