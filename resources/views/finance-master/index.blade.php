@extends('layouts.app')

@section('title', 'Data Master')
@section('heading', 'Data Master')

@section('content')
    <div class="page-intro">
        <p class="muted">Pusat akses master data yang digunakan dalam pencatatan keuangan dan operasional.</p>
    </div>

    <section class="master-data-grid" aria-label="Menu data master">
        <a class="panel master-data-card" href="{{ route('delivery-orders.index') }}">
            <span class="master-data-icon" aria-hidden="true">01</span>
            <span>
                <strong>Pesanan customer</strong>
                <small>Periksa customer, material, tarif, dan persentase DP.</small>
            </span>
            <span aria-hidden="true">›</span>
        </a>
        <a class="panel master-data-card" href="{{ route('employees.index') }}">
            <span class="master-data-icon" aria-hidden="true">02</span>
            <span>
                <strong>Data karyawan</strong>
                <small>Kelola nama, jabatan, status, dan gaji pokok bulanan.</small>
            </span>
            <span aria-hidden="true">›</span>
        </a>
        <a class="panel master-data-card" href="{{ route('expense-categories.index') }}">
            <span class="master-data-icon" aria-hidden="true">03</span>
            <span>
                <strong>Kategori biaya</strong>
                <small>Atur kategori yang tersedia untuk pengeluaran dan dana.</small>
            </span>
            <span aria-hidden="true">›</span>
        </a>
        <a class="panel master-data-card" href="{{ route('budgets.index') }}">
            <span class="master-data-icon" aria-hidden="true">04</span>
            <span>
                <strong>Anggaran bulanan</strong>
                <small>Tetapkan batas biaya per kategori dan pantau pemakaiannya.</small>
            </span>
            <span aria-hidden="true">›</span>
        </a>
        <a class="panel master-data-card" href="{{ route('users.index') }}">
            <span class="master-data-icon" aria-hidden="true">05</span>
            <span>
                <strong>Pengguna dan akses</strong>
                <small>Kelola akun, role, status aktif, dan reset password.</small>
            </span>
            <span aria-hidden="true">›</span>
        </a>
    </section>
@endsection
