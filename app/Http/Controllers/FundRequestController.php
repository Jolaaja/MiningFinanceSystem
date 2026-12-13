<?php

namespace App\Http\Controllers;

use App\Models\Delivery;
use App\Models\Equipment;
use App\Models\ExpenseCategory;
use App\Models\FundRequest;
use App\Models\User;
use App\Notifications\SubmissionNotification;
use App\Services\AuditTrail;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as DatabaseQueryBuilder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

class FundRequestController extends Controller
{
    public function __construct(private AuditTrail $auditTrail) {}

    public function index(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(array_keys($this->statuses()))],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'lpj_month' => ['nullable', 'date_format:Y-m'],
            'shortcut' => ['nullable', Rule::in(['pending', 'approved', 'disbursed', 'settlement_submitted', 'settled'])],
        ]);
        $search = trim($filters['q'] ?? '');
        $canViewAll = $user->role === 'finance';
        $shortcut = $filters['shortcut'] ?? null;

        $fundRequests = FundRequest::query()
            ->with([
                'requester',
                'category',
                'equipment',
                'reviewer',
                'disburser',
                'settlementVerifier',
                'photoEvidences.lastUploader',
            ])
            ->when(! $canViewAll, fn (Builder $query) => $query->where('user_id', $user->id))
            ->when(
                ($filters['status'] ?? null) !== null,
                fn (Builder $query) => $query->where('status', $filters['status']),
            )
            ->when(
                $shortcut !== null,
                fn (Builder $query) => $query->where('status', $shortcut),
            )
            ->when(
                ($filters['date_from'] ?? null) !== null,
                fn (Builder $query) => $query->whereDate('created_at', '>=', $filters['date_from']),
            )
            ->when(
                ($filters['date_to'] ?? null) !== null,
                fn (Builder $query) => $query->whereDate('created_at', '<=', $filters['date_to']),
            )
            ->when(($filters['lpj_month'] ?? null) !== null, function (Builder $query) use ($filters): void {
                $monthStart = CarbonImmutable::parse($filters['lpj_month'].'-01')->startOfMonth();
                $monthEnd = $monthStart->endOfMonth();

                $query->where(function (Builder $lpjQuery) use ($monthStart, $monthEnd): void {
                    $lpjQuery
                        ->whereIn('status', [
                            FundRequest::STATUS_DISBURSED,
                            FundRequest::STATUS_SETTLEMENT_SUBMITTED,
                        ])
                        ->orWhere(function (Builder $settledQuery) use ($monthStart, $monthEnd): void {
                            $settledQuery
                                ->where('status', FundRequest::STATUS_SETTLED)
                                ->where(function (Builder $dateQuery) use ($monthStart, $monthEnd): void {
                                    $dateQuery
                                        ->whereBetween('settlement_submitted_at', [$monthStart, $monthEnd])
                                        ->orWhereBetween('settlement_verified_at', [$monthStart, $monthEnd]);
                                });
                        });
                });
            })
            ->when($search !== '', function (Builder $query) use ($search, $canViewAll): void {
                $pattern = '%'.$search.'%';
                $query->where(function (Builder $searchQuery) use ($pattern, $search, $canViewAll): void {
                    $searchQuery
                        ->where('purpose', 'like', $pattern)
                        ->orWhereHas('category', fn (Builder $categoryQuery) => $categoryQuery->where('name', 'like', $pattern));

                    $searchQuery
                        ->orWhere('driver_name', 'like', $pattern)
                        ->orWhere('vehicle_plate', 'like', $pattern);

                    if ($canViewAll) {
                        $searchQuery->orWhereHas('requester', fn (Builder $requesterQuery) => $requesterQuery->where('name', 'like', $pattern));
                    }

                    if (preg_match('/^PG-(\d+)$/i', $search, $matches) === 1) {
                        $searchQuery->orWhere('id', (int) $matches[1]);
                    }
                });
            })
            ->latest('created_at')
            ->latest('id')
            ->paginate(12)
            ->withQueryString();

        return view('fund-requests.index', [
            'fundRequests' => $fundRequests,
            'filters' => $filters,
            'statuses' => $this->statuses(),
            'categories' => ExpenseCategory::query()
                ->where('is_active', true)
                ->whereIn('slug', FundRequest::REQUEST_CATEGORY_SLUGS)
                ->orderBy('name')
                ->get(),
            'equipmentOptions' => Equipment::query()->where('is_active', true)->orderBy('code')->get(),
            'canReview' => $user->canReviewFinance(),
            'canViewHistory' => $user->can('view-operator-history'),
            'canRequestFunds' => $user->can('request-operational-funds'),
            'hasFilters' => collect($filters)->contains(fn (mixed $value): bool => $value !== null && $value !== ''),
            'shortcutCounts' => [
                'all' => $canViewAll
                    ? FundRequest::query()->count()
                    : FundRequest::query()->where('user_id', $user->id)->count(),
                'pending' => $this->shortcutCount($user, FundRequest::STATUS_PENDING),
                'approved' => $this->shortcutCount($user, FundRequest::STATUS_APPROVED),
                'disbursed' => $this->shortcutCount($user, FundRequest::STATUS_DISBURSED),
                'settlement_submitted' => $this->shortcutCount($user, FundRequest::STATUS_SETTLEMENT_SUBMITTED),
                'settled' => $this->shortcutCount($user, FundRequest::STATUS_SETTLED),
            ],
        ]);
    }

    private function shortcutCount(User $user, string $status): int
    {
        return FundRequest::query()
            ->when($user->role !== 'finance', fn (Builder $query) => $query->where('user_id', $user->id))
            ->where('status', $status)
            ->count();
    }

    public function create(Request $request): View
    {
        return view('fund-requests.create', [
            'categories' => ExpenseCategory::query()
                ->where('is_active', true)
                ->whereIn('slug', FundRequest::REQUEST_CATEGORY_SLUGS)
                ->orderBy('name')
                ->get(),
            'equipmentOptions' => Equipment::query()->where('is_active', true)->orderBy('code')->get(),
            'hasPayoutBankAccount' => $request->user()->hasPayoutBankAccount(),
            'vehicleTypes' => Delivery::vehicleTypes(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'expense_category_id' => [
                'required',
                'integer',
                Rule::exists('expense_categories', 'id')->where(
                    fn (DatabaseQueryBuilder $query) => $query
                        ->where('is_active', true)
                        ->whereIn('slug', FundRequest::REQUEST_CATEGORY_SLUGS),
                ),
            ],
            'equipment_id' => [
                'nullable',
                'integer',
                Rule::exists('equipment', 'id')->where('is_active', true),
            ],
            'needed_by' => ['required', 'date', 'after_or_equal:today'],
            'requested_amount' => ['required', 'integer', 'min:1', 'max:999999999999'],
            'purpose' => ['required', 'string', 'max:2000'],
            'driver_name' => ['nullable', 'required_with:vehicle_type,vehicle_plate', 'string', 'max:255'],
            'vehicle_type' => [
                'nullable',
                'required_with:vehicle_plate',
                'string',
                Rule::in(array_keys(Delivery::vehicleTypes())),
            ],
            'vehicle_plate' => ['nullable', 'required_with:vehicle_type', 'string', 'max:32'],
        ]);
        $validated['driver_name'] = filled($validated['driver_name'] ?? null)
            ? trim($validated['driver_name'])
            : null;
        $validated['vehicle_plate'] = filled($validated['vehicle_plate'] ?? null)
            ? mb_strtoupper(trim($validated['vehicle_plate']))
            : null;

        /** @var User $user */
        $user = $request->user();
        $fundRequest = DB::transaction(function () use ($validated, $user): FundRequest {
            $fundRequest = FundRequest::query()->create([
                ...$validated,
                'user_id' => $user->id,
                'status' => FundRequest::STATUS_PENDING,
            ]);

            $this->auditTrail->record(
                $user,
                'fund_request.submitted',
                $fundRequest,
                'Permintaan dana operasional diajukan',
                [
                    'expense_category_id' => ['old' => null, 'new' => $fundRequest->expense_category_id],
                    'equipment_id' => ['old' => null, 'new' => $fundRequest->equipment_id],
                    'driver_name' => ['old' => null, 'new' => $fundRequest->driver_name],
                    'vehicle_type' => ['old' => null, 'new' => $fundRequest->vehicle_type],
                    'vehicle_plate' => ['old' => null, 'new' => $fundRequest->vehicle_plate],
                    'requested_amount' => ['old' => null, 'new' => $fundRequest->requested_amount],
                    'needed_by' => ['old' => null, 'new' => $fundRequest->needed_by->toDateString()],
                ],
            );

            return $fundRequest;
        });

        $financeUsers = User::query()
            ->where('role', 'finance')
            ->where('is_active', true)
            ->get();

        Notification::send(
            $financeUsers,
            SubmissionNotification::fundRequestSubmitted($fundRequest, $user->name),
        );

        return redirect()->route('fund-requests.index')
            ->with('success', 'Pengajuan '.$fundRequest->requestNumber().' dikirim ke Keuangan untuk ditinjau.');
    }

    public function review(Request $request, FundRequest $fundRequest): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in([FundRequest::STATUS_APPROVED, FundRequest::STATUS_REJECTED])],
            'approved_amount' => [
                Rule::requiredIf($request->input('status') === FundRequest::STATUS_APPROVED),
                'nullable',
                'integer',
                'min:1',
                'max:999999999999',
            ],
            'review_note' => [
                Rule::requiredIf($request->input('status') === FundRequest::STATUS_REJECTED),
                'nullable',
                'string',
                'max:1000',
            ],
        ]);

        $fundRequest = DB::transaction(function () use ($fundRequest, $validated, $request): FundRequest {
            $lockedRequest = FundRequest::query()->lockForUpdate()->findOrFail($fundRequest->id);

            if ($lockedRequest->status !== FundRequest::STATUS_PENDING) {
                abort(409, 'Permintaan dana ini sudah ditinjau.');
            }

            if (
                $validated['status'] === FundRequest::STATUS_APPROVED
                && (int) $validated['approved_amount'] > (int) $lockedRequest->requested_amount
            ) {
                throw ValidationException::withMessages([
                    'approved_amount' => 'Jumlah persetujuan tidak boleh melebihi jumlah yang diminta.',
                ]);
            }

            $previousStatus = $lockedRequest->status;
            $lockedRequest->update([
                'status' => $validated['status'],
                'approved_amount' => $validated['status'] === FundRequest::STATUS_APPROVED
                    ? $validated['approved_amount']
                    : null,
                'review_note' => $validated['review_note'] ?? null,
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
            ]);

            $this->auditTrail->record(
                $request->user(),
                'fund_request.reviewed',
                $lockedRequest,
                $lockedRequest->status === FundRequest::STATUS_APPROVED
                    ? 'Permintaan dana disetujui'
                    : 'Permintaan dana ditolak',
                [
                    'status' => ['old' => $previousStatus, 'new' => $lockedRequest->status],
                    'approved_amount' => ['old' => null, 'new' => $lockedRequest->approved_amount],
                    'review_note' => ['old' => null, 'new' => $lockedRequest->review_note],
                ],
            );

            return $lockedRequest;
        });

        $fundRequest->requester()->firstOrFail()->notify(
            SubmissionNotification::fundRequestReviewed($fundRequest),
        );

        return redirect()->route('fund-requests.index')
            ->with('success', 'Keputusan permintaan dana berhasil disimpan.');
    }

    public function disburse(Request $request, FundRequest $fundRequest): RedirectResponse
    {
        $validated = $request->validate([
            'disbursed_amount' => ['required', 'integer', 'min:1', 'max:999999999999'],
            'disbursement_method' => ['required', Rule::in([
                FundRequest::DISBURSEMENT_TRANSFER,
                FundRequest::DISBURSEMENT_CASH,
            ])],
            'disbursed_date' => ['required', 'date', 'before_or_equal:today'],
            'disbursement_evidence' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ], [
            'disbursed_amount.required' => 'Jumlah pencairan wajib diisi.',
            'disbursement_method.required' => 'Metode pencairan wajib dipilih.',
            'disbursed_date.required' => 'Tanggal pencairan wajib diisi.',
            'disbursement_evidence.required' => 'Foto bukti pencairan wajib diunggah, termasuk untuk pencairan tunai.',
        ]);

        $storedEvidencePath = null;
        try {
            $fundRequest = DB::transaction(function () use (
                $fundRequest,
                $validated,
                $request,
                &$storedEvidencePath,
            ): FundRequest {
                $lockedRequest = FundRequest::query()
                    ->with('requester')
                    ->lockForUpdate()
                    ->findOrFail($fundRequest->id);

                if ($lockedRequest->status !== FundRequest::STATUS_APPROVED) {
                    abort(409, 'Dana hanya dapat dicairkan setelah permintaan disetujui.');
                }

                if ((int) $validated['disbursed_amount'] > (int) $lockedRequest->approved_amount) {
                    throw ValidationException::withMessages([
                        'disbursed_amount' => 'Jumlah pencairan tidak boleh melebihi jumlah yang disetujui.',
                    ]);
                }

                if (
                    $validated['disbursement_method'] === FundRequest::DISBURSEMENT_TRANSFER
                    && ! $lockedRequest->requester->hasPayoutBankAccount()
                ) {
                    throw ValidationException::withMessages([
                        'disbursement_method' => 'Pemohon belum melengkapi rekening. Minta pemohon mengisi rekening atau pilih pencairan tunai.',
                    ]);
                }

                $disbursementEvidencePath = null;
                if ($request->hasFile('disbursement_evidence')) {
                    $storedPath = $request->file('disbursement_evidence')->store(
                        'fund-requests/'.$lockedRequest->id.'/disbursement',
                        'local',
                    );
                    if (! is_string($storedPath)) {
                        throw new RuntimeException('Bukti pencairan gagal disimpan.');
                    }
                    $disbursementEvidencePath = $storedPath;
                    $storedEvidencePath = $storedPath;
                }

                $lockedRequest->update([
                    'status' => FundRequest::STATUS_DISBURSED,
                    'disbursed_amount' => $validated['disbursed_amount'],
                    'disbursement_method' => $validated['disbursement_method'],
                    'disbursed_at' => CarbonImmutable::parse($validated['disbursed_date'])->startOfDay(),
                    'disbursement_reference' => null,
                    'disbursement_evidence_path' => $disbursementEvidencePath,
                    'disbursed_by' => $request->user()->id,
                ]);

                $this->auditTrail->record(
                    $request->user(),
                    'fund_request.disbursed',
                    $lockedRequest,
                    'Dana operasional dicairkan',
                    [
                        'status' => ['old' => FundRequest::STATUS_APPROVED, 'new' => FundRequest::STATUS_DISBURSED],
                        'disbursed_amount' => ['old' => null, 'new' => $lockedRequest->disbursed_amount],
                        'disbursement_method' => ['old' => null, 'new' => $lockedRequest->disbursement_method],
                        'disbursement_evidence_attached' => ['old' => false, 'new' => $lockedRequest->disbursement_evidence_path !== null],
                    ],
                );

                return $lockedRequest;
            });
        } catch (Throwable $exception) {
            if (
                $storedEvidencePath !== null
                && ! Storage::disk('local')->delete($storedEvidencePath)
            ) {
                report(new RuntimeException('Bukti pencairan gagal dibersihkan setelah transaksi dibatalkan.'));
            }

            throw $exception;
        }

        $fundRequest->requester()->firstOrFail()->notify(
            SubmissionNotification::fundRequestDisbursed($fundRequest),
        );

        return redirect()->route('fund-requests.index')
            ->with('success', 'Pencairan dana berhasil dicatat.');
    }

    public function submitSettlement(Request $request, FundRequest $fundRequest): RedirectResponse
    {
        abort_unless($request->user()->id === $fundRequest->user_id, 404);

        $validated = $request->validate([
            'spent_amount' => ['required', 'integer', 'min:0', 'max:999999999999'],
            'evidence' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ], [
            'evidence.required' => 'Foto bukti wajib diunggah untuk mengirim pertanggungjawaban.',
        ]);

        /** @var User $user */
        $user = $request->user();
        $storedEvidencePath = null;

        try {
            $fundRequest = DB::transaction(function () use (
                $fundRequest,
                $validated,
                $request,
                $user,
                &$storedEvidencePath,
            ): FundRequest {
                $lockedRequest = FundRequest::query()->lockForUpdate()->findOrFail($fundRequest->id);

                if ($lockedRequest->status !== FundRequest::STATUS_DISBURSED) {
                    abort(409, 'Pertanggungjawaban hanya dapat dikirim setelah dana dicairkan.');
                }

                if ((int) $validated['spent_amount'] > (int) $lockedRequest->disbursed_amount) {
                    throw ValidationException::withMessages([
                        'spent_amount' => 'Jumlah pemakaian melebihi dana yang dicairkan. Ajukan selisih sebagai penggantian biaya terpisah.',
                    ]);
                }

                $evidencePath = null;
                if ($request->hasFile('evidence')) {
                    $storedPath = $request->file('evidence')->store('fund-requests/'.$lockedRequest->id, 'local');
                    if (! is_string($storedPath)) {
                        throw new RuntimeException('Bukti pertanggungjawaban gagal disimpan.');
                    }
                    $evidencePath = $storedPath;
                    $storedEvidencePath = $storedPath;
                }

                $previousStatus = $lockedRequest->status;
                $lockedRequest->update([
                    'status' => FundRequest::STATUS_SETTLEMENT_SUBMITTED,
                    'spent_amount' => $validated['spent_amount'],
                    'evidence_path' => $evidencePath,
                    'evidence_missing_reason' => null,
                    'settlement_submitted_at' => now(),
                ]);

                $this->auditTrail->record(
                    $user,
                    'fund_request.settlement_submitted',
                    $lockedRequest,
                    'Pertanggungjawaban dana dikirim',
                    [
                        'status' => ['old' => $previousStatus, 'new' => $lockedRequest->status],
                        'spent_amount' => ['old' => null, 'new' => $lockedRequest->spent_amount],
                        'evidence_attached' => ['old' => false, 'new' => $lockedRequest->evidence_path !== null],
                    ],
                );

                return $lockedRequest;
            });
        } catch (Throwable $exception) {
            if (
                $storedEvidencePath !== null
                && ! Storage::disk('local')->delete($storedEvidencePath)
            ) {
                report(new RuntimeException('Bukti pertanggungjawaban gagal dibersihkan setelah transaksi dibatalkan.'));
            }

            throw $exception;
        }

        $financeUsers = User::query()
            ->where('role', 'finance')
            ->where('is_active', true)
            ->get();

        Notification::send(
            $financeUsers,
            SubmissionNotification::fundRequestSettlementSubmitted($fundRequest),
        );

        return redirect()->route('fund-requests.index')
            ->with('success', 'Pertanggungjawaban dikirim ke Keuangan untuk diverifikasi.');
    }

    public function verifySettlement(Request $request, FundRequest $fundRequest): RedirectResponse
    {
        $validated = $request->validate([
            'returned_amount' => ['required', 'integer', 'min:0', 'max:999999999999'],
            'return_evidence' => [
                Rule::requiredIf((int) $request->input('returned_amount', 0) > 0),
                'nullable',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'max:5120',
            ],
            'settlement_note' => ['nullable', 'string', 'max:1000'],
        ], [
            'return_evidence.required' => 'Foto bukti pengembalian wajib diunggah jika masih ada dana yang dikembalikan.',
        ]);

        $storedEvidencePath = null;

        try {
            $fundRequest = DB::transaction(function () use ($fundRequest, $validated, $request, &$storedEvidencePath): FundRequest {
                $lockedRequest = FundRequest::query()->lockForUpdate()->findOrFail($fundRequest->id);

                if ($lockedRequest->status !== FundRequest::STATUS_SETTLEMENT_SUBMITTED) {
                    abort(409, 'Pertanggungjawaban ini tidak sedang menunggu verifikasi.');
                }

                $expectedReturn = (int) $lockedRequest->disbursed_amount - (int) $lockedRequest->spent_amount;

                if ((int) $validated['returned_amount'] !== $expectedReturn) {
                    throw ValidationException::withMessages([
                        'returned_amount' => 'Jumlah yang dikembalikan harus Rp '.number_format($expectedReturn, 0, ',', '.').' agar saldo dana cocok.',
                    ]);
                }

                $returnEvidencePath = null;
                if ((int) $validated['returned_amount'] > 0) {
                    $storedPath = $request->file('return_evidence')->store(
                        'fund-requests/'.$lockedRequest->id.'/return',
                        'local',
                    );
                    if (! is_string($storedPath)) {
                        throw new RuntimeException('Bukti pengembalian dana gagal disimpan.');
                    }
                    $returnEvidencePath = $storedPath;
                    $storedEvidencePath = $storedPath;
                }

                $lockedRequest->update([
                    'status' => FundRequest::STATUS_SETTLED,
                    'returned_amount' => $validated['returned_amount'],
                    'return_reference' => null,
                    'return_evidence_path' => $returnEvidencePath,
                    'settlement_note' => filled($validated['settlement_note'] ?? null)
                        ? trim($validated['settlement_note'])
                        : null,
                    'settlement_verified_by' => $request->user()->id,
                    'settlement_verified_at' => now(),
                ]);

                $this->auditTrail->record(
                    $request->user(),
                    'fund_request.settled',
                    $lockedRequest,
                    'Pertanggungjawaban dana diverifikasi dan ditutup',
                    [
                        'status' => ['old' => FundRequest::STATUS_SETTLEMENT_SUBMITTED, 'new' => $lockedRequest->status],
                        'returned_amount' => ['old' => null, 'new' => $lockedRequest->returned_amount],
                        'return_evidence_attached' => ['old' => false, 'new' => $lockedRequest->return_evidence_path !== null],
                    ],
                );

                return $lockedRequest;
            });
        } catch (Throwable $exception) {
            if (
                $storedEvidencePath !== null
                && ! Storage::disk('local')->delete($storedEvidencePath)
            ) {
                report(new RuntimeException('Bukti pengembalian dana gagal dibersihkan setelah transaksi dibatalkan.'));
            }

            throw $exception;
        }

        $fundRequest->requester()->firstOrFail()->notify(
            SubmissionNotification::fundRequestSettled($fundRequest),
        );

        return redirect()->route('fund-requests.index')
            ->with('success', 'Pertanggungjawaban dana berhasil diverifikasi dan ditutup.');
    }

    public function evidence(Request $request, FundRequest $fundRequest): BinaryFileResponse
    {
        return $this->serveEvidence($request, $fundRequest, $fundRequest->evidence_path);
    }

    public function disbursementEvidence(Request $request, FundRequest $fundRequest): BinaryFileResponse
    {
        return $this->serveEvidence($request, $fundRequest, $fundRequest->disbursement_evidence_path);
    }

    public function returnEvidence(Request $request, FundRequest $fundRequest): BinaryFileResponse
    {
        return $this->serveEvidence($request, $fundRequest, $fundRequest->return_evidence_path);
    }

    private function serveEvidence(Request $request, FundRequest $fundRequest, ?string $evidencePath): BinaryFileResponse
    {
        abort_if($evidencePath === null, 404);
        /** @var User $user */
        $user = $request->user();
        abort_unless(
            $user->role === 'finance' || $user->id === $fundRequest->user_id,
            404,
        );
        abort_unless(str_starts_with($evidencePath, 'fund-requests/'.$fundRequest->id.'/'), 404);

        $disk = Storage::disk('local');
        abort_unless($disk->exists($evidencePath), 404);

        return response()->file($disk->path($evidencePath), [
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function statuses(): array
    {
        return [
            FundRequest::STATUS_PENDING => 'Menunggu persetujuan dana',
            FundRequest::STATUS_APPROVED => 'Disetujui · belum dicairkan',
            FundRequest::STATUS_REJECTED => 'Ditolak',
            FundRequest::STATUS_DISBURSED => 'Dana dicairkan',
            FundRequest::STATUS_SETTLEMENT_SUBMITTED => 'Menunggu verifikasi',
            FundRequest::STATUS_SETTLED => 'Selesai',
        ];
    }
}
