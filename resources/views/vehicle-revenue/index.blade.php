@extends('layouts.app')

@section('title', 'Riwayat Kendaraan & Rekap Pemasukan')
@section('heading', 'Riwayat Kendaraan & Rekap Pemasukan')

@section('content')
    <div class="page-intro">
        <p class="muted">Periksa dokumentasi kendaraan harian, atur tarif yang berlaku, lalu kunci rekap pemasukan setelah data selesai diperiksa.</p>
    </div>

    <section class="panel">
        <form method="GET" action="{{ route('vehicle-revenue.index') }}" class="filter-row">
            <div class="field"><label for="recap-date">Tanggal rekap</label><input id="recap-date" name="date" type="date" max="{{ today()->toDateString() }}" value="{{ $date }}"></div>
            <div class="field"><label for="visit-customer">Customer</label><select id="visit-customer" name="customer"><option value="">Semua customer</option>@foreach ($customers as $customer)<option value="{{ $customer }}" @selected(($filters['customer'] ?? '') === $customer)>{{ $customer }}</option>@endforeach</select></div>
            <div class="field"><label for="visit-type">Jenis kendaraan</label><select id="visit-type" name="vehicle_type"><option value="">DT dan CD</option>@foreach ($vehicleTypes as $value => $label)<option value="{{ $value }}" @selected(($filters['vehicle_type'] ?? '') === $value)>{{ $label }}</option>@endforeach</select></div>
            <div class="field"><label for="visit-plate">Nomor polisi</label><input id="visit-plate" name="plate" value="{{ $filters['plate'] ?? '' }}" maxlength="32" placeholder="Cari nomor polisi"></div>
            <div class="filter-actions"><button class="button button-primary" type="submit">Terapkan filter</button>@if ($hasFilters)<a class="button button-quiet" href="{{ route('vehicle-revenue.index', ['date' => $date]) }}">Reset</a>@endif</div>
        </form>
    </section>

    <section class="panel">
        <div class="panel-heading"><div><h3>Riwayat kendaraan · {{ \Illuminate\Support\Carbon::parse($date)->translatedFormat('d F Y') }}</h3><p class="muted">Kendaraan masuk dan keluar beserta foto dokumentasinya.</p></div></div>
        @if ($visits->isEmpty())
            <div class="empty-state"><strong>Belum ada catatan kendaraan</strong><p>Catatan yang cocok dengan tanggal dan filter ini akan tampil di sini.</p></div>
        @else
            <div class="table-wrap"><table>
                <thead><tr><th>No.</th><th>Customer & kendaraan</th><th>Nomor polisi</th><th>Jam masuk</th><th>Jam keluar</th><th>Dokumentasi</th><th>Dicatat oleh</th></tr></thead>
                <tbody>
                    @foreach ($visits as $visit)
                        <tr>
                            <td><strong>{{ $visit->visit_number }}</strong></td>
                            <td>{{ $visit->customer_name }}<small>{{ $vehicleTypes[$visit->vehicle_type] ?? $visit->vehicle_type }}</small></td>
                            <td>{{ $visit->plate_number }}</td>
                            <td>{{ $visit->arrived_at->format('H:i') }}</td>
                            <td>{{ $visit->departed_at?->format('H:i') ?? 'Belum keluar' }}</td>
                            <td><a class="text-link" href="{{ route('vehicle-revenue.photo', [$visit, 'arrival']) }}" target="_blank" rel="noopener">Foto masuk</a>@if ($visit->departure_photo_path) · <a class="text-link" href="{{ route('vehicle-revenue.photo', [$visit, 'departure']) }}" target="_blank" rel="noopener">Foto keluar</a>@endif</td>
                            <td>{{ $visit->recorder->name }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table></div>
            <div class="pagination-wrap">{{ $visits->links() }}</div>
        @endif
    </section>

    <section class="panel">
        <div class="panel-heading"><div><h3>Rekap pemasukan harian</h3><p class="muted">{{ $recap ? 'Rekap sudah dikunci dan tarifnya tersimpan.' : 'Hitungan sementara memakai kendaraan yang sudah dicatat keluar.' }}</p></div>@if ($recap)<span class="badge badge-approved">Terkunci</span>@endif</div>
        @if ($recap)
            <div class="table-wrap"><table><thead><tr><th>Customer</th><th>Jenis</th><th>Jumlah</th><th>Tarif</th><th>Total</th></tr></thead><tbody>
                @foreach ($recap->lines as $line)<tr><td>{{ $line->customer_name }}</td><td>{{ $vehicleTypes[$line->vehicle_type] ?? $line->vehicle_type }}</td><td>{{ number_format($line->vehicle_count, 0, ',', '.') }}</td><td class="amount">Rp {{ number_format($line->unit_rate, 0, ',', '.') }}</td><td class="amount">Rp {{ number_format($line->amount, 0, ',', '.') }}</td></tr>@endforeach
                <tr><th colspan="4">Total harian</th><th class="amount">Rp {{ number_format($recap->total_amount, 0, ',', '.') }}</th></tr>
            </tbody></table></div>
            <p class="muted">Dikunci oleh {{ $recap->locker->name }} pada {{ $recap->locked_at->format('d M Y, H:i') }}.</p>
        @elseif ($previewLines->isEmpty())
            <div class="empty-state"><strong>Belum ada kendaraan selesai keluar pada tanggal ini</strong><p>Rekap akan tersedia setelah kendaraan masuk dan keluar tercatat.</p></div>
        @else
            <div class="table-wrap"><table><thead><tr><th>Customer</th><th>Jenis</th><th>Jumlah</th><th>Tarif berlaku</th><th>Total</th></tr></thead><tbody>
                @foreach ($previewLines as $line)<tr><td>{{ $line['customer_name'] }}</td><td>{{ $vehicleTypes[$line['vehicle_type']] ?? $line['vehicle_type'] }}</td><td>{{ number_format($line['vehicle_count'], 0, ',', '.') }}</td><td class="amount">{{ $line['unit_rate'] === null ? 'Tarif belum ada' : 'Rp '.number_format($line['unit_rate'], 0, ',', '.') }}</td><td class="amount">{{ $line['amount'] === null ? '—' : 'Rp '.number_format($line['amount'], 0, ',', '.') }}</td></tr>@endforeach
                <tr><th colspan="4">Total sementara</th><th class="amount">Rp {{ number_format($previewLines->sum('amount'), 0, ',', '.') }}</th></tr>
            </tbody></table></div>
            @if ($hasMissingRates)<p class="alert alert-error">Lengkapi tarif yang belum tersedia sebelum mengunci rekap.</p>@else
                <form method="POST" action="{{ route('vehicle-revenue.lock') }}" class="form-actions">
                    @csrf<input type="hidden" name="recap_date" value="{{ $date }}">
                    <button class="button button-primary" type="submit" onclick="return confirm('Kunci rekap pemasukan tanggal ini? Rekap yang dikunci tidak dapat diubah.')">Periksa dan kunci rekap</button>
                </form>
            @endif
        @endif
    </section>

    <section class="panel form-panel">
        <div class="panel-heading"><div><h3>Tarif customer per jenis kendaraan</h3><p class="muted">Tambahkan tarif baru dengan tanggal berlaku. Catatan dan rekap terkunci sebelumnya tidak berubah.</p></div></div>
        <form method="POST" action="{{ route('vehicle-revenue.rates.store') }}" class="form-stack">
            @csrf<input type="hidden" name="date" value="{{ $date }}">
            <div class="form-grid">
                <div class="field"><label for="rate-customer">Customer <span class="required">*</span></label><input id="rate-customer" name="customer_name" list="vehicle-rate-customers" maxlength="255" required><datalist id="vehicle-rate-customers">@foreach ($customers as $customer)<option value="{{ $customer }}">@endforeach</datalist>@error('customer_name')<small class="field-error">{{ $message }}</small>@enderror</div>
                <div class="field"><label for="rate-type">Jenis kendaraan <span class="required">*</span></label><select id="rate-type" name="vehicle_type" required><option value="">Pilih jenis</option>@foreach ($vehicleTypes as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach</select>@error('vehicle_type')<small class="field-error">{{ $message }}</small>@enderror</div>
                <div class="field"><label for="rate-amount">Tarif per kendaraan <span class="required">*</span></label><input id="rate-amount" name="rate" type="number" min="1" step="1" inputmode="numeric" required>@error('rate')<small class="field-error">{{ $message }}</small>@enderror</div>
                <div class="field"><label for="rate-effective">Berlaku mulai <span class="required">*</span></label><input id="rate-effective" name="effective_from" type="date" required value="{{ $date }}">@error('effective_from')<small class="field-error">{{ $message }}</small>@enderror</div>
            </div>
            <div class="form-actions"><button class="button button-secondary" type="submit">Simpan tarif</button></div>
        </form>
        <div class="table-wrap"><table><thead><tr><th>Customer</th><th>Jenis</th><th>Berlaku mulai</th><th>Tarif</th><th>Diubah oleh</th></tr></thead><tbody>
            @forelse ($rates as $rate)<tr><td>{{ $rate->customer_name }}</td><td>{{ $vehicleTypes[$rate->vehicle_type] ?? $rate->vehicle_type }}</td><td>{{ $rate->effective_from->format('d M Y') }}</td><td class="amount">Rp {{ number_format($rate->rate, 0, ',', '.') }}</td><td>{{ $rate->updater->name }}</td></tr>@empty<tr><td colspan="5">Belum ada tarif.</td></tr>@endforelse
        </tbody></table></div>
        <div class="pagination-wrap">{{ $rates->links() }}</div>
    </section>
@endsection
