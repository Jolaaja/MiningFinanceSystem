@extends('layouts.app')

@section('title', 'Dana operasional & LPJ')
@section('heading', 'Dana operasional & LPJ')

@section('content')
    <div class="page-intro page-intro-between">
        <p class="muted">Ajukan dana sebelum digunakan, lalu pantau pencairan dan kirim pertanggungjawaban (LPJ).</p>
        <div class="action-row">
            @if ($canRequestFunds)
                <a class="button button-secondary" href="{{ route('payout-account.edit') }}">Rekening pencairan</a>
                <a class="button button-primary" href="{{ route('fund-requests.create') }}">＋ Ajukan dana operasional</a>
            @endif
        </div>
    </div>

    <details class="panel finance-feature-guide" open>
        <summary class="finance-guide-summary">
            <span>
                <strong>Cara memakai Pengajuan Dana & LPJ</strong>
                <small>Ikuti status dari pengajuan, pencairan, sampai pertanggungjawaban.</small>
            </span>
            <span aria-hidden="true">⌄</span>
        </summary>
        <div class="finance-guide-steps">
            <div>
                <span>1</span>
                <p><strong>Periksa pengajuan</strong><small>Pastikan tujuan, jumlah, kategori, dan rekening pencairan sudah lengkap.</small></p>
            </div>
            <div>
                <span>2</span>
                <p><strong>Cairkan dana</strong><small>Setelah disetujui, catat tanggal, metode, referensi, dan bukti pencairan.</small></p>
            </div>
            <div>
                <span>3</span>
                <p><strong>Verifikasi LPJ</strong><small>Cocokkan nota, pemakaian, sisa dana, dan bukti pengembalian sebelum menutup.</small></p>
            </div>
        </div>
    </details>

    <section class="panel finance-shortcuts" aria-labelledby="fund-shortcuts-heading">
        <div class="panel-heading">
            <div>
                <h3 id="fund-shortcuts-heading">Shortcut pengajuan dana</h3>
                <p class="muted">Buka status yang paling perlu ditindaklanjuti.</p>
            </div>
        </div>
        <div class="finance-shortcut-grid finance-shortcut-grid-wide">
            @foreach ([
                'all' => ['label' => 'Semua', 'hint' => 'Seluruh pengajuan dana', 'icon' => 'ALL'],
                'pending' => ['label' => 'Menunggu persetujuan', 'hint' => 'Belum ditinjau Keuangan', 'icon' => '◷'],
                'approved' => ['label' => 'Siap dicairkan', 'hint' => 'Disetujui, belum dicairkan', 'icon' => '✓'],
                'disbursed' => ['label' => 'Menunggu LPJ', 'hint' => 'Dana sudah dicairkan', 'icon' => 'RP'],
                'settlement_submitted' => ['label' => 'Menunggu verifikasi', 'hint' => 'LPJ sudah dikirim', 'icon' => 'LPJ'],
                'settled' => ['label' => 'Selesai', 'hint' => 'LPJ sudah diverifikasi', 'icon' => '✓$'],
            ] as $shortcut => $item)
                <a class="finance-shortcut {{ ($filters['shortcut'] ?? null) === $shortcut || ($shortcut === 'all' && ! isset($filters['shortcut'])) ? 'active' : '' }}" href="{{ route('fund-requests.index', ['shortcut' => $shortcut === 'all' ? null : $shortcut, 'q' => $filters['q'] ?? null, 'lpj_month' => $filters['lpj_month'] ?? null]) }}">
                    <span aria-hidden="true">{{ $item['icon'] }}</span>
                    <span><strong>{{ $item['label'] }}</strong><small>{{ $item['hint'] }}</small></span>
                    <span class="finance-shortcut-count">{{ number_format($shortcutCounts[$shortcut], 0, ',', '.') }}</span>
                </a>
            @endforeach
        </div>
    </section>

    <section class="panel">
        <form method="GET" action="{{ route('fund-requests.index') }}" class="filter-row" role="search" aria-label="Cari dan saring pengajuan pengeluaran">
            <div class="field filter-search">
                <label for="fund-request-search">Cari permintaan</label>
                <input id="fund-request-search" name="q" type="search" value="{{ $filters['q'] ?? '' }}" maxlength="100" placeholder="Nomor PG-001, nama pengaju, tujuan, atau jenis">
            </div>
            @if (($filters['lpj_month'] ?? '') !== '')
                <input type="hidden" name="lpj_month" value="{{ $filters['lpj_month'] }}">
            @endif
            @if (($filters['shortcut'] ?? '') !== '')
                <input type="hidden" name="shortcut" value="{{ $filters['shortcut'] }}">
            @endif
            <div class="field">
                <label for="fund-request-status">Status</label>
                <select id="fund-request-status" name="status">
                    <option value="">Semua status</option>
                    @foreach ($statuses as $value => $label)
                        <option value="{{ $value }}" @selected(($filters['status'] ?? '') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="field">
                <label for="fund-request-date-from">Dari tanggal</label>
                <input id="fund-request-date-from" name="date_from" type="date" value="{{ $filters['date_from'] ?? '' }}">
            </div>
            <div class="field">
                <label for="fund-request-date-to">Sampai tanggal</label>
                <input id="fund-request-date-to" name="date_to" type="date" value="{{ $filters['date_to'] ?? '' }}">
            </div>
            <div class="filter-actions">
                <button class="button button-primary" type="submit">Terapkan penyaringan</button>
                @if ($hasFilters)
                    <a class="button button-quiet" href="{{ route('fund-requests.index') }}">Hapus penyaringan</a>
                @endif
            </div>
        </form>

        <div class="list-summary" aria-live="polite">
            <strong>{{ number_format($fundRequests->total(), 0, ',', '.') }}</strong> permintaan ditemukan
            @if ($hasFilters)<span>Penyaringan aktif</span>@endif
        </div>

        <div class="fund-request-list">
            <div class="fund-request-list-heading" aria-hidden="true">
                <span>Tanggal pengajuan</span>
                <span>Pengaju · kebutuhan</span>
                <span>Jumlah diminta</span>
                <span>Status</span>
                <span></span>
            </div>
            @forelse ($fundRequests as $fundRequest)
                @php
                    $badgeClass = in_array($fundRequest->status, ['approved', 'disbursed', 'settled'], true)
                        ? 'badge-approved'
                        : ($fundRequest->status === 'rejected' ? 'badge-rejected' : 'badge-pending');
                @endphp
                <details class="fund-request-item" id="fund-request-{{ $fundRequest->id }}">
                    <summary class="fund-request-summary">
                        <span class="fund-request-date">{{ $fundRequest->created_at->translatedFormat('d M Y, H:i') }}</span>
                        <span class="fund-request-identity">
                            <strong>{{ $fundRequest->requestNumber() }} · {{ $fundRequest->category->name }} · {{ $fundRequest->requester->name }}</strong>
                            <small title="{{ $fundRequest->purpose }}">{{ $fundRequest->purpose }}</small>
                            @if ($fundRequest->driver_name)
                                <small>Sopir/operator pelapor: {{ $fundRequest->driver_name }}</small>
                            @endif
                            @if ($fundRequest->vehicle_type && $fundRequest->vehicle_plate)
                                <small>{{ $fundRequest->vehicleTypeLabel() }} · {{ $fundRequest->vehicle_plate }}</small>
                            @endif
                        </span>
                        <span class="fund-request-amount">
                            <small>Diminta</small>
                            <strong>Rp {{ number_format($fundRequest->requested_amount, 0, ',', '.') }}</strong>
                        </span>
                        <span class="badge {{ $badgeClass }}">{{ $statuses[$fundRequest->status] }}</span>
                        <span class="fund-request-action">
                            @if ($canReview && $fundRequest->status === 'pending')
                                Tinjau
                            @elseif ($canReview && $fundRequest->status === 'approved')
                                Cairkan
                            @elseif ($fundRequest->status === 'disbursed' && $fundRequest->user_id === auth()->id())
                                Pertanggungjawaban
                            @elseif ($canReview && $fundRequest->status === 'settlement_submitted')
                                Verifikasi
                            @else
                                Rincian
                            @endif
                        </span>
                    </summary>
                    <div class="fund-request-expanded">
                        <p><strong>Nomor pengajuan:</strong> {{ $fundRequest->requestNumber() }}</p>
                        <p><strong>{{ $fundRequest->category->name }}</strong> · {{ $fundRequest->equipment?->code ?? 'Umum' }}</p>
                        <p><strong>Pengaju:</strong> {{ $fundRequest->requester->name }}</p>
                        @if ($fundRequest->driver_name)
                            <p><strong>Sopir/operator pelapor:</strong> {{ $fundRequest->driver_name }}</p>
                        @endif
                        @if ($fundRequest->vehicle_type && $fundRequest->vehicle_plate)
                            <p><strong>Kendaraan:</strong> {{ $fundRequest->vehicleTypeLabel() }} · {{ $fundRequest->vehicle_plate }}</p>
                        @endif
                        <p>{{ $fundRequest->purpose }}</p>
                        <p class="muted">Diajukan {{ $fundRequest->created_at->translatedFormat('d M Y, H:i') }} · Dibutuhkan paling lambat {{ $fundRequest->needed_by->translatedFormat('d M Y') }}</p>

                        <div class="order-metrics">
                            <div><span>Diminta</span><strong>Rp {{ number_format($fundRequest->requested_amount, 0, ',', '.') }}</strong></div>
                            @if ($fundRequest->approved_amount !== null)
                                <div><span>Disetujui</span><strong>Rp {{ number_format($fundRequest->approved_amount, 0, ',', '.') }}</strong></div>
                            @endif
                            @if ($fundRequest->disbursed_amount !== null)
                                <div><span>Dicairkan</span><strong>Rp {{ number_format($fundRequest->disbursed_amount, 0, ',', '.') }}</strong></div>
                            @endif
                            @if ($fundRequest->spent_amount !== null)
                                <div><span>Terpakai</span><strong>Rp {{ number_format($fundRequest->spent_amount, 0, ',', '.') }}</strong></div>
                            @endif
                            @if ($fundRequest->returned_amount !== null)
                                <div><span>Dikembalikan</span><strong>Rp {{ number_format($fundRequest->returned_amount, 0, ',', '.') }}</strong></div>
                            @endif
                        </div>

                        @if ($canViewHistory)
                            <p><a class="text-link" href="{{ route('operator-history.show', $fundRequest->requester) }}">Lihat riwayat {{ $fundRequest->requester->name }}</a></p>
                        @endif

                        @if ($fundRequest->review_note)
                            <p class="review-note">{{ $fundRequest->review_note }}</p>
                        @endif
                        @if ($fundRequest->disbursement_evidence_path)
                            <x-photo-evidence :record="$fundRequest" type="fund_disbursement" label="pencairan dana" />
                        @elseif (in_array($fundRequest->status, ['disbursed', 'settlement_submitted', 'settled'], true))
                            <p class="evidence-note">Bukti pencairan transaksi lama belum tersimpan.</p>
                        @endif

                        @if ($canReview && $fundRequest->status === 'pending')
                            <form method="POST" action="{{ route('fund-requests.review', $fundRequest) }}" class="form-stack compact-panel">
                                @csrf
                                <div class="form-grid">
                                    <div class="field">
                                        <label for="approved-amount-{{ $fundRequest->id }}">Jumlah disetujui (Rp)</label>
                                        <input id="approved-amount-{{ $fundRequest->id }}" name="approved_amount" type="number" min="1" max="{{ $fundRequest->requested_amount }}" step="1" value="{{ $fundRequest->requested_amount }}">
                                    </div>
                                    <div class="field">
                                        <label for="review-note-{{ $fundRequest->id }}">Catatan penolakan <span class="optional">(wajib jika menolak)</span></label>
                                        <input id="review-note-{{ $fundRequest->id }}" name="review_note" maxlength="1000" placeholder="Jelaskan alasan penolakan">
                                    </div>
                                </div>
                                <div class="action-row">
                                    <button class="button button-primary" name="status" value="approved">Setujui permintaan</button>
                                    <button class="button button-danger" name="status" value="rejected">Tolak permintaan</button>
                                </div>
                            </form>
                        @endif

                        @if ($canReview && $fundRequest->status === 'approved')
                            <div class="panel compact-panel">
                                <h3>Catat pencairan</h3>
                                @if ($fundRequest->requester->hasPayoutBankAccount())
                                    <p class="muted">
                                        Rekening pemohon: {{ $fundRequest->requester->bank_name }} ·
                                        {{ $fundRequest->requester->bank_account_name }} ·
                                        {{ $fundRequest->requester->bank_account_number }}
                                    </p>
                                @else
                                    <p class="form-hint">Rekening pemohon belum tersedia. Pilih pencairan tunai atau minta pemohon melengkapi rekeningnya.</p>
                                @endif
                                <form method="POST" action="{{ route('fund-requests.disburse', $fundRequest) }}" enctype="multipart/form-data" class="form-stack">
                                    @csrf
                                    <div class="form-grid">
                                        <div class="field">
                                            <label for="disbursed-amount-{{ $fundRequest->id }}">Jumlah dicairkan (Rp)</label>
                                            <input id="disbursed-amount-{{ $fundRequest->id }}" name="disbursed_amount" type="number" min="1" max="{{ $fundRequest->approved_amount }}" step="1" value="{{ $fundRequest->approved_amount }}" required>
                                        </div>
                                        <div class="field">
                                            <label for="disbursement-method-{{ $fundRequest->id }}">Metode</label>
                                            <select id="disbursement-method-{{ $fundRequest->id }}" name="disbursement_method" required>
                                                <option value="transfer">Transfer ke rekening</option>
                                                <option value="cash">Tunai</option>
                                            </select>
                                        </div>
                                        <div class="field">
                                            <label for="disbursed-date-{{ $fundRequest->id }}">Tanggal pencairan</label>
                                            <input id="disbursed-date-{{ $fundRequest->id }}" name="disbursed_date" type="date" max="{{ today()->toDateString() }}" value="{{ today()->toDateString() }}" required>
                                        </div>
                                        <div class="field field-full">
                                            <label for="disbursement-evidence-{{ $fundRequest->id }}">Foto bukti pencairan <span class="required">* wajib</span></label>
                                            <input id="disbursement-evidence-{{ $fundRequest->id }}" name="disbursement_evidence" type="file" accept="image/jpeg,image/png,image/webp" capture="environment" required>
                                            <small class="form-hint">Unggah bukti transfer atau foto kuitansi/serah-terima tunai · maks. 5 MB.</small>
                                            @error('disbursement_evidence')<small class="field-error">{{ $message }}</small>@enderror
                                        </div>
                                    </div>
                                    <div class="form-actions"><button class="button button-primary" type="submit">Simpan pencairan</button></div>
                                </form>
                            </div>
                        @endif

                        @if ($fundRequest->status === 'disbursed' && $fundRequest->user_id === auth()->id())
                            <div class="panel compact-panel">
                                <h3>Kirim pertanggungjawaban</h3>
                                <p class="form-hint">Foto nota atau bukti pemakaian wajib diunggah sebelum pertanggungjawaban dikirim. Jika ada sisa dana, Keuangan akan mencatat pengembaliannya.</p>
                                <form method="POST" action="{{ route('fund-requests.settlement.store', $fundRequest) }}" enctype="multipart/form-data" class="form-stack">
                                    @csrf
                                    <div class="form-grid">
                                        <div class="field">
                                            <label for="spent-amount-{{ $fundRequest->id }}">Jumlah yang benar-benar dipakai (Rp)</label>
                                            <input id="spent-amount-{{ $fundRequest->id }}" name="spent_amount" type="number" min="0" max="{{ $fundRequest->disbursed_amount }}" step="1" required>
                                        </div>
                                        <div class="field field-full evidence-upload-field">
                                            <label for="settlement-evidence-{{ $fundRequest->id }}">Foto nota / bukti <span class="required">* wajib</span></label>
                                            <input id="settlement-evidence-{{ $fundRequest->id }}" name="evidence" type="file" accept="image/jpeg,image/png,image/webp" capture="environment" required>
                                            <small class="form-hint">JPG, PNG, atau WebP · maks. 5 MB.</small>
                                            @error('evidence')<small class="field-error">{{ $message }}</small>@enderror
                                        </div>
                                    </div>
                                    <div class="form-actions"><button class="button button-primary" type="submit">Kirim pertanggungjawaban</button></div>
                                </form>
                            </div>
                        @endif

                        @if ($fundRequest->status === 'settlement_submitted')
                            <div class="panel compact-panel">
                                <h3>Bukti pertanggungjawaban</h3>
                                @if ($fundRequest->evidence_path)
                                    <x-photo-evidence :record="$fundRequest" type="fund_request" label="pertanggungjawaban" />
                                @else
                                    <p class="evidence-note">Tanpa foto: {{ $fundRequest->evidence_missing_reason }}</p>
                                @endif
                                <p class="muted">Sisa yang harus dikembalikan: Rp {{ number_format($fundRequest->disbursed_amount - $fundRequest->spent_amount, 0, ',', '.') }}</p>
                                @if ($canReview)
                                    <form method="POST" action="{{ route('fund-requests.settlement.verify', $fundRequest) }}" enctype="multipart/form-data" class="form-stack">
                                        @csrf
                                        <div class="form-grid">
                                            <div class="field">
                                                <label for="returned-amount-{{ $fundRequest->id }}">Jumlah dikembalikan (Rp)</label>
                                                <input id="returned-amount-{{ $fundRequest->id }}" name="returned_amount" type="number" min="0" max="{{ $fundRequest->disbursed_amount }}" step="1" value="{{ $fundRequest->disbursed_amount - $fundRequest->spent_amount }}" required>
                                            </div>
                                            @if ($fundRequest->disbursed_amount > $fundRequest->spent_amount)
                                                <div class="field field-full evidence-upload-field">
                                                    <label for="return-evidence-{{ $fundRequest->id }}">Foto bukti pengembalian <span class="required">* wajib</span></label>
                                                    <input id="return-evidence-{{ $fundRequest->id }}" name="return_evidence" type="file" accept="image/jpeg,image/png,image/webp" capture="environment" required>
                                                    <small class="form-hint">Foto bukti transfer atau kuitansi/serah-terima tunai · maks. 5 MB.</small>
                                                    @error('return_evidence')<small class="field-error">{{ $message }}</small>@enderror
                                                </div>
                                            @else
                                                <p class="form-hint field-full">Pengembalian Rp0 tidak memerlukan foto bukti.</p>
                                            @endif
                                            <div class="field field-full">
                                                <label for="settlement-note-{{ $fundRequest->id }}">Catatan verifikasi <span class="optional">(opsional)</span></label>
                                                <input id="settlement-note-{{ $fundRequest->id }}" name="settlement_note" maxlength="1000">
                                            </div>
                                        </div>
                                        <div class="form-actions"><button class="button button-primary" type="submit">Verifikasi &amp; tutup</button></div>
                                    </form>
                                @endif
                            </div>
                        @endif

                        @if ($fundRequest->status === 'settled')
                            @if ($fundRequest->evidence_path)
                                <x-photo-evidence :record="$fundRequest" type="fund_request" label="nota LPJ" />
                            @endif
                            @if ($fundRequest->return_evidence_path)
                                <x-photo-evidence :record="$fundRequest" type="fund_return" label="pengembalian dana" />
                            @elseif ($fundRequest->returned_amount > 0)
                                <p class="evidence-note">Bukti pengembalian transaksi lama belum tersimpan.</p>
                            @endif
                            <p class="muted">Pertanggungjawaban diverifikasi {{ $fundRequest->settlement_verified_at?->translatedFormat('d M Y, H:i') }} oleh {{ $fundRequest->settlementVerifier?->name ?? 'staf Keuangan' }}.</p>
                            @if ($fundRequest->return_reference)<p class="muted">Referensi pengembalian: {{ $fundRequest->return_reference }}</p>@endif
                            @if ($fundRequest->settlement_note)<p>{{ $fundRequest->settlement_note }}</p>@endif
                        @endif
                    </div>
                </details>
            @empty
                <div class="empty-state">
                    <strong>{{ $hasFilters ? 'Tidak ada permintaan yang cocok' : 'Belum ada permintaan dana' }}</strong>
                    <p>{{ $hasFilters ? 'Coba ubah kata kunci atau hapus penyaringan.' : 'Permintaan dana operasional akan muncul di sini.' }}</p>
                </div>
            @endforelse
        </div>
        <div class="pagination-wrap">{{ $fundRequests->links() }}</div>
    </section>

    @if ($canReview)
        <section class="panel">
            <form method="GET" action="{{ route('fund-requests.index') }}" class="filter-row">
                <div class="field">
                    <label for="lpj-month">Monitoring LPJ per bulan</label>
                    <input id="lpj-month" name="lpj_month" type="month" value="{{ $filters['lpj_month'] ?? '' }}">
                </div>
                <div class="filter-actions">
                    <button class="button button-secondary" type="submit">Tampilkan LPJ periode terpilih</button>
                    @if (($filters['lpj_month'] ?? '') !== '')
                        <a class="button button-quiet" href="{{ route('fund-requests.index') }}">Hapus periode LPJ</a>
                    @endif
                </div>
            </form>
            @if (($filters['lpj_month'] ?? '') !== '')
                <p class="form-hint">Daftar mencakup LPJ yang dikirim atau ditutup pada bulan terpilih, beserta LPJ aktif yang masih menunggu pertanggungjawaban atau pemeriksaan.</p>
            @endif
        </section>
    @endif
@endsection
