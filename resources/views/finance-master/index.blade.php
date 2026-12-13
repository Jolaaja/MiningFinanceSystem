@extends('layouts.app')

@section('title', 'Data Master')
@section('heading', 'Data Master')

@section('content')
    <div class="page-intro">
        <p class="muted">Pusat akses master data yang digunakan dalam pencatatan keuangan dan operasional.</p>
    </div>

    <details class="panel finance-feature-guide" open>
        <summary class="finance-guide-summary">
            <span>
                <strong>Cara memakai Data Master</strong>
                <small>Periksa master data sebelum membuat pesanan, pengeluaran, atau penggajian.</small>
            </span>
            <span aria-hidden="true">⌄</span>
        </summary>
        <div class="finance-guide-steps">
            <div>
                <span>1</span>
                <p><strong>Pilih data yang akan diperiksa</strong><small>Pesanan, karyawan, kategori biaya, anggaran, atau pengguna.</small></p>
            </div>
            <div>
                <span>2</span>
                <p><strong>Pastikan data masih aktif</strong><small>Data tidak aktif tidak boleh dipakai untuk transaksi baru.</small></p>
            </div>
            <div>
                <span>3</span>
                <p><strong>Perbarui dengan hati-hati</strong><small>Perubahan data master dapat memengaruhi transaksi dan laporan berikutnya.</small></p>
            </div>
        </div>
    </details>

    <section class="master-data-grid" aria-label="Menu data master">
        <a class="panel master-data-card" href="{{ route('delivery-orders.index') }}">
            <span class="master-data-icon" aria-hidden="true">PS</span>
            <span>
                <strong>Pesanan customer</strong>
                <small>Periksa customer, material, tarif, dan persentase DP.</small>
            </span>
            <span class="master-data-count">{{ number_format($masterCounts['delivery_orders'], 0, ',', '.') }}</span>
            <span aria-hidden="true">›</span>
        </a>
        <a class="panel master-data-card" href="{{ route('employees.index') }}">
            <span class="master-data-icon" aria-hidden="true">K</span>
            <span>
                <strong>Data karyawan</strong>
                <small>Kelola nama, jabatan, status, dan gaji pokok bulanan.</small>
            </span>
            <span class="master-data-count">{{ number_format($masterCounts['employees'], 0, ',', '.') }}</span>
            <span aria-hidden="true">›</span>
        </a>
        <a class="panel master-data-card" href="{{ route('expense-categories.index') }}">
            <span class="master-data-icon" aria-hidden="true">KB</span>
            <span>
                <strong>Kategori biaya</strong>
                <small>Atur kategori yang tersedia untuk pengeluaran dan dana.</small>
            </span>
            <span class="master-data-count">{{ number_format($masterCounts['expense_categories'], 0, ',', '.') }}</span>
            <span aria-hidden="true">›</span>
        </a>
        <a class="panel master-data-card" href="{{ route('budgets.index') }}">
            <span class="master-data-icon" aria-hidden="true">AG</span>
            <span>
                <strong>Anggaran bulanan</strong>
                <small>Tetapkan batas biaya per kategori dan pantau pemakaiannya.</small>
            </span>
            <span class="master-data-count">{{ number_format($masterCounts['budgets'], 0, ',', '.') }}</span>
            <span aria-hidden="true">›</span>
        </a>
        <a class="panel master-data-card" href="{{ route('users.index') }}">
            <span class="master-data-icon" aria-hidden="true">US</span>
            <span>
                <strong>Pengguna dan akses</strong>
                <small>Kelola akun, role, status aktif, dan reset password.</small>
            </span>
            <span class="master-data-count">{{ number_format($masterCounts['users'], 0, ',', '.') }}</span>
            <span aria-hidden="true">›</span>
        </a>
    </section>
@endsection
