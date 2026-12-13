<?php

namespace App\Http\Controllers;

use App\Models\OtherIncome;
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
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

class OtherIncomeController extends Controller
{
    private const INCOME_TYPES = [
        OtherIncome::TYPE_OTHER_SALE => 'Penjualan di luar pesanan',
        OtherIncome::TYPE_SERVICE => 'Jasa',
        OtherIncome::TYPE_REFUND => 'Pengembalian / kompensasi',
        OtherIncome::TYPE_OTHER => 'Pemasukan lainnya',
    ];

    private const STATUS_LABELS = [
        OtherIncome::STATUS_PENDING => 'Menunggu tinjauan',
        OtherIncome::STATUS_APPROVED => 'Disetujui',
        OtherIncome::STATUS_REJECTED => 'Ditolak',
    ];

    public function __construct(private AuditTrail $auditTrail) {}

    public function index(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(array_keys(self::STATUS_LABELS))],
        ]);
        $search = trim($filters['q'] ?? '');
        $filters['q'] = $search;
        $baseQuery = OtherIncome::query()
            ->when(
                $user->role !== 'finance',
                fn (Builder $query) => $query->where('submitted_by', $user->id),
            );

        $incomes = OtherIncome::query()
            ->when(
                $user->role !== 'finance',
                fn (Builder $query) => $query->where('submitted_by', $user->id),
            )
            ->when($filters['status'] ?? null, fn (Builder $query, string $status) => $query->where('status', $status))
            ->when($search !== '', function (Builder $query) use ($search, $user): void {
                $query->where(function (Builder $searchQuery) use ($search, $user): void {
                    $pattern = '%'.$search.'%';
                    $matchingTypes = array_keys(array_filter(
                        self::INCOME_TYPES,
                        fn (string $label): bool => mb_stripos($label, $search) !== false,
                    ));

                    $searchQuery
                        ->where('source', 'like', $pattern)
                        ->orWhere('received_from', 'like', $pattern)
                        ->orWhere('description', 'like', $pattern)
                        ->orWhere('review_note', 'like', $pattern)
                        ->when(
                            $matchingTypes !== [],
                            fn (Builder $typeQuery) => $typeQuery->orWhereIn('income_type', $matchingTypes),
                        );

                    if ($user->role === 'finance') {
                        $searchQuery->orWhereHas(
                            'submitter',
                            fn (Builder $submitterQuery) => $submitterQuery->where('name', 'like', $pattern),
                        );
                    }

                    if (preg_match('/^PM-(\d+)$/i', $search, $matches) === 1) {
                        $searchQuery->orWhere('id', (int) $matches[1]);
                    }
                });
            })
            ->with(['submitter', 'reviewer', 'photoEvidences.lastUploader'])
            ->latest('income_date')
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        return view('other-incomes.index', [
            'incomes' => $incomes,
            'filters' => $filters,
            'incomeTypes' => self::INCOME_TYPES,
            'statuses' => self::STATUS_LABELS,
            'canReview' => $user->role === 'finance',
            'canSubmit' => $user->role === 'operator',
            'hasFilters' => collect($filters)->contains(fn (mixed $value): bool => $value !== null && $value !== ''),
            'statusCounts' => [
                'all' => (clone $baseQuery)->count(),
                'pending' => (clone $baseQuery)->where('status', OtherIncome::STATUS_PENDING)->count(),
                'approved' => (clone $baseQuery)->where('status', OtherIncome::STATUS_APPROVED)->count(),
                'rejected' => (clone $baseQuery)->where('status', OtherIncome::STATUS_REJECTED)->count(),
            ],
        ]);
    }

    public function create(): View
    {
        return view('other-incomes.create', [
            'incomeTypes' => self::INCOME_TYPES,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'income_type' => ['required', Rule::in(array_keys(self::INCOME_TYPES))],
            'source' => ['required', 'string', 'max:255'],
            'received_from' => ['nullable', 'string', 'max:255'],
            'income_date' => ['required', 'date', 'before_or_equal:today'],
            'amount' => ['required', 'integer', 'min:1', 'max:999999999999999'],
            'description' => ['required', 'string', 'max:1000'],
            'evidence' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ], [
            'evidence.required' => 'Foto bukti pemasukan wajib diunggah.',
        ]);

        /** @var User $user */
        $user = $request->user();
        $storedEvidencePath = null;

        try {
            DB::transaction(function () use ($validated, $user, $request, &$storedEvidencePath): void {
                $storedPath = $request->file('evidence')->store('other-incomes', 'local');
                if (! is_string($storedPath)) {
                    throw new RuntimeException('Bukti pemasukan gagal disimpan.');
                }
                $storedEvidencePath = $storedPath;

                $income = OtherIncome::query()->create([
                    'income_type' => $validated['income_type'],
                    'source' => trim($validated['source']),
                    'received_from' => filled($validated['received_from'] ?? null)
                        ? trim($validated['received_from'])
                        : null,
                    'income_date' => $validated['income_date'],
                    'amount' => $validated['amount'],
                    'description' => trim($validated['description']),
                    'evidence_path' => $storedEvidencePath,
                    'submitted_by' => $user->id,
                    'status' => OtherIncome::STATUS_PENDING,
                ]);

                $this->auditTrail->record(
                    $user,
                    'other_income.submitted',
                    $income,
                    'Pemasukan di luar pesanan diajukan',
                    [
                        'income_type' => ['old' => null, 'new' => $income->income_type],
                        'source' => ['old' => null, 'new' => $income->source],
                        'income_date' => ['old' => null, 'new' => $income->income_date->toDateString()],
                        'amount' => ['old' => null, 'new' => $income->amount],
                        'evidence_attached' => ['old' => false, 'new' => true],
                    ],
                );

                $financeUsers = User::query()
                    ->where('role', 'finance')
                    ->where('is_active', true)
                    ->get();

                Notification::send(
                    $financeUsers,
                    SubmissionNotification::otherIncomeSubmitted($income, $user->name),
                );
            });
        } catch (Throwable $exception) {
            if (
                $storedEvidencePath !== null
                && ! Storage::disk('local')->delete($storedEvidencePath)
            ) {
                report(new RuntimeException('Bukti pemasukan gagal dibersihkan setelah transaksi dibatalkan.'));
            }

            throw $exception;
        }

        return redirect()->route('other-incomes.index')
            ->with('success', 'Pemasukan berhasil dicatat dan menunggu tinjauan Keuangan.');
    }

    public function review(Request $request, OtherIncome $otherIncome): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in([OtherIncome::STATUS_APPROVED, OtherIncome::STATUS_REJECTED])],
            'review_note' => [
                'nullable',
                'string',
                'max:1000',
                Rule::requiredIf($request->input('status') === OtherIncome::STATUS_REJECTED),
            ],
        ]);

        /** @var User $user */
        $user = $request->user();

        DB::transaction(function () use ($otherIncome, $validated, $user): void {
            $lockedIncome = OtherIncome::query()->lockForUpdate()->findOrFail($otherIncome->id);

            if ($lockedIncome->status !== OtherIncome::STATUS_PENDING) {
                abort(409, 'Pemasukan ini sudah pernah ditinjau.');
            }

            $lockedIncome->update([
                'status' => $validated['status'],
                'review_note' => $validated['review_note'] ?? null,
                'reviewed_by' => $user->id,
                'reviewed_at' => now(),
            ]);

            $this->auditTrail->record(
                $user,
                'other_income.reviewed',
                $lockedIncome,
                'Pemasukan di luar pesanan ditinjau',
                [
                    'status' => ['old' => OtherIncome::STATUS_PENDING, 'new' => $lockedIncome->status],
                    'review_note' => ['old' => null, 'new' => $lockedIncome->review_note],
                ],
            );

            $submitter = $lockedIncome->submitter;
            if ($submitter instanceof User) {
                $submitter->notify(SubmissionNotification::otherIncomeReviewed($lockedIncome));
            }
        });

        return redirect()->route('other-incomes.index')
            ->with('success', 'Tinjauan pemasukan berhasil disimpan.');
    }

    public function evidence(Request $request, OtherIncome $otherIncome): BinaryFileResponse
    {
        $evidencePath = $otherIncome->evidence_path;
        abort_unless(
            $request->user()->role === 'finance'
            || $request->user()->id === $otherIncome->submitted_by,
            404,
        );
        abort_unless(str_starts_with($evidencePath, 'other-incomes/'), 404);

        $disk = Storage::disk('local');
        abort_unless($disk->exists($evidencePath), 404);

        return response()->file($disk->path($evidencePath), [
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
