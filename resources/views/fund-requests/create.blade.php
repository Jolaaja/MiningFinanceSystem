@extends('layouts.app')

@section('title', 'Ajukan dana operasional')
@section('heading', 'Ajukan dana operasional')

@section('content')
    <div class="page-intro page-intro-between">
        <p class="muted">Ajukan dana ke Keuangan sebelum kebutuhan dibayar. Setelah dana dicairkan dan digunakan, kirim LPJ dari halaman Dana operasional.</p>
        <a class="button button-secondary" href="{{ route('fund-requests.index') }}">Kembali ke permintaan dana</a>
    </div>

    @unless ($hasPayoutBankAccount)
        <div class="alert alert-error" role="status">
            Rekening belum diisi. Keuangan tetap dapat mencairkan dana secara tunai, atau Anda dapat
            <a class="text-link" href="{{ route('payout-account.edit') }}">menambahkan rekening pencairan</a>
            untuk menerima transfer.
        </div>
    @endunless

    <details class="panel finance-feature-guide" open>
        <summary class="finance-guide-summary">
            <span>
                <strong>Cara mengajukan dana operasional</strong>
                <small>Isi kebutuhan sebelum dana dibayar, tunggu pencairan, lalu kirim LPJ.</small>
            </span>
            <span aria-hidden="true">⌄</span>
        </summary>
        <div class="finance-guide-steps">
            <div>
                <span>1</span>
                <p><strong>Isi kebutuhan</strong><small>Pilih kategori, unit atau kendaraan, jumlah, dan tenggat dana dibutuhkan.</small></p>
            </div>
            <div>
                <span>2</span>
                <p><strong>Periksa rekening</strong><small>Pastikan rekening penerima sudah lengkap bila pencairan memakai transfer.</small></p>
            </div>
            <div>
                <span>3</span>
                <p><strong>Kirim LPJ setelah dicairkan</strong><small>Catat pemakaian dan unggah bukti nota pada pengajuan bernomor sama.</small></p>
            </div>
        </div>
    </details>

    <section class="panel finance-shortcuts" aria-labelledby="fund-create-shortcuts-heading">
        <div class="panel-heading">
            <div>
                <h3 id="fund-create-shortcuts-heading">Shortcut dana</h3>
                <p class="muted">Buka halaman pendukung sebelum atau sesudah mengajukan dana.</p>
            </div>
        </div>
        <div class="finance-shortcut-grid">
            <a class="finance-shortcut" href="{{ route('payout-account.edit') }}">
                <span aria-hidden="true">RK</span>
                <span><strong>Rekening pencairan</strong><small>Lengkapi atau periksa rekening penerima</small></span>
                <span aria-hidden="true">›</span>
            </a>
            <a class="finance-shortcut" href="{{ route('fund-requests.index') }}">
                <span aria-hidden="true">DA</span>
                <span><strong>Daftar pengajuan</strong><small>Lihat status dan kirim LPJ</small></span>
                <span aria-hidden="true">›</span>
            </a>
            <a class="finance-shortcut" href="{{ route('fund-requests.index', ['lpj_month' => now()->format('Y-m')]) }}">
                <span aria-hidden="true">LPJ</span>
                <span><strong>Monitoring LPJ</strong><small>Buka pertanggungjawaban bulan ini</small></span>
                <span aria-hidden="true">›</span>
            </a>
        </div>
    </section>

    <section class="panel form-panel" aria-labelledby="fund-request-heading">
        <div class="panel-heading">
            <div>
                <h3 id="fund-request-heading">Rincian kebutuhan dana</h3>
                <p class="muted">Dana harus disetujui Keuangan sebelum dicairkan. Ini bukan pencatatan pengeluaran yang sudah terjadi.</p>
            </div>
        </div>

        @if ($categories->isEmpty())
            <div class="alert alert-info" role="status">
                Kategori pengajuan dana belum tersedia. Hubungi Keuangan agar kategori Operasional Lapangan atau Pengeluaran Lainnya diaktifkan; setelah itu Anda dapat mengirim pengajuan.
            </div>
        @else
            <form method="POST" action="{{ route('fund-requests.store') }}" class="form-stack" data-fund-request-form>
                @csrf
                <div class="form-grid">
                    <div class="field">
                        <label for="expense_category_id">Jenis pengeluaran <span class="required">*</span></label>
                        <select id="expense_category_id" name="expense_category_id" required>
                            <option value="">Pilih kategori</option>
                            @foreach ($categories as $category)
                                <option value="{{ $category->id }}" @selected(old('expense_category_id') == $category->id)>{{ $category->name }}</option>
                            @endforeach
                        </select>
                        @error('expense_category_id')<small class="field-error">{{ $message }}</small>@enderror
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
                        <label for="driver_name">Nama sopir/operator pelapor <span class="optional">(opsional)</span></label>
                        <input id="driver_name" name="driver_name" value="{{ old('driver_name') }}" maxlength="255" autocomplete="name">
                        @error('driver_name')<small class="field-error">{{ $message }}</small>@enderror
                    </div>
                    <div class="field">
                        <label for="vehicle_type">Jenis kendaraan terkait <span class="optional">(opsional)</span></label>
                        <select id="vehicle_type" name="vehicle_type">
                            <option value="">Tidak terkait kendaraan</option>
                            @foreach ($vehicleTypes as $value => $label)
                                <option value="{{ $value }}" @selected(old('vehicle_type') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                        @error('vehicle_type')<small class="field-error">{{ $message }}</small>@enderror
                    </div>
                    <div class="field">
                        <label for="vehicle_plate">Nomor kendaraan (opsional)</label>
                        <input id="vehicle_plate" name="vehicle_plate" value="{{ old('vehicle_plate') }}" maxlength="32" placeholder="Contoh: B 1234 XYZ">
                        <small class="form-hint">Jika permintaan terkait kendaraan, lengkapi nama sopir/operator, jenis, dan nomor kendaraan.</small>
                        @error('vehicle_plate')<small class="field-error">{{ $message }}</small>@enderror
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
                        <label for="purpose">Keterangan pengajuan <span class="required">*</span></label>
                        <textarea id="purpose" name="purpose" rows="4" maxlength="2000" required>{{ old('purpose') }}</textarea>
                        <small class="form-hint">Wajib jelaskan kebutuhan, terutama jika memilih Pengeluaran Lainnya. Isi data sopir dan kendaraan bila pengajuan terkait kendaraan.</small>
                        @error('purpose')<small class="field-error">{{ $message }}</small>@enderror
                    </div>
                </div>
                <aside class="fund-request-preview" data-fund-request-preview aria-live="polite">
                    <div class="fund-request-preview-heading">
                        <strong>Ringkasan pengajuan</strong>
                        <span>Periksa kembali sebelum dikirim</span>
                    </div>
                    <dl>
                        <div>
                            <dt>Jenis pengeluaran</dt>
                            <dd data-fund-category>Belum dipilih</dd>
                        </div>
                        <div>
                            <dt>Jumlah kebutuhan</dt>
                            <dd data-fund-amount>Rp 0</dd>
                        </div>
                        <div>
                            <dt>Dibutuhkan paling lambat</dt>
                            <dd data-fund-date>Belum diisi</dd>
                        </div>
                        <div>
                            <dt>Unit / kendaraan</dt>
                            <dd data-fund-vehicle>Umum / tidak terkait unit</dd>
                        </div>
                    </dl>
                </aside>
                <div class="form-actions">
                    <button class="button button-primary" type="submit">Kirim pengajuan dana</button>
                </div>
            </form>
        @endif
    </section>
@endsection
