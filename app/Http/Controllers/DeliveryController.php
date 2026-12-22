<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Delivery;
use App\Models\DeliveryOrder;
use App\Models\PhotoEvidence;
use App\Models\User;
use App\Models\Vehicle;
use App\Notifications\SubmissionNotification;
use App\Services\AuditTrail;
use App\Services\PhotoEvidenceService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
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

class DeliveryController extends Controller
{
    /**
     * @var array<string, array{input: string, column: string, captured_at: string, error: string, label: string}>
     */
    private const EVIDENCE_FIELDS = [
        'ticket' => [
            'input' => 'ticket_evidence',
            'column' => 'ticket_evidence_path',
            'captured_at' => 'ticket_evidence_captured_at',
            'error' => 'Foto tiket timbang atau surat jalan gagal disimpan.',
            'label' => 'Tiket / surat jalan',
        ],
        'departure' => [
            'input' => 'departure_evidence',
            'column' => 'departure_evidence_path',
            'captured_at' => 'departure_evidence_captured_at',
            'error' => 'Foto muatan sebelum berangkat gagal disimpan.',
            'label' => 'Sebelum berangkat',
        ],
        'arrival' => [
            'input' => 'arrival_evidence',
            'column' => 'arrival_evidence_path',
            'captured_at' => 'arrival_evidence_captured_at',
            'error' => 'Foto saat tiba di tujuan gagal disimpan.',
            'label' => 'Saat tiba',
        ],
        'unloading' => [
            'input' => 'unloading_evidence',
            'column' => 'unloading_evidence_path',
            'captured_at' => 'unloading_evidence_captured_at',
            'error' => 'Foto setelah muatan dibongkar atau diserahkan gagal disimpan.',
            'label' => 'Setelah bongkar / serah terima',
        ],
    ];

    public function __construct(
        private AuditTrail $auditTrail,
        private PhotoEvidenceService $photoEvidenceService,
    ) {}

    public function index(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();
        $statusOptions = [
            Delivery::STATUS_PENDING => 'Menunggu penyelesaian lama',
            Delivery::STATUS_AWAITING_REVIEW => 'Menunggu verifikasi Keuangan',
            Delivery::STATUS_APPROVED => 'Pendapatan disetujui',
            Delivery::STATUS_REJECTED => 'Perlu diperbaiki',
        ];

        if (! $user->canReviewFinance()) {
            $statusOptions = [
                Delivery::STATUS_IN_PROGRESS => 'Dalam perjalanan',
                ...$statusOptions,
            ];
        }

        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(array_keys($statusOptions))],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
        ]);
        $search = trim($filters['q'] ?? '');
        $canViewAll = $user->canViewAllOperations();

        $deliveries = Delivery::query()
            ->when(! $canViewAll, fn (Builder $query) => $query->where('submitted_by', $user->id))
            ->when(
                $user->canReviewFinance(),
                fn (Builder $query) => $query
                    ->where('status', '!=', Delivery::STATUS_IN_PROGRESS)
                    ->orderByRaw('CASE WHEN status = ? THEN 0 WHEN status = ? THEN 1 ELSE 2 END', [
                        Delivery::STATUS_AWAITING_REVIEW,
                        Delivery::STATUS_REJECTED,
                    ]),
            )
            ->when($filters['status'] ?? null, fn (Builder $query, string $status) => $query->where('status', $status))
            ->when(
                $filters['date_from'] ?? null,
                fn (Builder $query, string $date) => $query->whereDate('delivery_date', '>=', $date),
            )
            ->when(
                $filters['date_to'] ?? null,
                fn (Builder $query, string $date) => $query->whereDate('delivery_date', '<=', $date),
            )
            ->when($search !== '', function (Builder $query) use ($search): void {
                $pattern = '%'.$search.'%';
                $query->where(function (Builder $searchQuery) use ($pattern): void {
                    $searchQuery
                        ->where('vehicle_plate', 'like', $pattern)
                        ->orWhere('ticket_reference', 'like', $pattern)
                        ->orWhereHas('order', function (Builder $orderQuery) use ($pattern): void {
                            $orderQuery
                                ->where('customer_name', 'like', $pattern)
                                ->orWhere('material_name', 'like', $pattern);
                        });
                });
            })
            ->latest('delivery_date')
            ->latest('id')
            ->paginate(20)
            ->withQueryString();
        $visibleStatusQuery = Delivery::query()
            ->when(! $canViewAll, fn (Builder $query) => $query->where('submitted_by', $user->id))
            ->when(
                $user->canReviewFinance(),
                fn (Builder $query) => $query->where('status', '!=', Delivery::STATUS_IN_PROGRESS),
            )
            ->when(
                $filters['date_from'] ?? null,
                fn (Builder $query, string $date) => $query->whereDate('delivery_date', '>=', $date),
            )
            ->when(
                $filters['date_to'] ?? null,
                fn (Builder $query, string $date) => $query->whereDate('delivery_date', '<=', $date),
            );

        return view('deliveries.index', [
            'deliveries' => $deliveries,
            'filters' => $filters,
            'canReview' => $user->canReviewFinance(),
            'statusOptions' => $statusOptions,
            'statusCounts' => [
                'all' => (clone $visibleStatusQuery)->count(),
                'in_progress' => $user->role === 'operator'
                    ? (clone $visibleStatusQuery)->where('status', Delivery::STATUS_IN_PROGRESS)->count()
                    : 0,
                'pending' => (clone $visibleStatusQuery)->where('status', Delivery::STATUS_PENDING)->count(),
                'awaiting_review' => (clone $visibleStatusQuery)->where('status', Delivery::STATUS_AWAITING_REVIEW)->count(),
                'approved' => (clone $visibleStatusQuery)->where('status', Delivery::STATUS_APPROVED)->count(),
                'rejected' => (clone $visibleStatusQuery)->where('status', Delivery::STATUS_REJECTED)->count(),
            ],
        ]);
    }

    public function show(Request $request, Delivery $delivery): View
    {
        /** @var User $user */
        $user = $request->user();
        $canReview = $user->canReviewFinance();

        $this->ensureCanViewDelivery($user, $delivery);
        $delivery->load(['submitter', 'reviewer', 'order', 'photoEvidences.lastUploader']);

        $isDeliveryOwner = $user->role === 'operator' && $delivery->submitted_by === $user->id;
        $canEditEvidence = $delivery->photoEvidences
            ->contains(fn ($photoEvidence): bool => $this->photoEvidenceService->canEdit($user, $photoEvidence));

        return view('deliveries.show', [
            'delivery' => $delivery,
            'canReview' => $canReview,
            'canViewFinancials' => $user->can('manage-customer-payments'),
            'canEditEvidence' => $canEditEvidence,
            'isDeliveryOwner' => $isDeliveryOwner,
            'isEvidenceEditExpired' => ! $canEditEvidence,
            'evidenceLinks' => self::EVIDENCE_FIELDS,
        ]);
    }

    public function evidenceStatus(Request $request, Delivery $delivery): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->ensureCanViewDelivery($user, $delivery);
        $delivery->loadMissing(['submitter', 'photoEvidences.lastUploader']);
        $latestEvidenceUpdates = $this->latestEvidenceUpdates($delivery);
        $evidence = [];

        foreach (self::EVIDENCE_FIELDS as $evidenceType => $evidenceField) {
            if ($delivery->{$evidenceField['column']} === null) {
                continue;
            }

            $photoEvidence = $delivery->photoEvidences
                ->firstWhere('evidence_type', 'delivery_'.$evidenceType);
            $uploadedAt = $photoEvidence?->uploaded_at ?? $delivery->{$evidenceField['captured_at']};
            $evidence[$evidenceType] = [
                'url' => route('deliveries.evidence', [
                    'delivery' => $delivery,
                    'evidenceType' => $evidenceType,
                    'v' => $latestEvidenceUpdates[$evidenceType]['version'] ?? $photoEvidence?->version ?? $uploadedAt?->timestamp ?? 0,
                ]),
                'version' => $latestEvidenceUpdates[$evidenceType]['version'] ?? $photoEvidence?->version ?? $uploadedAt?->timestamp ?? 0,
                'uploaded_at' => $uploadedAt?->toIso8601String(),
                'uploaded_at_label' => $uploadedAt?->translatedFormat('d M Y, H:i')
                    ?? 'Waktu unggah belum tercatat',
                'uploaded_by' => $latestEvidenceUpdates[$evidenceType]['actor_name']
                    ?? $photoEvidence?->lastUploader?->name
                    ?? $delivery->submitter?->name
                    ?? 'akun dihapus',
            ];
        }

        return response()->json(['evidence' => $evidence]);
    }

    public function create(Request $request): View
    {
        $openOrders = DeliveryOrder::query()
            ->withSum([
                'deliveries as reserved_deliveries_sum_billable_quantity' => fn (Builder $query) => $query
                    ->whereIn('status', Delivery::STATUSES_RESERVING_QUANTITY),
            ], 'billable_quantity')
            ->withSum('payments as received_amount', 'amount')
            ->whereRaw(
                'ordered_quantity > COALESCE((SELECT SUM(deliveries.billable_quantity) FROM deliveries WHERE deliveries.delivery_order_id = delivery_orders.id AND deliveries.status IN (?, ?, ?, ?)), 0)',
                Delivery::STATUSES_RESERVING_QUANTITY,
            )
            ->latest('order_date')
            ->latest('id')
            ->get();
        $orders = $openOrders
            ->filter(fn (DeliveryOrder $order): bool => (int) $order->received_amount >= $order->depositTarget())
            ->values();

        return view('deliveries.create', [
            'orders' => $orders,
            'ordersAwaitingDepositCount' => $openOrders->count() - $orders->count(),
            'vehicles' => Vehicle::query()
                ->where('is_active', true)
                ->orderBy('vehicle_type')
                ->orderBy('plate_number')
                ->get(),
            'isFieldManager' => $request->user()->role === 'operator',
            'vehicleTypes' => Delivery::vehicleTypes(),
            'quantityUnits' => [
                DeliveryOrder::UNIT_TON => 'ton',
                DeliveryOrder::UNIT_CUBIC_METER => 'm³',
                DeliveryOrder::UNIT_TRIP => 'ritase',
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $isFieldManager = $user->role === 'operator';
        $validated = $request->validate([
            'delivery_order_id' => ['required', 'integer', Rule::exists('delivery_orders', 'id')],
            'vehicle_id' => [
                'required',
                'integer',
                Rule::exists('vehicles', 'id')->where('is_active', true),
            ],
            'delivery_date' => $isFieldManager
                ? ['prohibited']
                : ['required', 'date', 'before_or_equal:today'],
            'driver_name' => ['required', 'string', 'max:255'],
            'loaded_quantity' => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:999999.99'],
            'unloaded_quantity' => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:999999.99'],
            'ticket_reference' => ['nullable', 'string', 'max:100'],
            'ticket_evidence' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'departure_evidence' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'note' => ['nullable', 'string', 'max:1000'],
        ], [
            'ticket_evidence.required' => 'Foto tiket timbang atau surat jalan wajib diunggah.',
            'departure_evidence.required' => 'Foto kondisi muatan sebelum berangkat wajib diunggah.',
        ]);

        $validated['delivery_date'] = $isFieldManager
            ? today()->toDateString()
            : $validated['delivery_date'];
        $storedEvidencePaths = [];

        try {
            DB::transaction(function () use ($validated, $user, $request, &$storedEvidencePaths): void {
                abort_if(
                    $user->role === 'operator' && $validated['delivery_date'] !== today()->toDateString(),
                    409,
                    'Perjalanan hanya dapat dimulai pada tanggal hari ini.',
                );

                $order = DeliveryOrder::query()->lockForUpdate()->findOrFail($validated['delivery_order_id']);
                $vehicle = Vehicle::query()->lockForUpdate()->findOrFail($validated['vehicle_id']);

                if ((int) $order->payments()->sum('amount') < $order->depositTarget()) {
                    throw ValidationException::withMessages([
                        'delivery_order_id' => 'DP pesanan belum terpenuhi. Catat penerimaan DP beserta foto bukti sebelum memulai perjalanan.',
                    ]);
                }

                if (! $vehicle->is_active) {
                    throw ValidationException::withMessages([
                        'vehicle_id' => 'Kendaraan sudah dinonaktifkan. Pilih kendaraan aktif yang lain.',
                    ]);
                }

                $reservedQuantity = $order->deliveries()
                    ->whereIn('status', Delivery::STATUSES_RESERVING_QUANTITY)
                    ->sum('billable_quantity');

                if ($this->quantityInHundredths($reservedQuantity) >= $this->quantityInHundredths($order->ordered_quantity)) {
                    throw ValidationException::withMessages([
                        'delivery_order_id' => 'Pesanan ini sudah mencapai jumlah yang dipesan.',
                    ]);
                }

                $loadedQuantity = $order->quantity_unit === DeliveryOrder::UNIT_TRIP
                    ? 1
                    : $validated['loaded_quantity'];
                $unloadedQuantity = $order->quantity_unit === DeliveryOrder::UNIT_TRIP
                    ? 1
                    : $validated['unloaded_quantity'];
                $delivery = Delivery::query()->create([
                    'delivery_order_id' => $order->id,
                    'submitted_by' => $user->id,
                    'delivery_date' => $validated['delivery_date'],
                    'vehicle_id' => $vehicle->id,
                    'vehicle_plate' => $vehicle->plate_number,
                    'vehicle_type' => $vehicle->vehicle_type,
                    'driver_name' => trim($validated['driver_name']),
                    'loaded_quantity' => $loadedQuantity,
                    'unloaded_quantity' => $unloadedQuantity,
                    'quantity_unit' => $order->quantity_unit,
                    'revenue_trigger' => $order->revenue_trigger,
                    'unit_price' => $order->unit_price,
                    'ticket_reference' => filled($validated['ticket_reference'] ?? null)
                        ? trim($validated['ticket_reference'])
                        : null,
                    'note' => filled($validated['note'] ?? null)
                        ? trim($validated['note'])
                        : null,
                    'status' => Delivery::STATUS_IN_PROGRESS,
                ]);
                $delivery->update($this->storeEvidenceUploads(
                    $request,
                    $delivery,
                    ['ticket', 'departure'],
                    $storedEvidencePaths,
                ));

                $this->auditTrail->record(
                    $user,
                    'delivery.started',
                    $delivery,
                    'Perjalanan muat-bongkar dimulai',
                    [
                        'delivery_order_id' => ['old' => null, 'new' => $order->id],
                        'delivery_date' => ['old' => null, 'new' => $delivery->delivery_date->toDateString()],
                        'vehicle_id' => ['old' => null, 'new' => $vehicle->id],
                        'vehicle_plate' => ['old' => null, 'new' => $delivery->vehicle_plate],
                        'vehicle_type' => ['old' => null, 'new' => $delivery->vehicle_type],
                        'driver_name' => ['old' => null, 'new' => $delivery->driver_name],
                        'loaded_quantity' => ['old' => null, 'new' => $delivery->loaded_quantity],
                        'unloaded_quantity' => ['old' => null, 'new' => $delivery->unloaded_quantity],
                        'quantity_unit' => ['old' => null, 'new' => $delivery->quantity_unit],
                        'ticket_reference' => ['old' => null, 'new' => $delivery->ticket_reference],
                        'status' => ['old' => null, 'new' => $delivery->status],
                        'ticket_evidence_captured_at' => [
                            'old' => null,
                            'new' => $delivery->ticket_evidence_captured_at?->toIso8601String(),
                        ],
                        'departure_evidence_captured_at' => [
                            'old' => null,
                            'new' => $delivery->departure_evidence_captured_at?->toIso8601String(),
                        ],
                        'note' => ['old' => null, 'new' => $delivery->note],
                    ],
                );
            });
        } catch (Throwable $exception) {
            $this->deleteStoredEvidence($storedEvidencePaths);

            throw $exception;
        }

        return redirect()->route('deliveries.index')
            ->with('success', 'Perjalanan dimulai. Lengkapi foto tiba dan serah-terima setelah muatan diterima.');
    }

    public function complete(Request $request, Delivery $delivery): RedirectResponse
    {
        abort_if($delivery->unloading_evidence_path !== null, 409);

        $requiresManualQuantity = $delivery->revenue_trigger === DeliveryOrder::BILLING_MANUAL;
        $requiresArrivalEvidence = $delivery->arrival_evidence_path === null;
        $validated = $request->validate([
            'arrival_evidence' => $requiresArrivalEvidence
                ? ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120']
                : ['prohibited'],
            'unloading_evidence' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'billable_quantity' => [
                Rule::requiredIf($requiresManualQuantity),
                'nullable',
                'numeric',
                'decimal:0,2',
                'min:0.01',
                'max:'.$delivery->unloaded_quantity,
            ],
        ], [
            'arrival_evidence.required' => 'Foto kendaraan saat tiba di tujuan wajib diunggah.',
            'unloading_evidence.required' => 'Foto setelah muatan dibongkar atau diserahkan wajib diambil dan dikirim.',
            'billable_quantity.required' => 'Jumlah yang ditagihkan wajib diisi untuk pesanan dengan konfirmasi manual.',
        ]);

        /** @var User $user */
        $user = $request->user();
        $storedEvidencePaths = [];

        try {
            DB::transaction(function () use ($request, $delivery, $user, $validated, &$storedEvidencePaths): void {
                $lockedDelivery = Delivery::query()->lockForUpdate()->findOrFail($delivery->id);
                $this->ensureCanUpdateInProgress($lockedDelivery, $user);
                abort_if($lockedDelivery->unloading_evidence_path !== null, 409);

                $revenueChanges = $this->calculateDeliveryRevenue(
                    $lockedDelivery,
                    $validated['billable_quantity'] ?? null,
                );
                $evidenceChanges = $this->storeEvidenceUploads(
                    $request,
                    $lockedDelivery,
                    $lockedDelivery->arrival_evidence_path === null
                        ? ['arrival', 'unloading']
                        : ['unloading'],
                    $storedEvidencePaths,
                );
                $previousStatus = $lockedDelivery->status;
                $previousArrivalCapturedAt = $lockedDelivery->arrival_evidence_captured_at?->toIso8601String();
                $lockedDelivery->update([
                    ...$evidenceChanges,
                    ...$revenueChanges,
                    'status' => Delivery::STATUS_AWAITING_REVIEW,
                ]);

                $this->auditTrail->record(
                    $user,
                    'delivery.completed',
                    $lockedDelivery,
                    'Perjalanan muat-bongkar diselesaikan Manager Lapangan',
                    [
                        'status' => ['old' => $previousStatus, 'new' => Delivery::STATUS_AWAITING_REVIEW],
                        'billable_quantity' => ['old' => null, 'new' => $lockedDelivery->billable_quantity],
                        'revenue_amount' => ['old' => 0, 'new' => $lockedDelivery->revenue_amount],
                        'arrival_evidence_captured_at' => [
                            'old' => $previousArrivalCapturedAt,
                            'new' => $lockedDelivery->arrival_evidence_captured_at?->toIso8601String(),
                        ],
                        'unloading_evidence_captured_at' => [
                            'old' => null,
                            'new' => $lockedDelivery->unloading_evidence_captured_at?->toIso8601String(),
                        ],
                    ],
                );

                $this->notifyFinanceOfDeliveryForReview($lockedDelivery);
            });
        } catch (Throwable $exception) {
            $this->deleteStoredEvidence($storedEvidencePaths);

            throw $exception;
        }

        return redirect()->route('deliveries.index')
            ->with('success', 'Perjalanan selesai dan menunggu verifikasi nilai pendapatan oleh Keuangan.');
    }

    public function completeLegacy(Request $request, Delivery $delivery): RedirectResponse
    {
        $requiresManualQuantity = $delivery->revenue_trigger === DeliveryOrder::BILLING_MANUAL;
        $validated = $request->validate([
            'billable_quantity' => [
                Rule::requiredIf($requiresManualQuantity),
                'nullable',
                'numeric',
                'decimal:0,2',
                'min:0.01',
                'max:'.$delivery->unloaded_quantity,
            ],
        ], [
            'billable_quantity.required' => 'Jumlah yang ditagihkan wajib diisi untuk pesanan dengan konfirmasi manual.',
        ]);

        /** @var User $user */
        $user = $request->user();
        DB::transaction(function () use ($delivery, $user, $validated): void {
            $lockedDelivery = Delivery::query()->lockForUpdate()->findOrFail($delivery->id);
            abort_unless($lockedDelivery->submitted_by === $user->id, 404);
            abort_unless($lockedDelivery->status === Delivery::STATUS_PENDING, 409);
            abort_if(
                $lockedDelivery->ticket_evidence_path === null
                    || $lockedDelivery->departure_evidence_path === null
                    || $lockedDelivery->arrival_evidence_path === null
                    || $lockedDelivery->unloading_evidence_path === null,
                409,
                'Lengkapi semua bukti foto sebelum menyelesaikan catatan lama.',
            );

            $revenueChanges = $this->calculateDeliveryRevenue(
                $lockedDelivery,
                $validated['billable_quantity'] ?? null,
            );
            $lockedDelivery->update([
                ...$revenueChanges,
                'status' => Delivery::STATUS_AWAITING_REVIEW,
            ]);
            $this->auditTrail->record(
                $user,
                'delivery.completed',
                $lockedDelivery,
                'Catatan muat-bongkar lama diselesaikan Manager Lapangan',
                [
                    'status' => ['old' => Delivery::STATUS_PENDING, 'new' => Delivery::STATUS_AWAITING_REVIEW],
                    'billable_quantity' => ['old' => null, 'new' => $lockedDelivery->billable_quantity],
                    'revenue_amount' => ['old' => 0, 'new' => $lockedDelivery->revenue_amount],
                ],
            );
            $this->notifyFinanceOfDeliveryForReview($lockedDelivery);
        });

        return redirect()->route('deliveries.index')
            ->with('success', 'Catatan lama selesai dan menunggu verifikasi nilai pendapatan oleh Keuangan.');
    }

    public function review(Request $request, Delivery $delivery): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in([Delivery::STATUS_APPROVED, Delivery::STATUS_REJECTED])],
            'review_note' => [
                'nullable',
                'string',
                'max:1000',
                Rule::requiredIf($request->input('status') === Delivery::STATUS_REJECTED),
            ],
        ], [
            'review_note.required' => 'Tulis alasan perbaikan yang perlu dilakukan Manager Lapangan.',
        ]);

        /** @var User $user */
        $user = $request->user();

        DB::transaction(function () use ($delivery, $validated, $user): void {
            $lockedDelivery = Delivery::query()->lockForUpdate()->findOrFail($delivery->id);

            if ($lockedDelivery->status !== Delivery::STATUS_AWAITING_REVIEW) {
                abort(409, 'Perjalanan ini tidak sedang menunggu verifikasi Keuangan.');
            }

            $previousStatus = $lockedDelivery->status;
            $previousReviewNote = $lockedDelivery->review_note;
            $lockedDelivery->update([
                'status' => $validated['status'],
                'review_note' => $validated['review_note'] ?? null,
                'reviewed_by' => $user->id,
                'reviewed_at' => now(),
            ]);

            $this->auditTrail->record(
                $user,
                'delivery.reviewed',
                $lockedDelivery,
                $validated['status'] === Delivery::STATUS_APPROVED
                    ? 'Pendapatan perjalanan disetujui Keuangan'
                    : 'Perjalanan dikembalikan untuk perbaikan',
                [
                    'status' => ['old' => $previousStatus, 'new' => $lockedDelivery->status],
                    'review_note' => ['old' => $previousReviewNote, 'new' => $lockedDelivery->review_note],
                    'reviewed_by' => ['old' => null, 'new' => $user->id],
                    'reviewed_at' => ['old' => null, 'new' => $lockedDelivery->reviewed_at?->toIso8601String()],
                ],
            );

            $submitter = $lockedDelivery->submitter;
            if ($submitter instanceof User) {
                $submitter->notify(SubmissionNotification::deliveryReviewed($lockedDelivery));
            }
        });

        return redirect()->route('deliveries.show', $delivery)
            ->with(
                'success',
                $validated['status'] === Delivery::STATUS_APPROVED
                    ? 'Pendapatan perjalanan berhasil diverifikasi.'
                    : 'Perjalanan dikembalikan kepada Manager Lapangan untuk diperbaiki.',
            );
    }

    public function resubmitCorrection(Request $request, Delivery $delivery): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($delivery->submitted_by === $user->id, 404);
        abort_unless($delivery->status === Delivery::STATUS_REJECTED, 409);

        $delivery->loadMissing('order');
        $isTripOrder = $delivery->order->quantity_unit === DeliveryOrder::UNIT_TRIP;
        $requiresManualQuantity = $delivery->revenue_trigger === DeliveryOrder::BILLING_MANUAL;
        $validated = $request->validate([
            'loaded_quantity' => $isTripOrder
                ? ['prohibited']
                : ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:999999.99'],
            'unloaded_quantity' => $isTripOrder
                ? ['prohibited']
                : ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:999999.99'],
            'billable_quantity' => [
                Rule::requiredIf($requiresManualQuantity),
                $requiresManualQuantity ? 'numeric' : 'prohibited',
                'nullable',
                'decimal:0,2',
                'min:0.01',
                'max:999999.99',
            ],
        ], [
            'billable_quantity.required' => 'Jumlah yang ditagihkan wajib diisi untuk pesanan dengan konfirmasi manual.',
        ]);

        $unloadedQuantity = $isTripOrder ? 1 : $validated['unloaded_quantity'];
        if (
            $requiresManualQuantity
            && $this->quantityInHundredths($validated['billable_quantity'])
            > $this->quantityInHundredths($unloadedQuantity)
        ) {
            throw ValidationException::withMessages([
                'billable_quantity' => 'Jumlah yang ditagihkan tidak boleh melebihi jumlah bongkar yang diterima.',
            ]);
        }

        DB::transaction(function () use (
            $delivery,
            $user,
            $validated,
            $isTripOrder,
            $unloadedQuantity,
        ): void {
            $lockedDelivery = Delivery::query()->lockForUpdate()->findOrFail($delivery->id);
            abort_unless(
                $lockedDelivery->submitted_by === $user->id
                    && $lockedDelivery->status === Delivery::STATUS_REJECTED,
                409,
            );
            abort_if(
                $lockedDelivery->ticket_evidence_path === null
                    || $lockedDelivery->departure_evidence_path === null
                    || $lockedDelivery->arrival_evidence_path === null
                    || $lockedDelivery->unloading_evidence_path === null,
                409,
                'Lengkapi semua bukti foto sebelum mengirim ulang perjalanan.',
            );

            $previousValues = [
                'loaded_quantity' => $lockedDelivery->loaded_quantity,
                'unloaded_quantity' => $lockedDelivery->unloaded_quantity,
                'billable_quantity' => $lockedDelivery->billable_quantity,
                'revenue_amount' => $lockedDelivery->revenue_amount,
                'status' => $lockedDelivery->status,
                'review_note' => $lockedDelivery->review_note,
                'reviewed_by' => $lockedDelivery->reviewed_by,
                'reviewed_at' => $lockedDelivery->reviewed_at?->toIso8601String(),
            ];
            $lockedDelivery->fill([
                'loaded_quantity' => $isTripOrder ? 1 : $validated['loaded_quantity'],
                'unloaded_quantity' => $unloadedQuantity,
            ]);
            $revenueChanges = $this->calculateDeliveryRevenue(
                $lockedDelivery,
                $validated['billable_quantity'] ?? null,
            );
            $lockedDelivery->update([
                ...$revenueChanges,
                'status' => Delivery::STATUS_AWAITING_REVIEW,
                'review_note' => null,
                'reviewed_by' => null,
                'reviewed_at' => null,
            ]);

            $this->auditTrail->record(
                $user,
                'delivery.resubmitted',
                $lockedDelivery,
                'Perjalanan diperbaiki dan diajukan ulang untuk verifikasi',
                [
                    'loaded_quantity' => [
                        'old' => $previousValues['loaded_quantity'],
                        'new' => $lockedDelivery->loaded_quantity,
                    ],
                    'unloaded_quantity' => [
                        'old' => $previousValues['unloaded_quantity'],
                        'new' => $lockedDelivery->unloaded_quantity,
                    ],
                    'billable_quantity' => [
                        'old' => $previousValues['billable_quantity'],
                        'new' => $lockedDelivery->billable_quantity,
                    ],
                    'revenue_amount' => [
                        'old' => $previousValues['revenue_amount'],
                        'new' => $lockedDelivery->revenue_amount,
                    ],
                    'status' => [
                        'old' => $previousValues['status'],
                        'new' => $lockedDelivery->status,
                    ],
                    'review_note' => ['old' => $previousValues['review_note'], 'new' => null],
                    'reviewed_by' => ['old' => $previousValues['reviewed_by'], 'new' => null],
                    'reviewed_at' => ['old' => $previousValues['reviewed_at'], 'new' => null],
                ],
            );

            $this->notifyFinanceOfDeliveryForReview($lockedDelivery, true);
        });

        return redirect()->route('deliveries.show', $delivery)
            ->with('success', 'Perbaikan perjalanan dikirim dan menunggu verifikasi Keuangan.');
    }

    public function updateEvidence(Request $request, Delivery $delivery, string $evidenceType): RedirectResponse
    {
        abort_unless(isset(self::EVIDENCE_FIELDS[$evidenceType]), 404);

        /** @var User $user */
        $user = $request->user();
        abort_unless($user->role === 'operator' && $delivery->submitted_by === $user->id, 404);
        $this->ensureEvidenceCanBeUpdatedToday($delivery, $user, $evidenceType);

        $validated = $request->validate([
            'evidence' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ], [
            'evidence.required' => 'Pilih foto pengganti sebelum menyimpan.',
            'evidence.image' => 'File pengganti harus berupa foto.',
            'evidence.mimes' => 'Foto harus berformat JPG, PNG, atau WebP.',
            'evidence.max' => 'Ukuran foto maksimal 5 MB.',
        ]);

        $storedEvidencePaths = [];
        $previousEvidencePath = null;

        try {
            DB::transaction(function () use (

                $delivery,
                $user,
                $evidenceType,
                $validated,
                &$storedEvidencePaths,
                &$previousEvidencePath,
            ): void {
                $lockedDelivery = Delivery::query()->lockForUpdate()->findOrFail($delivery->id);
                abort_unless(
                    $lockedDelivery->submitted_by === $user->id && $user->role === 'operator',
                    404,
                );
                $this->ensureEvidenceCanBeUpdatedToday($lockedDelivery, $user, $evidenceType);

                $evidenceField = self::EVIDENCE_FIELDS[$evidenceType];
                $previousEvidencePath = $lockedDelivery->{$evidenceField['column']};
                abort_if($previousEvidencePath === null, 404);

                $newEvidencePath = $validated['evidence']->store('deliveries/'.$lockedDelivery->id, 'local');

                if (! is_string($newEvidencePath)) {
                    throw new RuntimeException($evidenceField['error']);
                }

                $storedEvidencePaths[] = $newEvidencePath;
                $previousUploadedAt = $lockedDelivery->{$evidenceField['captured_at']}?->toIso8601String();
                $uploadedAt = now();
                $lockedDelivery->update([
                    $evidenceField['column'] => $newEvidencePath,
                    $evidenceField['captured_at'] => $uploadedAt,
                ]);

                $this->auditTrail->record(
                    $user,
                    'delivery.evidence_updated',
                    $lockedDelivery,
                    'Foto bukti perjalanan diperbarui',
                    [
                        'evidence_type' => ['old' => null, 'new' => $evidenceType],
                        'previous_uploaded_at' => ['old' => $previousUploadedAt, 'new' => null],
                        'uploaded_at' => ['old' => null, 'new' => $uploadedAt->toIso8601String()],
                    ],
                );
            });
        } catch (Throwable $exception) {
            $this->deleteStoredEvidence($storedEvidencePaths);

            throw $exception;
        }

        if ($previousEvidencePath !== null && ! Storage::disk('local')->delete($previousEvidencePath)) {
            report(new RuntimeException('Foto bukti perjalanan lama gagal dihapus setelah foto pengganti disimpan.'));
        }

        return redirect()->route('deliveries.show', $delivery)
            ->with('success', 'Foto bukti perjalanan berhasil diperbarui.');
    }

    public function evidence(Request $request, Delivery $delivery, string $evidenceType): BinaryFileResponse
    {
        abort_unless(isset(self::EVIDENCE_FIELDS[$evidenceType]), 404);
        $evidencePath = $delivery->{self::EVIDENCE_FIELDS[$evidenceType]['column']};
        abort_if($evidencePath === null, 404);

        /** @var User $user */
        $user = $request->user();
        abort_unless($user->canViewAllOperations() || $user->id === $delivery->submitted_by, 404);
        abort_unless(
            ! $user->canReviewFinance()
                || $delivery->status !== Delivery::STATUS_IN_PROGRESS
                || $delivery->submitted_by === $user->id,
            404,
        );
        abort_unless(str_starts_with($evidencePath, 'deliveries/'.$delivery->id.'/'), 404);

        $disk = Storage::disk('local');
        abort_unless($disk->exists($evidencePath), 404);

        return response()->file($disk->path($evidencePath), [
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store, max-age=0',
        ]);
    }

    private function ensureCanViewDelivery(User $user, Delivery $delivery): void
    {
        abort_unless($user->canViewAllOperations() || $delivery->submitted_by === $user->id, 404);
        abort_unless(
            ! $user->canReviewFinance()
                || $delivery->status !== Delivery::STATUS_IN_PROGRESS,
            404,
        );
    }

    private function ensureEvidenceCanBeUpdatedToday(Delivery $delivery, User $user, string $evidenceType): void
    {
        $photoEvidence = PhotoEvidence::query()
            ->where('evidenceable_type', $delivery->getMorphClass())
            ->where('evidenceable_id', $delivery->id)
            ->where('evidence_type', 'delivery_'.$evidenceType)
            ->firstOrFail();

        $this->photoEvidenceService->assertCanEdit($user, $photoEvidence);
    }

    /**
     * @return array<string, array{actor_name: string, version: int}>
     */
    private function latestEvidenceUpdates(Delivery $delivery): array
    {
        $updates = [];

        AuditLog::query()
            ->where('auditable_type', $delivery->getMorphClass())
            ->where('auditable_id', $delivery->id)
            ->whereIn('event', ['delivery.evidence_updated', 'photo_evidence.updated'])
            ->with('actor:id,name')
            ->latest('id')
            ->get()
            ->each(function (AuditLog $auditLog) use (&$updates): void {
                $evidenceType = $auditLog->changes['evidence_type']['new'] ?? null;
                $evidenceType = is_string($evidenceType)
                    ? str_replace('delivery_', '', $evidenceType)
                    : null;

                if (is_string($evidenceType) && ! isset($updates[$evidenceType])) {
                    $updates[$evidenceType] = [
                        'actor_name' => $auditLog->actor?->name ?? 'akun pengubah dihapus',
                        'version' => $auditLog->id,
                    ];
                }
            });

        return $updates;
    }

    /**
     * @param  list<string>  $evidenceTypes
     * @param  list<string>  $storedPaths
     * @return array<string, mixed>
     */
    private function storeEvidenceUploads(
        Request $request,
        Delivery $delivery,
        array $evidenceTypes,
        array &$storedPaths,
    ): array {
        $changes = [];
        $capturedAt = now();

        foreach ($evidenceTypes as $evidenceType) {
            $evidenceField = self::EVIDENCE_FIELDS[$evidenceType];
            $path = $request->file($evidenceField['input'])->store('deliveries/'.$delivery->id, 'local');

            if (! is_string($path)) {
                throw new RuntimeException($evidenceField['error']);
            }

            $storedPaths[] = $path;
            $changes[$evidenceField['column']] = $path;
            $changes[$evidenceField['captured_at']] = $capturedAt;
        }

        return $changes;
    }

    /**
     * @param  list<string>  $storedPaths
     */
    private function deleteStoredEvidence(array $storedPaths): void
    {
        foreach ($storedPaths as $path) {
            if (! Storage::disk('local')->delete($path)) {
                report(new RuntimeException('Foto bukti muat-bongkar gagal dibersihkan setelah pengajuan dibatalkan.'));
            }
        }
    }

    private function ensureCanUpdateInProgress(Delivery $delivery, User $user): void
    {
        abort_unless($delivery->submitted_by === $user->id, 404);
        abort_unless($delivery->status === Delivery::STATUS_IN_PROGRESS, 409);
    }

    /**
     * @return array{billable_quantity: string|int|float, revenue_amount: int}
     */
    private function calculateDeliveryRevenue(Delivery $delivery, string|int|float|null $manualQuantity): array
    {
        $order = DeliveryOrder::query()->lockForUpdate()->findOrFail($delivery->delivery_order_id);
        $billableQuantity = match ($delivery->revenue_trigger) {
            DeliveryOrder::BILLING_LOADED_DISPATCH => $delivery->loaded_quantity,
            DeliveryOrder::BILLING_MANUAL => $manualQuantity,
            default => $delivery->unloaded_quantity,
        };
        $reservedQuantity = $order->deliveries()
            ->whereIn('status', Delivery::STATUSES_RESERVING_QUANTITY)
            ->when(
                $delivery->exists,
                fn (Builder $query) => $query->where('id', '<>', $delivery->getKey()),
            )
            ->sum('billable_quantity');
        $newBilledHundredths = $this->quantityInHundredths($reservedQuantity)
            + $this->quantityInHundredths($billableQuantity);

        if ($newBilledHundredths > $this->quantityInHundredths($order->ordered_quantity)) {
            $errorKey = $delivery->revenue_trigger === DeliveryOrder::BILLING_MANUAL
                ? 'billable_quantity'
                : 'delivery_order_id';

            throw ValidationException::withMessages([
                $errorKey => 'Jumlah yang ditagihkan melebihi sisa pesanan.',
            ]);
        }

        return [
            'billable_quantity' => $billableQuantity,
            'revenue_amount' => intdiv(
                $this->quantityInHundredths($billableQuantity) * $delivery->unit_price + 50,
                100,
            ),
        ];
    }

    private function notifyFinanceOfDeliveryForReview(Delivery $delivery, bool $isCorrection = false): void
    {
        $financeUsers = User::query()
            ->where('role', 'finance')
            ->where('is_active', true)
            ->get();

        Notification::send(
            $financeUsers,
            $isCorrection
                ? SubmissionNotification::deliveryResubmitted($delivery)
                : SubmissionNotification::deliveryCompleted($delivery),
        );
    }

    private function quantityInHundredths(string|int|float|null $quantity): int
    {
        if ($quantity === null) {
            return 0;
        }

        return (int) str_replace('.', '', number_format((float) $quantity, 2, '.', ''));
    }
}
