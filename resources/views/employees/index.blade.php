@extends('layouts.app')

@section('title', 'Data karyawan')
@section('heading', 'Data karyawan')

@section('content')
    <div class="page-intro">
        <p class="muted">Kelola data dan gaji pokok karyawan. Data ini terpisah dari akun untuk masuk ke sistem.</p>
    </div>

    <section class="panel form-panel compact-panel" aria-labelledby="employee-create-heading">
        <div class="panel-heading">
            <div>
                <h3 id="employee-create-heading">Tambah karyawan</h3>
                <p class="muted">Perubahan gaji pokok hanya berlaku untuk penggajian baru; penggajian lama menyimpan nilai saat dibuat.</p>
            </div>
        </div>
        <form method="POST" action="{{ route('employees.store') }}" class="form-stack">
            @csrf
            <div class="form-grid">
                <div class="field">
                    <label for="employee-name">Nama karyawan <span class="required">*</span></label>
                    <input id="employee-name" name="name" value="{{ old('name') }}" maxlength="255" required>
                    @error('name')<small class="field-error">{{ $message }}</small>@enderror
                </div>
                <div class="field">
                    <label for="employee-position">Jabatan / posisi</label>
                    <input id="employee-position" name="position" value="{{ old('position') }}" maxlength="255">
                    @error('position')<small class="field-error">{{ $message }}</small>@enderror
                </div>
                <div class="field">
                    <label for="employee-salary">Gaji pokok bulanan (Rp) <span class="required">*</span></label>
                    <input id="employee-salary" name="monthly_salary_amount" type="number" min="1" step="1" value="{{ old('monthly_salary_amount') }}" required>
                    @error('monthly_salary_amount')<small class="field-error">{{ $message }}</small>@enderror
                </div>
            </div>
            <div class="form-actions"><button class="button button-primary" type="submit">Simpan karyawan</button></div>
        </form>
    </section>

    <section class="panel" aria-labelledby="employee-list-heading">
        <div class="panel-heading">
            <div>
                <h3 id="employee-list-heading">Daftar karyawan</h3>
                <p class="muted">{{ number_format($employees->total(), 0, ',', '.') }} karyawan tercatat</p>
            </div>
        </div>
        @if ($employees->isEmpty())
            <div class="empty-state">
                <strong>Belum ada data karyawan</strong>
                <p>Tambahkan karyawan untuk mulai menyusun penggajian bulanan.</p>
            </div>
        @else
            <div class="table-wrap mobile-card-table-wrap">
                <table class="mobile-card-table">
                    <thead><tr><th>Nama &amp; posisi</th><th>Gaji pokok bulanan</th><th>Riwayat</th><th>Status</th><th>Perbarui data</th></tr></thead>
                    <tbody>
                    @foreach ($employees as $employee)
                        <tr>
                            <td class="mobile-card-wide">
                                <span class="mobile-table-label" aria-hidden="true">Nama &amp; posisi</span>
                                <strong>{{ $employee->name }}</strong>
                                <small>{{ $employee->position ?: 'Posisi belum diisi' }}</small>
                            </td>
                            <td class="amount"><span class="mobile-table-label" aria-hidden="true">Gaji pokok</span>Rp {{ number_format($employee->monthly_salary_amount, 0, ',', '.') }}</td>
                            <td><span class="mobile-table-label" aria-hidden="true">Riwayat</span>{{ number_format($employee->payrolls_count, 0, ',', '.') }} penggajian</td>
                            <td><span class="badge {{ $employee->is_active ? 'badge-approved' : 'badge-rejected' }}">{{ $employee->is_active ? 'Aktif' : 'Tidak aktif' }}</span></td>
                            <td class="mobile-card-actions">
                                <span class="mobile-table-label" aria-hidden="true">Perbarui data</span>
                                <form method="POST" action="{{ route('employees.update', $employee) }}" class="form-stack">
                                    @csrf
                                    @method('PATCH')
                                    <label class="sr-only" for="employee-name-{{ $employee->id }}">Nama karyawan</label>
                                    <input id="employee-name-{{ $employee->id }}" name="name" value="{{ $employee->name }}" maxlength="255" required>
                                    <label class="sr-only" for="employee-position-{{ $employee->id }}">Jabatan / posisi</label>
                                    <input id="employee-position-{{ $employee->id }}" name="position" value="{{ $employee->position }}" maxlength="255" placeholder="Jabatan / posisi">
                                    <label class="sr-only" for="employee-salary-{{ $employee->id }}">Gaji pokok bulanan</label>
                                    <input id="employee-salary-{{ $employee->id }}" name="monthly_salary_amount" type="number" min="1" step="1" value="{{ $employee->monthly_salary_amount }}" required>
                                    <label for="employee-active-{{ $employee->id }}">Status karyawan</label>
                                    <select id="employee-active-{{ $employee->id }}" name="is_active" required>
                                        <option value="1" @selected($employee->is_active)>Aktif</option>
                                        <option value="0" @selected(! $employee->is_active)>Tidak aktif</option>
                                    </select>
                                    <button class="button button-secondary button-small" type="submit">Simpan perubahan</button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <div class="pagination-wrap">{{ $employees->links() }}</div>
        @endif
    </section>
@endsection
