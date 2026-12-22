@extends('layouts.app')

@section('title', 'Buat invoice customer')
@section('heading', 'Buat invoice customer')

@section('content')
    <div class="page-intro {{ $source === 'manual' ? 'manual-invoice-create-intro' : '' }}">
        <p class="muted">Buat tagihan dari perjalanan pesanan atau terbitkan invoice manual untuk barang dan jasa lainnya.</p>
    </div>

    <details class="panel finance-feature-guide {{ $source === 'manual' ? 'manual-invoice-create-guide' : '' }}" open>
        <summary class="finance-guide-summary">
            <span>
                <strong>Cara membuat invoice customer</strong>
                <small>Pilih sumber invoice, lengkapi rincian, cek pratinjau, lalu terbitkan.</small>
            </span>
            <span aria-hidden="true">⌄</span>
        </summary>
        <div class="finance-guide-steps">
            <div>
                <span>1</span>
                <p><strong>Pilih sumber invoice</strong><small>Gunakan pesanan untuk perjalanan atau manual untuk tagihan lainnya.</small></p>
            </div>
            <div>
                <span>2</span>
                <p><strong>Lengkapi rincian</strong><small>Pilih perjalanan yang disetujui atau isi pelanggan, tanggal, dan baris invoice.</small></p>
            </div>
            <div>
                <span>3</span>
                <p><strong>Cek pratinjau dan terbitkan</strong><small>Total dihitung otomatis dari nilai perjalanan atau rincian barang dan jasa.</small></p>
            </div>
        </section>
    </details>

    <section class="panel finance-shortcuts {{ $source === 'manual' ? 'manual-invoice-create-shortcuts' : '' }}" aria-labelledby="invoice-create-shortcuts-heading">
        <div class="panel-heading">
            <div>
                <h3 id="invoice-create-shortcuts-heading">Shortcut invoice</h3>
                <p class="muted">Buka data pendukung sebelum membuat atau mengirim invoice.</p>
            </div>
        </div>
        <div class="finance-shortcut-grid">
            <a class="finance-shortcut" href="{{ route('customer-invoices.index') }}">
                <span aria-hidden="true">INV</span>
                <span><strong>Daftar invoice</strong><small>Lihat status pembayaran invoice</small></span>
                <span aria-hidden="true">›</span>
            </a>
            <a class="finance-shortcut" href="{{ route('delivery-orders.index') }}">
                <span aria-hidden="true">PS</span>
                <span><strong>Pesanan & DP</strong><small>Periksa pesanan dan penerimaan</small></span>
                <span aria-hidden="true">›</span>
            </a>
            <a class="finance-shortcut" href="{{ route('deliveries.index', ['status' => 'approved']) }}">
                <span aria-hidden="true">MB</span>
                <span><strong>Perjalanan disetujui</strong><small>Lihat perjalanan yang dapat ditagihkan</small></span>
                <span aria-hidden="true">›</span>
            </a>
        </div>
    </section>

    <section class="panel form-panel {{ $source === 'manual' ? 'manual-invoice-create-panel' : '' }}">
        <nav class="invoice-source-options" aria-label="Pilih sumber invoice">
            <a class="button {{ $source === 'order' ? 'button-primary' : 'button-secondary' }}" href="{{ route('customer-invoices.create', ['source' => 'order']) }}" @if ($source === 'order') aria-current="page" @endif>
                Dari pesanan
            </a>
            <a class="button {{ $source === 'vehicle' ? 'button-primary' : 'button-secondary' }}" href="{{ route('customer-invoices.create', ['source' => 'vehicle']) }}" @if ($source === 'vehicle') aria-current="page" @endif>
                Dari DT/CD operasional
            </a>
            <a class="button {{ $source === 'manual' ? 'button-primary' : 'button-secondary' }}" href="{{ route('customer-invoices.create', ['source' => 'manual']) }}" @if ($source === 'manual') aria-current="page" @endif>
                Manual / lainnya
            </a>
        </nav>

        @if ($source === 'vehicle')
            <form method="GET" action="{{ route('customer-invoices.create') }}" class="form-stack">
                <input type="hidden" name="source" value="vehicle">
                <section class="manual-invoice-section">
                    <div class="manual-invoice-section-heading">
                        <span>01</span>
                        <div>
                            <h3>Pilih pelanggan dan tanggal transaksi</h3>
                            <p class="muted">Sistem mengambil kendaraan DT/CD yang sudah selesai keluar pada tanggal tersebut.</p>
                        </div>
                    </div>
                    <div class="form-grid">
                        <div class="field">
                            <label for="vehicle_customer">Nama pelanggan <span class="required">*</span></label>
                            <select id="vehicle_customer" name="vehicle_customer" required>
                                <option value="">Pilih pelanggan</option>
                                @foreach ($vehicleCustomers as $customer)
                                    <option value="{{ $customer }}" @selected($vehicleCustomer === $customer)>{{ $customer }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="field">
                            <label for="vehicle_transaction_date">Tanggal transaksi <span class="required">*</span></label>
                            <input id="vehicle_transaction_date" name="vehicle_transaction_date" type="date" max="{{ today()->toDateString() }}" value="{{ $vehicleTransactionDate }}" required>
                        </div>
                    </div>
                    <div class="form-actions">
                        <button class="button button-secondary" type="submit">Cari transaksi</button>
                    </div>
                </section>
            </form>

            <section class="manual-invoice-section" aria-labelledby="vehicle-invoice-preview-heading">
                <div class="manual-invoice-section-heading">
                    <span>02</span>
                    <div>
                        <h3 id="vehicle-invoice-preview-heading">Preview invoice DT/CD</h3>
                        <p class="muted">Jumlah dan tarif dihitung otomatis dari data operasional.</p>
                    </div>
                </div>

                @if ($vehicleCustomer === '' || ! request()->filled('vehicle_transaction_date'))
                    <div class="empty-state">
                        <strong>Pilih pelanggan dan tanggal</strong>
                        <p>Hasil transaksi DT/CD akan tampil di sini.</p>
                    </div>
                @elseif ($vehiclePreview->isEmpty())
                    <div class="empty-state">
                        <strong>Belum ada transaksi yang dapat ditagihkan</strong>
                        <p>Pastikan data sudah selesai keluar, tarif tanggal tersebut sudah disimpan, dan belum dibuat invoice sebelumnya.</p>
                    </div>
                @else
                    <div class="table-wrap">
                        <table>
                            <thead><tr><th>Jenis</th><th>Jumlah kendaraan</th><th>Tarif</th><th>Total</th></tr></thead>
                            <tbody>
                                @foreach ($vehiclePreview as $line)
                                    <tr>
                                        <td>{{ $line['label'] }}</td>
                                        <td>{{ $line['count'] }}</td>
                                        <td>Rp {{ number_format($line['unit_rate'], 0, ',', '.') }}</td>
                                        <td>Rp {{ number_format($line['amount'], 0, ',', '.') }}</td>
                                    </tr>
                                @endforeach
                                <tr><th colspan="3">Total tagihan</th><th>Rp {{ number_format($vehiclePreviewTotal, 0, ',', '.') }}</th></tr>
                            </tbody>
                        </table>
                    </div>

                    <form method="POST" action="{{ route('customer-invoices.store') }}" class="form-stack">
                        @csrf
                        <input type="hidden" name="source" value="vehicle">
                        <input type="hidden" name="vehicle_customer" value="{{ $vehicleCustomer }}">
                        <input type="hidden" name="vehicle_transaction_date" value="{{ $vehicleTransactionDate }}">
                        <div class="form-grid">
                            <div class="field">
                                <label for="vehicle_due_date">Jatuh tempo</label>
                                <input id="vehicle_due_date" name="due_date" type="date" min="{{ $vehicleTransactionDate }}" value="{{ old('due_date', \Illuminate\Support\Carbon::parse($vehicleTransactionDate)->addDays(14)->toDateString()) }}">
                                @error('due_date')<small class="field-error">{{ $message }}</small>@enderror
                            </div>
                            <div class="field">
                                <label for="vehicle_paper_size">Ukuran kertas</label>
                                <select id="vehicle_paper_size" name="paper_size">
                                    <option value="a4">A4</option>
                                    <option value="a5">A5</option>
                                    <option value="letter">Letter</option>
                                </select>
                            </div>
                            <div class="field">
                                <label for="vehicle_recipient_label">Label penerima</label>
                                <select id="vehicle_recipient_label" name="recipient_label">
                                    @foreach (\App\Models\CustomerInvoice::RECIPIENT_LABELS as $value => $label)
                                        <option value="{{ $value }}">{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                        <div class="form-actions">
                            <button class="button button-primary" type="submit">Terbitkan invoice</button>
                        </div>
                    </form>
                @endif
            </section>
        @elseif ($source === 'manual')
            @php
                $manualItems = old('items');
                if (! is_array($manualItems) || $manualItems === []) {
                    $manualItems = [['description' => '', 'quantity' => '1', 'unit' => 'unit', 'unit_price' => '']];
                }
                $manualItemIndexes = array_map('intval', array_keys($manualItems));
                $nextManualItemIndex = max($manualItemIndexes) + 1;
            @endphp
            <form method="POST" action="{{ route('customer-invoices.store') }}" class="form-stack manual-invoice-form" data-manual-invoice-form>
                @csrf
                <input type="hidden" name="source" value="manual">
                <a class="manual-invoice-preview-jump" href="#manual-invoice-preview">Lihat pratinjau invoice</a>
                <div class="manual-invoice-editor-layout">
                    <div class="manual-invoice-editor-fields">
                        <section class="manual-invoice-section" aria-labelledby="manual-invoice-customer-heading">
                            <div class="manual-invoice-section-heading">
                                <span>01</span>
                                <div>
                                    <h3 id="manual-invoice-customer-heading">Pelanggan dan tanggal</h3>
                                    <p class="muted">Isi penerima invoice dan informasi penagihan.</p>
                                </div>
                            </div>
                            <div class="form-grid">
                                <div class="field">
                                    <label for="customer_name">Nama pelanggan / perusahaan <span class="required">*</span></label>
                                    <input id="customer_name" name="customer_name" value="{{ old('customer_name') }}" maxlength="255" autocomplete="organization" required>
                                    @error('customer_name')<small class="field-error">{{ $message }}</small>@enderror
                                </div>
                                <div class="field">
                                    <label for="customer_email">Email pelanggan <span class="optional">(opsional)</span></label>
                                    <input id="customer_email" name="customer_email" type="email" value="{{ old('customer_email') }}" maxlength="255" autocomplete="email">
                                    @error('customer_email')<small class="field-error">{{ $message }}</small>@enderror
                                </div>
                                <div class="field">
                                    <label for="customer_phone">Nomor telepon <span class="optional">(opsional)</span></label>
                                    <input id="customer_phone" name="customer_phone" type="tel" value="{{ old('customer_phone') }}" maxlength="32" autocomplete="tel">
                                    @error('customer_phone')<small class="field-error">{{ $message }}</small>@enderror
                                </div>
                                <div class="field">
                                    <label for="customer_address">Alamat pelanggan <span class="optional">(opsional)</span></label>
                                    <textarea id="customer_address" name="customer_address" rows="2" maxlength="2000" autocomplete="street-address">{{ old('customer_address') }}</textarea>
                                    @error('customer_address')<small class="field-error">{{ $message }}</small>@enderror
                                </div>
                                <div class="field">
                                    <label for="invoice_date">Tanggal invoice <span class="required">*</span></label>
                                    <input id="invoice_date" name="invoice_date" type="date" max="{{ today()->toDateString() }}" value="{{ old('invoice_date', today()->toDateString()) }}" required>
                                    @error('invoice_date')<small class="field-error">{{ $message }}</small>@enderror
                                </div>
                                <div class="field">
                                    <label for="due_date">Jatuh tempo <span class="optional">(opsional)</span></label>
                                    <input id="due_date" name="due_date" type="date" min="{{ old('invoice_date', today()->toDateString()) }}" value="{{ old('due_date') }}">
                                    @error('due_date')<small class="field-error">{{ $message }}</small>@enderror
                                </div>
                                <div class="field">
                                    <label for="paper_size">Ukuran kertas invoice</label>
                                    <select id="paper_size" name="paper_size" data-manual-invoice-paper-size required>
                                        <option value="a4" @selected(old('paper_size', 'a4') === 'a4')>A4 · 210 × 297 mm</option>
                                        <option value="a5" @selected(old('paper_size') === 'a5')>A5 · 148 × 210 mm</option>
                                        <option value="letter" @selected(old('paper_size') === 'letter')>Letter · 8.5 × 11 in</option>
                                    </select>
                                    <small class="form-hint">Ukuran preview dan hasil cetak akan mengikuti pilihan ini.</small>
                                    @error('paper_size')<small class="field-error">{{ $message }}</small>@enderror
                                </div>
                                <div class="field">
                                    <label for="recipient_label">Label penerima invoice</label>
                                    <select id="recipient_label" name="recipient_label" data-manual-invoice-recipient-label required>
                                        @foreach (\App\Models\CustomerInvoice::RECIPIENT_LABELS as $value => $label)
                                            <option value="{{ $value }}" @selected(old('recipient_label', \App\Models\CustomerInvoice::DEFAULT_RECIPIENT_LABEL) === $value)>{{ $label }}</option>
                                        @endforeach
                                    </select>
                                    @error('recipient_label')<small class="field-error">{{ $message }}</small>@enderror
                                </div>
                                <div class="field">
                                    <label for="customer_reference">Referensi tambahan <span class="optional">(opsional)</span></label>
                                    <input id="customer_reference" name="customer_reference" value="{{ old('customer_reference') }}" maxlength="100" placeholder="Nomor kontrak atau PO">
                                    @error('customer_reference')<small class="field-error">{{ $message }}</small>@enderror
                                </div>
                            </div>
                        </section>
                        <div class="manual-invoice-items">
                            <div class="panel-heading">
                                <div>
                                    <h3>02 · Rincian barang / jasa</h3>
                                    <p class="muted">Total setiap baris dihitung dari jumlah dikali harga satuan.</p>
                                </div>
                                <button class="button button-secondary button-small" type="button" data-add-manual-invoice-row>＋ Tambah rincian</button>
                            </div>
                            <div class="manual-invoice-item-list" data-manual-invoice-items data-next-index="{{ $nextManualItemIndex }}">
                                @foreach ($manualItems as $index => $item)
                                    @php($item = is_array($item) ? $item : [])
                                    <fieldset class="manual-invoice-item" data-manual-invoice-row>
                                        <legend>Rincian <span data-manual-invoice-row-number>{{ $loop->iteration }}</span></legend>
                                        <div class="manual-invoice-item-fields">
                                            <div class="field">
                                                <label for="item-description-{{ $index }}">Uraian <span class="required">*</span></label>
                                                <input id="item-description-{{ $index }}" name="items[{{ $index }}][description]" value="{{ $item['description'] ?? '' }}" maxlength="255" data-manual-item-description required>
                                                @error("items.{$index}.description")<small class="field-error">{{ $message }}</small>@enderror
                                            </div>
                                            <div class="field">
                                                <label for="item-quantity-{{ $index }}">Jumlah <span class="required">*</span></label>
                                                <input id="item-quantity-{{ $index }}" name="items[{{ $index }}][quantity]" type="number" min="0.01" max="999999.99" step="0.01" value="{{ $item['quantity'] ?? '1' }}" data-manual-item-quantity required>
                                                @error("items.{$index}.quantity")<small class="field-error">{{ $message }}</small>@enderror
                                            </div>
                                            <div class="field">
                                                <label for="item-unit-{{ $index }}">Satuan</label>
                                                <input id="item-unit-{{ $index }}" name="items[{{ $index }}][unit]" value="{{ $item['unit'] ?? 'unit' }}" maxlength="16" data-manual-item-unit>
                                                @error("items.{$index}.unit")<small class="field-error">{{ $message }}</small>@enderror
                                            </div>
                                            <div class="field">
                                                <label for="item-price-{{ $index }}">Harga satuan (Rp) <span class="required">*</span></label>
                                                <input id="item-price-{{ $index }}" name="items[{{ $index }}][unit_price]" type="number" min="1" max="999999999" step="1" value="{{ $item['unit_price'] ?? '' }}" data-manual-item-price required>
                                                @error("items.{$index}.unit_price")<small class="field-error">{{ $message }}</small>@enderror
                                            </div>
                                        </div>
                                        <button class="button button-quiet button-small" type="button" data-remove-manual-invoice-row>Hapus rincian</button>
                                    </fieldset>
                                @endforeach
                            </div>
                            @error('items')<small class="field-error">{{ $message }}</small>@enderror
                            @error('items.*')<small class="field-error">{{ $message }}</small>@enderror
                        </div>
                        <section class="manual-invoice-section manual-invoice-notes" aria-labelledby="manual-invoice-notes-heading">
                            <div class="manual-invoice-section-heading">
                                <span>03</span>
                                <div>
                                    <h3 id="manual-invoice-notes-heading">Catatan tambahan <small>Opsional</small></h3>
                                    <p class="muted">Tambahkan syarat pembayaran atau informasi khusus untuk pelanggan.</p>
                                </div>
                            </div>
                            <div class="form-grid">
                                <div class="field">
                                    <label for="payment_terms">Syarat pembayaran</label>
                                    <textarea id="payment_terms" name="payment_terms" rows="2" maxlength="1000" placeholder="Contoh: Pembayaran dalam 14 hari sejak tanggal invoice.">{{ old('payment_terms') }}</textarea>
                                    @error('payment_terms')<small class="field-error">{{ $message }}</small>@enderror
                                </div>
                                <div class="field">
                                    <label for="notes">Catatan</label>
                                    <textarea id="notes" name="notes" rows="2" maxlength="2000">{{ old('notes') }}</textarea>
                                    @error('notes')<small class="field-error">{{ $message }}</small>@enderror
                                </div>
                            </div>
                        </section>
                    </div>

                    <aside class="manual-invoice-preview" id="manual-invoice-preview" data-manual-invoice-preview aria-live="polite">
                        <div class="manual-invoice-preview-heading">
                            <div>
                                <span>LIVE PREVIEW</span>
                                <h3>Dokumen invoice</h3>
                            </div>
                            <div class="manual-invoice-preview-actions">
                                <span class="manual-invoice-draft-badge">Draft · <span data-manual-preview-paper-size-label>A4</span></span>
                                <button class="button button-secondary button-small" type="button" data-invoice-print>Cetak / Simpan PDF</button>
                                <small>Pilih “Simpan sebagai PDF”; matikan “Header dan footer” bila URL browser masih muncul.</small>
                            </div>
                        </div>
                        <article class="manual-invoice-paper" data-manual-invoice-paper data-paper-size="{{ old('paper_size', 'a4') }}">
                            <header class="manual-invoice-paper-header">
                                <div class="manual-invoice-paper-company">
                                    <img src="{{ asset('images/nkm-mark.svg') }}" alt="" width="42" height="42">
                                    <strong>CV Nadia Karya Mandiri<small>Tagihan pelanggan</small></strong>
                                </div>
                                <div class="manual-invoice-paper-number">
                                    <span>INVOICE</span>
                                    <strong>DRAFT</strong>
                                </div>
                            </header>
                            <div class="manual-invoice-paper-rule"></div>
                            <section class="manual-invoice-paper-parties">
                                <div>
                                    <span class="manual-invoice-recipient-label" data-manual-preview-recipient-label>{{ \App\Models\CustomerInvoice::recipientLabelText(old('recipient_label')) }}</span>
                                    <strong data-manual-preview-customer>Nama pelanggan</strong>
                                    <small data-manual-preview-address data-manual-preview-address-row></small>
                                    <small data-manual-preview-email data-manual-preview-email-row hidden></small>
                                    <small data-manual-preview-phone data-manual-preview-phone-row hidden></small>
                                </div>
                                <dl>
                                    <div><dt>Nomor invoice</dt><dd>Dibuat saat diterbitkan</dd></div>
                                    <div><dt>Tanggal invoice</dt><dd data-manual-preview-invoice-date>—</dd></div>
                                    <div><dt>Jatuh tempo</dt><dd data-manual-preview-due-date>—</dd></div>
                                    <div data-manual-preview-reference-row hidden>
                                        <dt>Referensi</dt>
                                        <dd data-manual-preview-reference></dd>
                                    </div>
                                </dl>
                            </section>
                            <div class="manual-invoice-paper-table-wrap">
                                <table class="manual-invoice-preview-table">
                                    <thead>
                                        <tr><th>Uraian</th><th>Jumlah</th><th>Harga</th><th>Total</th></tr>
                                    </thead>
                                    <tbody data-manual-preview-lines>
                                        <tr><td class="invoice-preview-empty" colspan="4">Tambahkan rincian untuk melihat pratinjau.</td></tr>
                                    </tbody>
                                </table>
                            </div>
                            <div class="manual-invoice-paper-total">
                                <span>Total invoice</span>
                                <strong data-manual-preview-total>Rp 0</strong>
                            </div>
                            <section class="manual-invoice-paper-notes">
                                <div data-manual-preview-terms-row hidden>
                                    <strong>Syarat pembayaran</strong>
                                    <span data-manual-preview-terms></span>
                                </div>
                                <div data-manual-preview-notes-row hidden>
                                    <strong>Catatan</strong>
                                    <span data-manual-preview-notes></span>
                                </div>
                            </section>
                            <footer class="manual-invoice-paper-footer">
                                Pratinjau ini belum diterbitkan. Nomor invoice dibuat setelah disimpan.<br>
                                Terima kasih atas kepercayaan Anda.
                            </footer>
                        </article>
                    </aside>
                </div>

                <template data-manual-invoice-row-template>
                    <fieldset class="manual-invoice-item" data-manual-invoice-row>
                        <legend>Rincian <span data-manual-invoice-row-number></span></legend>
                        <div class="manual-invoice-item-fields">
                            <div class="field">
                                <label for="item-description-__INDEX__">Uraian <span class="required">*</span></label>
                                <input id="item-description-__INDEX__" name="items[__INDEX__][description]" maxlength="255" data-manual-item-description required>
                            </div>
                            <div class="field">
                                <label for="item-quantity-__INDEX__">Jumlah <span class="required">*</span></label>
                                <input id="item-quantity-__INDEX__" name="items[__INDEX__][quantity]" type="number" min="0.01" max="999999.99" step="0.01" value="1" data-manual-item-quantity required>
                            </div>
                            <div class="field">
                                <label for="item-unit-__INDEX__">Satuan</label>
                                <input id="item-unit-__INDEX__" name="items[__INDEX__][unit]" value="unit" maxlength="16" data-manual-item-unit>
                            </div>
                            <div class="field">
                                <label for="item-price-__INDEX__">Harga satuan (Rp) <span class="required">*</span></label>
                                <input id="item-price-__INDEX__" name="items[__INDEX__][unit_price]" type="number" min="1" max="999999999" step="1" data-manual-item-price required>
                            </div>
                        </div>
                        <button class="button button-quiet button-small" type="button" data-remove-manual-invoice-row>Hapus rincian</button>
                    </fieldset>
                </template>
                <div class="form-actions">
                    <a class="button button-quiet" href="{{ route('customer-invoices.index') }}">Batal</a>
                    <button class="button button-primary" type="submit">Terbitkan invoice manual</button>
                </div>
            </form>
        @else
        <form method="GET" action="{{ route('customer-invoices.create') }}" class="filter-row">
            <input type="hidden" name="source" value="order">
            <div class="field">
                <label for="delivery_order_id">Pesanan customer</label>
                <select id="delivery_order_id" name="delivery_order_id" required>
                    <option value="">Pilih pesanan</option>
                    @foreach ($orders as $order)
                        <option value="{{ $order->id }}" @selected((int) ($selectedOrder?->id ?? 0) === $order->id)>
                            {{ $order->orderNumber() }} · {{ $order->customer_name }} · {{ $order->material_name }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="filter-actions">
                <button class="button button-secondary" type="submit">Tampilkan perjalanan</button>
            </div>
        </form>

        @if ($orders->isEmpty())
            <div class="empty-state">
                <strong>Belum ada perjalanan yang bisa ditagihkan</strong>
                <p>Perjalanan harus selesai dan disetujui Keuangan terlebih dahulu sebelum dapat ditagihkan.</p>
            </div>
        @elseif ($selectedOrder)
            <div class="invoice-selection-heading">
                <h2>{{ $selectedOrder->customer_name }}</h2>
                <p class="muted">{{ $selectedOrder->orderNumber() }} · {{ $selectedOrder->material_name }}@if ($selectedOrder->destination) · {{ $selectedOrder->destination }}@endif</p>
            </div>

            @if ($availableDeliveries->isEmpty())
                <div class="empty-state">
                    @if ($hasApprovedDeliveries)
                        <strong>Tidak ada perjalanan yang tersisa untuk ditagihkan</strong>
                        <p>Semua perjalanan yang disetujui Keuangan dari pesanan ini sudah dimasukkan ke invoice.</p>
                    @else
                        <strong>Belum ada perjalanan yang disetujui Keuangan</strong>
                        <p>Perjalanan akan tersedia setelah Keuangan menyetujui nilai pendapatannya.</p>
                    @endif
                </div>
            @else
                <form method="POST" action="{{ route('customer-invoices.store') }}" class="form-stack" data-invoice-preview-form>
                    @csrf
                    <input type="hidden" name="delivery_order_id" value="{{ $selectedOrder->id }}">

                    <div class="field invoice-date-field">
                        <label for="invoice_date">Tanggal invoice <span class="required">*</span></label>
                        <input id="invoice_date" name="invoice_date" type="date" max="{{ today()->toDateString() }}" value="{{ old('invoice_date', today()->toDateString()) }}" required>
                        @error('invoice_date')<small class="field-error">{{ $message }}</small>@enderror
                    </div>
                    <div class="field invoice-paper-size-field">
                        <label for="paper_size">Ukuran kertas invoice</label>
                        <select id="paper_size" name="paper_size" required>
                            <option value="a4" @selected(old('paper_size', 'a4') === 'a4')>A4 · 210 × 297 mm</option>
                            <option value="a5" @selected(old('paper_size') === 'a5')>A5 · 148 × 210 mm</option>
                            <option value="letter" @selected(old('paper_size') === 'letter')>Letter · 8.5 × 11 in</option>
                        </select>
                        <small class="form-hint">Dipakai untuk preview dan hasil cetak invoice.</small>
                        @error('paper_size')<small class="field-error">{{ $message }}</small>@enderror
                    </div>
                    <div class="field invoice-recipient-label-field">
                        <label for="recipient_label">Label penerima invoice</label>
                        <select id="recipient_label" name="recipient_label" required>
                            @foreach (\App\Models\CustomerInvoice::RECIPIENT_LABELS as $value => $label)
                                <option value="{{ $value }}" @selected(old('recipient_label', \App\Models\CustomerInvoice::DEFAULT_RECIPIENT_LABEL) === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                        @error('recipient_label')<small class="field-error">{{ $message }}</small>@enderror
                    </div>

                    <div class="table-wrap">
                        <table>
                            <thead>
                                <tr>
                                    <th>Pilih</th>
                                    <th>Tanggal · kendaraan</th>
                                    <th>Nomor tiket</th>
                                    <th>Jumlah</th>
                                    <th>Tarif</th>
                                    <th>Nilai perjalanan</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($availableDeliveries as $delivery)
                                    <tr>
                                        <td>
                                            <input
                                                id="delivery-{{ $delivery->id }}"
                                                name="delivery_ids[]"
                                                type="checkbox"
                                                value="{{ $delivery->id }}"
                                                data-invoice-delivery
                                                data-delivery-date="{{ $delivery->delivery_date->translatedFormat('d M Y') }}"
                                                data-delivery-vehicle="{{ $delivery->vehicle_plate }}"
                                                data-delivery-driver="{{ $delivery->driver_name }}"
                                                data-delivery-ticket="{{ $delivery->ticket_reference }}"
                                                data-delivery-quantity="{{ number_format((float) $delivery->billable_quantity, 2, '.', '') }}"
                                                data-delivery-unit="{{ $selectedOrder->unitLabel() }}"
                                                data-delivery-price="{{ $delivery->unit_price }}"
                                                data-delivery-amount="{{ $delivery->revenue_amount }}"
                                                @checked(in_array((string) $delivery->id, old('delivery_ids', []), true))
                                            >
                                            <label class="sr-only" for="delivery-{{ $delivery->id }}">Pilih perjalanan {{ $delivery->delivery_date->translatedFormat('d M Y') }} · {{ $delivery->vehicle_plate }}</label>
                                        </td>
                                        <td>
                                            <strong>{{ $delivery->delivery_date->translatedFormat('d M Y') }}</strong>
                                            <small>{{ $delivery->vehicle_plate }} · {{ $delivery->driver_name }}</small>
                                        </td>
                                        <td>{{ $delivery->ticket_reference ?: '—' }}</td>
                                        <td>{{ number_format((float) $delivery->billable_quantity, 2, ',', '.') }} {{ $selectedOrder->unitLabel() }}</td>
                                        <td>Rp {{ number_format($delivery->unit_price, 0, ',', '.') }} / {{ $selectedOrder->unitLabel() }}</td>
                                        <td class="amount">Rp {{ number_format($delivery->revenue_amount, 0, ',', '.') }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    @error('delivery_ids')<small class="field-error">{{ $message }}</small>@enderror
                    @error('delivery_ids.*')<small class="field-error">{{ $message }}</small>@enderror
                    <p class="form-hint">Invoice hanya memuat perjalanan disetujui yang Anda pilih. Nilai tiap baris diambil dari jumlah tagihan dan tarif yang diverifikasi Keuangan.</p>
                    <div class="form-actions">
                        <a class="button button-quiet" href="{{ route('customer-invoices.index') }}">Batal</a>
                        <button class="button button-primary" type="submit">Terbitkan invoice</button>
                    </div>
                </form>

                <article class="panel customer-invoice-document customer-invoice-preview" data-invoice-preview data-paper-size="{{ old('paper_size', 'a4') }}" aria-label="Pratinjau invoice">
                    <div class="customer-invoice-preview-heading">
                        <strong>Pratinjau langsung</strong>
                        <span>Baris dan total mengikuti perjalanan yang dipilih.</span>
                    </div>

                    <header class="customer-invoice-header">
                        <div class="customer-invoice-company">
                            <img src="{{ asset('images/nkm-mark.svg') }}" alt="" width="58" height="58">
                            <div>
                                <h2>CV Nadia Karya Mandiri</h2>
                            </div>
                        </div>
                        <div class="customer-invoice-number">
                            <span>PRATINJAU</span>
                            <strong>Belum diterbitkan</strong>
                        </div>
                    </header>

                    <div class="customer-invoice-rule"></div>

                    <section class="customer-invoice-parties">
                        <div>
                            <span class="customer-invoice-label" data-invoice-preview-recipient-label>{{ \App\Models\CustomerInvoice::recipientLabelText(old('recipient_label')) }}</span>
                            <strong>{{ $selectedOrder->customer_name }}</strong>
                            @if ($selectedOrder->destination)
                                <span>Tujuan pengiriman: {{ $selectedOrder->destination }}</span>
                            @endif
                        </div>
                        <dl>
                            <div><dt>Tanggal invoice</dt><dd data-invoice-preview-date>{{ today()->translatedFormat('d F Y') }}</dd></div>
                            <div><dt>Nomor pesanan</dt><dd>{{ $selectedOrder->orderNumber() }}</dd></div>
                            <div><dt>Material</dt><dd>{{ $selectedOrder->material_name }}</dd></div>
                        </dl>
                    </section>

                    <div class="table-wrap customer-invoice-table-wrap">
                        <table class="customer-invoice-table">
                            <thead>
                                <tr>
                                    <th>Tanggal</th>
                                    <th>Rincian perjalanan</th>
                                    <th>Jumlah</th>
                                    <th>Tarif</th>
                                    <th>Jumlah (Rp)</th>
                                </tr>
                            </thead>
                            <tbody data-invoice-preview-lines>
                                <tr>
                                    <td class="invoice-preview-empty" colspan="5">Pilih perjalanan untuk melihat rincian invoice.</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <div class="customer-invoice-total">
                        <span>Total invoice <small data-invoice-preview-count aria-live="polite">0 perjalanan dipilih</small></span>
                        <strong data-invoice-preview-total aria-live="polite">Rp 0</strong>
                    </div>

                    <footer class="customer-invoice-footer">
                        <p>Invoice diterbitkan berdasarkan perjalanan yang telah disetujui Keuangan dan tercantum di atas.</p>
                        <p>Terima kasih atas kepercayaan Anda.</p>
                        <span>Pratinjau ini belum memiliki nomor invoice dan belum diterbitkan.</span>
                    </footer>
                </article>
            @endif
        @endif
        @endif
    </section>
@endsection
