@extends('layouts.app')

@section('title', 'Rekening pencairan')
@section('heading', 'Rekening pencairan')

@section('content')
    <div class="page-intro page-intro-between">
        <p class="muted">Isi rekening milik Anda agar Keuangan dapat mentransfer dana operasional.</p>
        <a class="button button-secondary" href="{{ route('fund-requests.index') }}">Kembali</a>
    </div>

    <section class="panel form-panel" aria-labelledby="payout-account-heading">
        <div class="panel-heading">
            <div>
                <h3 id="payout-account-heading">Data rekening Manager Lapangan</h3>
                <p class="muted">Nomor rekening dienkripsi saat disimpan dan hanya dapat dilihat oleh Anda dan Keuangan.</p>
            </div>
        </div>
        <form method="POST" action="{{ route('payout-account.update') }}" class="form-stack">
            @csrf
            @method('PUT')
            <div class="form-grid">
                <div class="field">
                    <label for="bank_name">Nama bank <span class="required">*</span></label>
                    <input id="bank_name" name="bank_name" value="{{ old('bank_name', $user->bank_name) }}" maxlength="100" autocomplete="organization" required>
                </div>
                <div class="field">
                    <label for="bank_account_name">Nama pemilik rekening <span class="required">*</span></label>
                    <input id="bank_account_name" name="bank_account_name" value="{{ old('bank_account_name', $user->bank_account_name) }}" maxlength="255" autocomplete="name" required>
                </div>
                <div class="field field-full">
                    <label for="bank_account_number">Nomor rekening <span class="required">*</span></label>
                    <input id="bank_account_number" name="bank_account_number" type="text" inputmode="numeric" pattern="[0-9]{6,34}" value="{{ old('bank_account_number', $user->bank_account_number) }}" autocomplete="off" required>
                    <p class="form-hint">Masukkan angka saja (6–34 digit). Periksa kembali nomor sebelum menyimpan.</p>
                </div>
            </div>
            <div class="form-actions">
                <button class="button button-primary" type="submit">Simpan rekening</button>
            </div>
        </form>
    </section>
@endsection
