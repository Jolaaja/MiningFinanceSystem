@extends('layouts.app')

@section('title', $formTitle)
@section('heading', $formTitle)

@section('content')
    <div class="page-intro page-intro-between">
        <p class="muted">Nominal tambahan dan potongan diisi manual. Potongan tidak boleh melebihi total penghasilan.</p>
        <a class="button button-secondary" href="{{ route('payrolls.index', ['month' => $month]) }}">Kembali ke penggajian</a>
    </div>

    <details class="panel finance-feature-guide" open>
        <summary class="finance-guide-summary">
            <span>
                <strong>Cara menyusun penggajian</strong>
                <small>Pilih karyawan, tentukan periode, lalu periksa komponen dan total bersih.</small>
            </span>
            <span aria-hidden="true">⌄</span>
        </summary>
        <div class="finance-guide-steps">
            <div>
                <span>1</span>
                <p><strong>Pilih karyawan dan bulan</strong><small>Gaji pokok disalin dari data karyawan pada saat penggajian dibuat.</small></p>
            </div>
            <div>
                <span>2</span>
                <p><strong>Tambah komponen manual</strong><small>Gunakan baris tambahan untuk penghasilan atau potongan.</small></p>
            </div>
            <div>
                <span>3</span>
                <p><strong>Periksa total bersih</strong><small>Pastikan potongan tidak melebihi total penghasilan sebelum disimpan.</small></p>
            </div>
        </div>
    </details>

    <section class="panel finance-shortcuts" aria-labelledby="payroll-form-shortcuts-heading">
        <div class="panel-heading">
            <div>
                <h3 id="payroll-form-shortcuts-heading">Shortcut penggajian</h3>
                <p class="muted">Buka data pendukung sebelum menyimpan payroll.</p>
            </div>
        </div>
        <div class="finance-shortcut-grid">
            <a class="finance-shortcut" href="{{ route('employees.index') }}">
                <span aria-hidden="true">KR</span>
                <span><strong>Data karyawan</strong><small>Periksa gaji pokok dan status aktif</small></span>
                <span aria-hidden="true">›</span>
            </a>
            <a class="finance-shortcut" href="{{ route('payrolls.index', ['month' => $month]) }}">
                <span aria-hidden="true">PG</span>
                <span><strong>Daftar penggajian</strong><small>Lihat status pembayaran periode ini</small></span>
                <span aria-hidden="true">›</span>
            </a>
        </div>
    </section>

    <section class="panel form-panel" aria-labelledby="payroll-form-heading">
        <div class="panel-heading">
            <div>
                <h3 id="payroll-form-heading">{{ $formTitle }}</h3>
                <p class="muted">Gaji pokok disalin dari data karyawan dan menjadi snapshot untuk periode ini.</p>
            </div>
        </div>
        <form method="POST" action="{{ $formAction }}" class="form-stack">
            @csrf
            @if ($payroll)
                @method('PUT')
                <div class="form-grid">
                    <div class="field">
                        <label>Karyawan</label>
                        <input value="{{ $payroll->employee_name }}" disabled>
                    </div>
                    <div class="field">
                        <label>Periode</label>
                        <input value="{{ $payroll->payroll_month->translatedFormat('F Y') }}" disabled>
                    </div>
                    <div class="field">
                        <label>Gaji pokok snapshot</label>
                        <input value="Rp {{ number_format($payroll->base_salary_amount, 0, ',', '.') }}" disabled>
                    </div>
                </div>
            @else
                <div class="form-grid">
                    <div class="field">
                        <label for="payroll-employee">Karyawan <span class="required">*</span></label>
                        <select id="payroll-employee" name="employee_id" required>
                            <option value="">Pilih karyawan aktif</option>
                            @foreach ($employees as $employee)
                                <option value="{{ $employee->id }}" @selected(old('employee_id') == $employee->id)>
                                    {{ $employee->name }} · Rp {{ number_format($employee->monthly_salary_amount, 0, ',', '.') }} per bulan
                                </option>
                            @endforeach
                        </select>
                        @error('employee_id')<small class="field-error">{{ $message }}</small>@enderror
                    </div>
                    <div class="field">
                        <label for="payroll-month">Bulan penggajian <span class="required">*</span></label>
                        <input id="payroll-month" name="payroll_month" type="month" value="{{ old('payroll_month', $month) }}" required>
                        @error('payroll_month')<small class="field-error">{{ $message }}</small>@enderror
                    </div>
                </div>
            @endif

            <div class="panel-heading">
                <div>
                    <h3>Komponen tambahan dan potongan</h3>
                    <p class="muted">Contoh: tunjangan, lembur, bonus, atau potongan yang disepakati.</p>
                </div>
                <button class="button button-secondary button-small" type="button" data-add-payroll-item>＋ Tambah komponen</button>
            </div>
            @error('items')<small class="field-error">{{ $message }}</small>@enderror
            @php
                $formItems = collect(old('items', $items))->filter(fn ($item) => is_array($item))->values()->all();
                if ($formItems === []) {
                    $formItems = [['item_type' => \App\Models\PayrollItem::TYPE_EARNING, 'description' => '', 'amount' => '']];
                }
            @endphp
            <div class="form-stack" data-payroll-items data-next-index="{{ count($formItems) }}">
                @foreach ($formItems as $index => $item)
                    <div class="form-grid" data-payroll-item-row>
                        <div class="field">
                            <label for="payroll-item-type-{{ $index }}">Jenis</label>
                            <select id="payroll-item-type-{{ $index }}" name="items[{{ $index }}][item_type]">
                                <option value="" @selected(empty($item['item_type']))>Pilih jenis</option>
                                <option value="earning" @selected(($item['item_type'] ?? '') === 'earning')>Penghasilan tambahan</option>
                                <option value="deduction" @selected(($item['item_type'] ?? '') === 'deduction')>Potongan</option>
                            </select>
                            @error("items.$index.item_type")<small class="field-error">{{ $message }}</small>@enderror
                        </div>
                        <div class="field">
                            <label for="payroll-item-description-{{ $index }}">Keterangan</label>
                            <input id="payroll-item-description-{{ $index }}" name="items[{{ $index }}][description]" value="{{ $item['description'] ?? '' }}" maxlength="255" placeholder="Contoh: Tunjangan makan">
                            @error("items.$index.description")<small class="field-error">{{ $message }}</small>@enderror
                        </div>
                        <div class="field">
                            <label for="payroll-item-amount-{{ $index }}">Nominal (Rp)</label>
                            <input id="payroll-item-amount-{{ $index }}" name="items[{{ $index }}][amount]" type="number" min="1" step="1" value="{{ $item['amount'] ?? '' }}">
                            @error("items.$index.amount")<small class="field-error">{{ $message }}</small>@enderror
                        </div>
                        <div class="field form-actions">
                            <button class="button button-quiet button-small" type="button" data-remove-payroll-item>Hapus baris</button>
                        </div>
                    </div>
                @endforeach
            </div>
            <template data-payroll-item-template>
                <div class="form-grid" data-payroll-item-row>
                    <div class="field">
                        <label for="payroll-item-type-__INDEX__">Jenis</label>
                        <select id="payroll-item-type-__INDEX__" name="items[__INDEX__][item_type]">
                            <option value="" selected>Pilih jenis</option>
                            <option value="earning">Penghasilan tambahan</option>
                            <option value="deduction">Potongan</option>
                        </select>
                    </div>
                    <div class="field">
                        <label for="payroll-item-description-__INDEX__">Keterangan</label>
                        <input id="payroll-item-description-__INDEX__" name="items[__INDEX__][description]" maxlength="255" placeholder="Contoh: Tunjangan makan">
                    </div>
                    <div class="field">
                        <label for="payroll-item-amount-__INDEX__">Nominal (Rp)</label>
                        <input id="payroll-item-amount-__INDEX__" name="items[__INDEX__][amount]" type="number" min="1" step="1">
                    </div>
                    <div class="field form-actions">
                        <button class="button button-quiet button-small" type="button" data-remove-payroll-item>Hapus baris</button>
                    </div>
                </div>
            </template>
            <p class="form-hint">Maksimal 30 komponen. Baris kosong akan diabaikan.</p>
            <div class="form-actions">
                <button class="button button-primary" type="submit">{{ $payroll ? 'Simpan perubahan' : 'Simpan penggajian' }}</button>
                @if ($payroll)<a class="button button-quiet" href="{{ route('payrolls.show', $payroll) }}">Batal</a>@endif
            </div>
        </form>
    </section>

    <script>
        (() => {
            const list = document.querySelector('[data-payroll-items]');
            const template = document.querySelector('[data-payroll-item-template]');
            const addButton = document.querySelector('[data-add-payroll-item]');

            if (!list || !template || !addButton) {
                return;
            }

            let nextIndex = Number(list.dataset.nextIndex);
            addButton.addEventListener('click', () => {
                const row = template.content.cloneNode(true);
                row.querySelectorAll('[id], [name], label[for]').forEach((element) => {
                    ['id', 'name', 'for'].forEach((attribute) => {
                        if (element.hasAttribute(attribute)) {
                            element.setAttribute(attribute, element.getAttribute(attribute).replace(/__INDEX__/g, String(nextIndex)));
                        }
                    });
                });
                list.append(row);
                nextIndex += 1;
            });

            list.addEventListener('click', (event) => {
                const removeButton = event.target.closest('[data-remove-payroll-item]');
                if (removeButton && list.querySelectorAll('[data-payroll-item-row]').length > 1) {
                    removeButton.closest('[data-payroll-item-row]').remove();
                }
            });
        })();
    </script>
@endsection
