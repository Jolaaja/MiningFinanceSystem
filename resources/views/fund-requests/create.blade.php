@extends('layouts.app')

@section('title', 'Ajukan dana operasional')
@section('heading', 'Ajukan dana operasional')

@section('content')
    <div class="page-intro page-intro-between">
        <p class="muted">Ajukan dana sebelum membeli BBM, suku cadang, atau kebutuhan operasional lainnya.</p>
        <a class="button button-secondary" href="{{ route('fund-requests.index') }}">Kembali ke permintaan dana</a>
    </div>

    @unless ($hasPayoutBankAccount)
        <div class="alert alert-error" role="status">
            Rekening belum diisi. Keuangan tetap dapat mencairkan dana secara tunai, atau Anda dapat
            <a class="text-link" href="{{ route('payout-account.edit') }}">menambahkan rekening pencairan</a>
            untuk menerima transfer.
        </div>
    @endunless

    <section class="panel form-panel" aria-labelledby="fund-request-heading">
        <div class="panel-heading">
            <div>
                <h3 id="fund-request-heading">Rincian kebutuhan dana</h3>
                <p class="muted">Permintaan akan dikirim ke Keuangan. Ini bukan penggantian biaya yang sudah Anda keluarkan sendiri.</p>
            </div>
        </div>

        <form method="POST" action="{{ route('fund-requests.store') }}" class="form-stack">
            @csrf
            <div class="form-grid">
                <div class="field">
                    <label for="expense_category_id">Kategori kebutuhan <span class="required">*</span></label>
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
                        <option value="">Umum / tidak terkait unit</option>
                        @foreach ($equipmentOptions as $unit)
                            <option value="{{ $unit->id }}" @selected(old('equipment_id') == $unit->id)>{{ $unit->code }} — {{ $unit->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="field">
                    <label for="requested_amount">Jumlah yang dibutuhkan (Rp) <span class="required">*</span></label>
                    <input id="requested_amount" name="requested_amount" type="number" min="1" max="999999999999" step="1" value="{{ old('requested_amount') }}" inputmode="numeric" required>
                </div>
                <div class="field">
                    <label for="needed_by">Dana dibutuhkan paling lambat <span class="required">*</span></label>
                    <input id="needed_by" name="needed_by" type="date" min="{{ today()->toDateString() }}" value="{{ old('needed_by') }}" required>
                </div>
                <div class="field field-full">
                    <label for="purpose">Tujuan dan rincian pemakaian <span class="required">*</span></label>
                    <textarea id="purpose" name="purpose" rows="4" maxlength="2000" required>{{ old('purpose') }}</textarea>
                </div>
            </div>
            <div class="form-actions">
                <button class="button button-primary" type="submit">Kirim permintaan dana</button>
            </div>
        </form>
    </section>
@endsection
