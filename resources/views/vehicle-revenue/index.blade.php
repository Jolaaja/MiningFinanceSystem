@extends('layouts.app')

@section('title', 'Data Operasional & Pemasukan')
@section('heading', 'Data Operasional & Pemasukan')

@section('content')
    <section class="panel" id="data-operasional">
        <div class="panel-heading">
            <div>
                <h3>Data Operasional</h3>
                <p class="muted">Data kendaraan ditarik otomatis dari catatan pengawas.</p>
            </div>
        </div>

        <form method="GET" action="{{ route('vehicle-revenue.index') }}" class="filter-row">
            <div class="field">
                <label for="operational-date">Tanggal operasional</label>
                <input id="operational-date" name="date" type="date" max="{{ today()->toDateString() }}" value="{{ $date }}">
            </div>
            <div class="field">
                <label for="visit-type">Jenis kendaraan</label>
                <select id="visit-type" name="vehicle_type">
                    <option value="">Semua DT/CD</option>
                    @foreach ($vehicleTypes as $value => $label)
                        <option value="{{ $value }}" @selected(($filters['vehicle_type'] ?? '') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="field">
                <label for="visit-plate">Nomor polisi</label>
                <input id="visit-plate" name="plate" value="{{ $filters['plate'] ?? '' }}" maxlength="32" placeholder="Cari nomor polisi">
            </div>
            <div class="filter-actions">
                <button class="button button-primary" type="submit">Terapkan filter</button>
                @if ($hasFilters)
                    <a class="button button-quiet" href="{{ route('vehicle-revenue.index', ['date' => $date]) }}">Reset</a>
                @endif
            </div>
        </form>

        <div class="operational-stat-grid">
            <div class="field">
                <span class="field-label">DT selesai</span>
                <strong style="font-size: 2rem;">{{ $operationalCounts[App\Models\VehicleVisit::VEHICLE_DUMP_TRUCK] ?? 0 }}</strong>
                <small class="form-hint">unit pada {{ \Illuminate\Support\Carbon::parse($date)->translatedFormat('d F Y') }}</small>
            </div>
            <div class="field">
                <span class="field-label">CD selesai</span>
                <strong style="font-size: 2rem;">{{ $operationalCounts[App\Models\VehicleVisit::VEHICLE_COLT_DIESEL] ?? 0 }}</strong>
                <small class="form-hint">unit pada {{ \Illuminate\Support\Carbon::parse($date)->translatedFormat('d F Y') }}</small>
            </div>
        </div>

        @if ($visits->isEmpty())
            <div class="empty-state">
                <strong>Belum ada catatan kendaraan</strong>
                <p>Catatan yang cocok dengan tanggal dan filter akan tampil di sini.</p>
            </div>
        @else
            <div class="table-wrap mobile-card-table-wrap">
                <table class="mobile-card-table operational-list-table">
                    <thead>
                        <tr>
                            <th>No.</th>
                            <th>Customer</th>
                            <th>Nomor polisi</th>
                            <th>Jenis</th>
                            <th>Jam masuk</th>
                            <th>Jam keluar</th>
                            <th>Status</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($visits as $visit)
                            <tr>
                                <td class="mobile-card-wide"><span class="mobile-table-label">Nomor</span><strong>{{ $visit->visit_number }}</strong></td>
                                <td><span class="mobile-table-label">Customer</span>{{ $visit->customer_name }}</td>
                                <td><span class="mobile-table-label">Nomor polisi</span>{{ $visit->plate_number }}</td>
                                <td><span class="mobile-table-label">Jenis</span>{{ $vehicleTypes[$visit->vehicle_type] ?? $visit->vehicle_type }}</td>
                                <td><span class="mobile-table-label">Jam masuk</span>{{ $visit->arrived_at->format('H:i') }}</td>
                                <td><span class="mobile-table-label">Jam keluar</span>{{ $visit->departed_at?->format('H:i') ?? 'Belum keluar' }}</td>
                                <td><span class="mobile-table-label">Status</span>
                                    @if ($visit->departed_at)
                                        <span class="badge badge-approved">Selesai</span>
                                    @else
                                        <span class="badge badge-pending">Belum keluar</span>
                                    @endif
                                </td>
                                <td class="mobile-card-actions">
                                    <a class="button button-quiet table-actions" href="{{ route('vehicle-revenue.show', $visit) }}">Lihat rincian</a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="pagination-wrap">{{ $visits->links() }}</div>
        @endif
    </section>

    <section class="panel" id="pemasukan-harian">
        <div class="panel-heading">
            <div>
                <h3>Pemasukan Harian</h3>
                <p class="muted">{{ \Illuminate\Support\Carbon::parse($date)->translatedFormat('d F Y') }}</p>
            </div>
            @if ($recap)<span class="badge badge-approved">Terkunci</span>@endif
        </div>

        @if ($recap)
            <div class="table-wrap">
                <table>
                    <thead><tr><th>Customer</th><th>Jenis</th><th>Jumlah</th><th>Tarif</th><th>Total</th></tr></thead>
                    <tbody>
                        @foreach ($recap->lines as $line)
                            <tr>
                                <td>{{ $line->customer_name === '*' ? 'Semua customer' : $line->customer_name }}</td>
                                <td>{{ $vehicleTypes[$line->vehicle_type] ?? $line->vehicle_type }}</td>
                                <td>{{ number_format($line->vehicle_count, 0, ',', '.') }}</td>
                                <td class="amount">Rp {{ number_format($line->unit_rate, 0, ',', '.') }}</td>
                                <td class="amount">Rp {{ number_format($line->amount, 0, ',', '.') }}</td>
                            </tr>
                        @endforeach
                        <tr><th colspan="4">Total pemasukan</th><th class="amount">Rp {{ number_format($recap->total_amount, 0, ',', '.') }}</th></tr>
                    </tbody>
                </table>
            </div>
        @elseif ($previewLines->isEmpty())
            <div class="empty-state">
                <strong>Belum ada kendaraan selesai keluar</strong>
                <p>Pemasukan harian akan tersedia setelah data pengawas selesai dicatat.</p>
            </div>
        @else
            <div class="table-wrap">
                <table>
                    <thead><tr><th>Customer</th><th>Jenis</th><th>Jumlah</th><th>Tarif</th><th>Total</th></tr></thead>
                    <tbody>
                        @foreach ($previewLines as $line)
                            <tr>
                                <td>{{ $line['customer_name'] === '*' ? 'Semua customer' : $line['customer_name'] }}</td>
                                <td>{{ $vehicleTypes[$line['vehicle_type']] ?? $line['vehicle_type'] }}</td>
                                <td>{{ number_format($line['vehicle_count'], 0, ',', '.') }}</td>
                                <td class="amount">{{ $line['unit_rate'] === null ? 'Tarif belum ada' : 'Rp '.number_format($line['unit_rate'], 0, ',', '.') }}</td>
                                <td class="amount">{{ $line['amount'] === null ? '—' : 'Rp '.number_format($line['amount'], 0, ',', '.') }}</td>
                            </tr>
                        @endforeach
                        <tr><th colspan="4">Total pemasukan</th><th class="amount">Rp {{ number_format($previewLines->sum('amount'), 0, ',', '.') }}</th></tr>
                    </tbody>
                </table>
            </div>

            @if ($hasMissingRates)
                <p class="alert alert-error">Lengkapi tarif DT/CD pada tanggal ini sebelum mengunci rekap.</p>
            @else
                <form method="POST" action="{{ route('vehicle-revenue.lock') }}" class="form-actions">
                    @csrf
                    <input type="hidden" name="recap_date" value="{{ $date }}">
                    <button class="button button-primary" type="submit" onclick="return confirm('Kunci rekap pemasukan tanggal ini? Rekap yang dikunci tidak dapat diubah.')">Kunci pemasukan harian</button>
                </form>
            @endif
        @endif

        <div class="record-heading vehicle-income-detail-link">
            <div>
                <strong>Rincian kendaraan</strong>
                <p class="muted">Nama customer, nomor polisi, jenis kendaraan, jam masuk/keluar, dan foto.</p>
            </div>
            <a class="button button-secondary" href="{{ route('vehicle-revenue.index', ['date' => $date]) }}#data-operasional">Lihat rincian kendaraan</a>
        </div>
    </section>

    <section class="panel form-panel" id="pengaturan-tarif">
        <div class="panel-heading">
            <div>
                <h3>Pengaturan Tarif</h3>
                <p class="muted">Tarif DT/CD berlaku berdasarkan tanggal efektif.</p>
            </div>
        </div>

        <form method="POST" action="{{ route('vehicle-revenue.rates.store') }}" class="form-stack">
            @csrf
            <input type="hidden" name="date" value="{{ $date }}">
            <div class="form-grid">
                <div class="field">
                    <label for="effective-from">Tanggal mulai berlaku</label>
                    <input id="effective-from" name="effective_from" type="date" value="{{ $selectedRates->first()?->effective_from?->toDateString() ?? $date }}" required>
                    @error('effective_from')<small class="field-error">{{ $message }}</small>@enderror
                </div>
                <div class="field">
                    <label for="dt-rate">Tarif DT</label>
                    <input id="dt-rate" name="dt_rate" type="number" min="1" step="1" inputmode="numeric" value="{{ $selectedRates[\App\Models\VehicleVisit::VEHICLE_DUMP_TRUCK]?->rate }}" placeholder="Contoh: 1200000" required>
                    @error('dt_rate')<small class="field-error">{{ $message }}</small>@enderror
                </div>
                <div class="field">
                    <label for="cd-rate">Tarif CD</label>
                    <input id="cd-rate" name="cd_rate" type="number" min="1" step="1" inputmode="numeric" value="{{ $selectedRates[\App\Models\VehicleVisit::VEHICLE_COLT_DIESEL]?->rate }}" placeholder="Contoh: 300000" required>
                    @error('cd_rate')<small class="field-error">{{ $message }}</small>@enderror
                </div>
            </div>
            <div class="form-actions">
                <button class="button button-primary" type="submit">Simpan tarif</button>
            </div>
        </form>

        <details class="panel-subsection">
            <summary><strong>Salin tarif</strong></summary>
            <form method="POST" action="{{ route('vehicle-revenue.rates.copy') }}" class="form-grid">
                @csrf
                <input type="hidden" name="date" value="{{ $date }}">
                <div class="field">
                    <label for="source-date">Dari tanggal</label>
                    <input id="source-date" name="source_date" type="date" value="{{ $date }}" required>
                </div>
                <div class="field">
                    <label for="target-date">Ke tanggal</label>
                    <input id="target-date" name="target_date" type="date" value="{{ $date }}" required>
                </div>
                <div class="filter-actions">
                    <button class="button button-secondary" type="submit">Salin tarif</button>
                </div>
            </form>
        </details>

        <div class="panel-heading rate-history-heading">
            <div><h3>Riwayat tarif</h3><p class="muted">Perubahan tarif dan tanggal berlaku.</p></div>
        </div>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Berlaku mulai</th><th>Jenis</th><th>Tarif</th><th>Diubah oleh</th></tr></thead>
                <tbody>
                    @forelse ($rates as $rate)
                        <tr>
                            <td>{{ $rate->effective_from->format('d M Y') }}</td>
                            <td>{{ $vehicleTypes[$rate->vehicle_type] ?? $rate->vehicle_type }}</td>
                            <td class="amount">Rp {{ number_format($rate->rate, 0, ',', '.') }}</td>
                            <td>{{ $rate->updater->name }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4">Belum ada tarif.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="pagination-wrap">{{ $rates->links() }}</div>
    </section>
@endsection
