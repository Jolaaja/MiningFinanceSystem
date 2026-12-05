<?php

namespace App\Http\Controllers;

use App\Models\Delivery;
use App\Models\DeliveryOrder;
use App\Models\User;
use App\Notifications\SubmissionNotification;
use App\Services\AuditTrail;
use Illuminate\Database\Eloquent\Builder;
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
     * @var array<string, array{input: string, column: string, captured_at: string, error: string}>
     */
    private const EVIDENCE_FIELDS = [
        'ticket' => [
            'input' => 'ticket_evidence',
            'column' => 'ticket_evidence_path',
            'captured_at' => 'ticket_evidence_captured_at',
            'error' => 'Foto tiket timbang atau surat jalan gagal disimpan.',
        ],
        'departure' => [
            'input' => 'departure_evidence',
            'column' => 'departure_evidence_path',
            'captured_at' => 'departure_evidence_captured_at',
            'error' => 'Foto muatan sebelum berangkat gagal disimpan.',
        ],
        'arrival' => [
            'input' => 'arrival_evidence',
            'column' => 'arrival_evidence_path',
            'captured_at' => 'arrival_evidence_captured_at',
            'error' => 'Foto saat tiba di tujuan gagal disimpan.',
        ],
        'unloading' => [
            'input' => 'unloading_evidence',
            'column' => 'unloading_evidence_path',
            'captured_at' => 'unloading_evidence_captured_at',
            'error' => 'Foto setelah muatan dibongkar atau diserahkan gagal disimpan.',
        ],
    ];

    public function __construct(private AuditTrail $auditTrail) {}

    public function index(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in([
                Delivery::STATUS_IN_PROGRESS,
                Delivery::STATUS_PENDING,
                Delivery::STATUS_APPROVED,
                Delivery::STATUS_REJECTED,
            ])],
        ]);
        $search = trim($filters['q'] ?? '');
        $canViewAll = $user->canViewAllOperations();

        $deliveries = Delivery::query()
            ->with(['order', 'submitter', 'reviewer'])
            ->when(! $canViewAll, fn (Builder $query) => $query->where('submitted_by', $user->id))
            ->when(
                $user->canReviewFinance(),
                fn (Builder $query) => $query->where('status', '!=', Delivery::STATUS_IN_PROGRESS),
            )
            ->when($filters['status'] ?? null, fn (Builder $query, string $status) => $query->where('status', $status))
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

        return view('deliveries.index', [
            'deliveries' => $deliveries,
            'filters' => $filters,
            'canReview' => $user->canReviewFinance(),
            'canViewAll' => $canViewAll,
            'canSubmit' => $user->can('submit-deliveries'),
        ]);
    }

    public function create(Request $request): View
    {
        $orders = DeliveryOrder::query()
            ->withSum([
                'deliveries as approved_deliveries_sum_billable_quantity' => fn (Builder $query) => $query
                    ->where('status', Delivery::STATUS_APPROVED),
            ], 'billable_quantity')
            ->whereRaw(
                'ordered_quantity > COALESCE((SELECT SUM(deliveries.billable_quantity) FROM deliveries WHERE deliveries.delivery_order_id = delivery_orders.id AND deliveries.status = ?), 0)',
                [Delivery::STATUS_APPROVED],
            )
            ->latest('order_date')
            ->latest('id')
            ->get();

        return view('deliveries.create', [
            'orders' => $orders,
            'isFieldManager' => $request->user()->role === 'operator',
            'vehicleTypes' => [
                Delivery::VEHICLE_DUMP_TRUCK => 'Dump Truck (DT)',
                Delivery::VEHICLE_COLT_DIESEL => 'Colt Diesel (CD)',
            ],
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
            'delivery_date' => $isFieldManager
                ? ['prohibited']
                : ['required', 'date', 'before_or_equal:today'],
            'vehicle_plate' => ['required', 'string', 'max:32'],
            'vehicle_type' => ['required', Rule::in([
                Delivery::VEHICLE_DUMP_TRUCK,
                Delivery::VEHICLE_COLT_DIESEL,
            ])],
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
                $approvedQuantity = $order->deliveries()
                    ->where('status', Delivery::STATUS_APPROVED)
                    ->sum('billable_quantity');

                if ($this->quantityInHundredths($approvedQuantity) >= $this->quantityInHundredths($order->ordered_quantity)) {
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
                    'vehicle_plate' => mb_strtoupper(trim($validated['vehicle_plate'])),
                    'vehicle_type' => $validated['vehicle_type'],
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
            ->with('success', 'Perjalanan dimulai. Catat foto kedatangan setelah kendaraan tiba di tujuan.');
    }

    public function recordArrival(Request $request, Delivery $delivery): RedirectResponse
    {
        $request->validate([
            'arrival_evidence' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ], [
            'arrival_evidence.required' => 'Foto saat kendaraan tiba di tujuan wajib diambil dan dikirim.',
        ]);

        /** @var User $user */
        $user = $request->user();
        $storedEvidencePaths = [];

        try {
            DB::transaction(function () use ($request, $delivery, $user, &$storedEvidencePaths): void {
                $lockedDelivery = Delivery::query()->lockForUpdate()->findOrFail($delivery->id);
                $this->ensureCanUpdateInProgress($lockedDelivery, $user);
                abort_if($lockedDelivery->arrival_evidence_path !== null, 409);

                $lockedDelivery->update($this->storeEvidenceUploads(
                    $request,
                    $lockedDelivery,
                    ['arrival'],
                    $storedEvidencePaths,
                ));
                $this->auditTrail->record(
                    $user,
                    'delivery.arrived',
                    $lockedDelivery,
                    'Foto kedatangan di tujuan dicatat',
                    [
                        'arrival_evidence_captured_at' => [
                            'old' => null,
                            'new' => $lockedDelivery->arrival_evidence_captured_at?->toIso8601String(),
                        ],
                    ],
                );
            });
        } catch (Throwable $exception) {
            $this->deleteStoredEvidence($storedEvidencePaths);

            throw $exception;
        }

        return redirect()->route('deliveries.index')
            ->with('success', 'Foto kedatangan dicatat. Setelah muatan dibongkar atau diserahkan, kirim foto tahap terakhir.');
    }

    public function complete(Request $request, Delivery $delivery): RedirectResponse
    {
        $request->validate([
            'unloading_evidence' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ], [
            'unloading_evidence.required' => 'Foto setelah muatan dibongkar atau diserahkan wajib diambil dan dikirim.',
        ]);

        /** @var User $user */
        $user = $request->user();
        $storedEvidencePaths = [];

        try {
            DB::transaction(function () use ($request, $delivery, $user, &$storedEvidencePaths): void {
                $lockedDelivery = Delivery::query()->lockForUpdate()->findOrFail($delivery->id);
                $this->ensureCanUpdateInProgress($lockedDelivery, $user);
                abort_if($lockedDelivery->arrival_evidence_path === null, 409);
                abort_if($lockedDelivery->unloading_evidence_path !== null, 409);

                $evidenceChanges = $this->storeEvidenceUploads(
                    $request,
                    $lockedDelivery,
                    ['unloading'],
                    $storedEvidencePaths,
                );
                $evidenceChanges['status'] = Delivery::STATUS_PENDING;
                $lockedDelivery->update($evidenceChanges);

                $this->auditTrail->record(
                    $user,
                    'delivery.submitted',
                    $lockedDelivery,
                    'Perjalanan selesai dan dikirim ke Keuangan',
                    [
                        'status' => ['old' => Delivery::STATUS_IN_PROGRESS, 'new' => Delivery::STATUS_PENDING],
                        'unloading_evidence_captured_at' => [
                            'old' => null,
                            'new' => $lockedDelivery->unloading_evidence_captured_at?->toIso8601String(),
                        ],
                    ],
                );

                $financeUsers = User::query()
                    ->where('role', 'finance')
                    ->where('is_active', true)
                    ->get();

                Notification::send(
                    $financeUsers,
                    SubmissionNotification::deliverySubmitted($lockedDelivery->load('order'), $user->name),
                );
            });
        } catch (Throwable $exception) {
            $this->deleteStoredEvidence($storedEvidencePaths);

            throw $exception;
        }

        return redirect()->route('deliveries.index')
            ->with('success', 'Empat foto perjalanan lengkap. Catatan sudah dikirim ke Keuangan untuk diperiksa.');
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
        ]);
    }

    public function review(Request $request, Delivery $delivery): RedirectResponse
    {
        $status = $request->input('status');
        $requiresManualQuantity = $status === Delivery::STATUS_APPROVED
            && $delivery->revenue_trigger === DeliveryOrder::BILLING_MANUAL;
        $validated = $request->validate([
            'status' => ['required', Rule::in([Delivery::STATUS_APPROVED, Delivery::STATUS_REJECTED])],
            'review_note' => [
                'nullable',
                'string',
                'max:1000',
                Rule::requiredIf($status === Delivery::STATUS_REJECTED),
            ],
            'billable_quantity' => [
                Rule::requiredIf($requiresManualQuantity),
                'nullable',
                'numeric',
                'decimal:0,2',
                'min:0.01',
                'max:'.$delivery->unloaded_quantity,
            ],
        ]);

        /** @var User $reviewer */
        $reviewer = $request->user();
        DB::transaction(function () use ($delivery, $validated, $reviewer): void {
            $lockedDelivery = Delivery::query()->lockForUpdate()->findOrFail($delivery->id);

            if ($lockedDelivery->status !== Delivery::STATUS_PENDING) {
                abort(409, 'Catatan muat-bongkar ini sudah pernah ditinjau.');
            }

            $billableQuantity = null;
            $revenueAmount = 0;

            if ($validated['status'] === Delivery::STATUS_APPROVED) {
                $order = DeliveryOrder::query()->lockForUpdate()->findOrFail($lockedDelivery->delivery_order_id);
                $billableQuantity = match ($lockedDelivery->revenue_trigger) {
                    DeliveryOrder::BILLING_LOADED_DISPATCH => $lockedDelivery->loaded_quantity,
                    DeliveryOrder::BILLING_MANUAL => $validated['billable_quantity'],
                    default => $lockedDelivery->unloaded_quantity,
                };
                $alreadyBilledQuantity = $order->deliveries()
                    ->where('status', Delivery::STATUS_APPROVED)
                    ->sum('billable_quantity');
                $newBilledHundredths = $this->quantityInHundredths($alreadyBilledQuantity)
                    + $this->quantityInHundredths($billableQuantity);

                if ($newBilledHundredths > $this->quantityInHundredths($order->ordered_quantity)) {
                    throw ValidationException::withMessages([
                        'billable_quantity' => 'Jumlah yang ditagihkan melebihi sisa pesanan.',
                    ]);
                }

                $revenueAmount = intdiv(
                    $this->quantityInHundredths($billableQuantity) * $lockedDelivery->unit_price + 50,
                    100,
                );
            }

            $previousStatus = $lockedDelivery->status;
            $lockedDelivery->update([
                'status' => $validated['status'],
                'billable_quantity' => $billableQuantity,
                'revenue_amount' => $revenueAmount,
                'reviewed_by' => $reviewer->id,
                'reviewed_at' => now(),
                'review_note' => filled($validated['review_note'] ?? null)
                    ? trim($validated['review_note'])
                    : null,
            ]);
            $this->auditTrail->record(
                $reviewer,
                'delivery.reviewed',
                $lockedDelivery,
                'Catatan muat-bongkar '.($lockedDelivery->status === Delivery::STATUS_APPROVED ? 'disetujui' : 'ditolak'),
                [
                    'status' => ['old' => $previousStatus, 'new' => $lockedDelivery->status],
                    'billable_quantity' => ['old' => null, 'new' => $lockedDelivery->billable_quantity],
                    'revenue_amount' => ['old' => 0, 'new' => $lockedDelivery->revenue_amount],
                    'review_note' => ['old' => null, 'new' => $lockedDelivery->review_note],
                ],
            );

            $lockedDelivery->load('submitter');
            $lockedDelivery->submitter?->notify(SubmissionNotification::deliveryReviewed($lockedDelivery));
        });

        return redirect()->route('deliveries.index')
            ->with('success', $validated['status'] === Delivery::STATUS_APPROVED
                ? 'Catatan disetujui dan nilai pemasukan diperbarui.'
                : 'Catatan ditolak. Pengirim akan menerima alasan perbaikan.');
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

    private function quantityInHundredths(string|int|float|null $quantity): int
    {
        if ($quantity === null) {
            return 0;
        }

        return (int) str_replace('.', '', number_format((float) $quantity, 2, '.', ''));
    }
}
