<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\AuditTrail;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class UserController extends Controller
{
    public function __construct(private AuditTrail $auditTrail) {}

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'role' => ['nullable', Rule::in(['finance', 'owner', 'operator'])],
            'status' => ['nullable', Rule::in(['active', 'inactive'])],
        ]);
        $search = trim($filters['q'] ?? '');
        $users = User::query()
            ->when($search !== '', fn (EloquentBuilder $query) => $query
                ->where(fn (EloquentBuilder $searchQuery) => $searchQuery
                    ->where('name', 'like', '%'.$search.'%')
                    ->orWhere('email', 'like', '%'.$search.'%')))
            ->when(
                isset($filters['role']),
                fn (EloquentBuilder $query) => $query->where('role', $filters['role']),
            )
            ->when(
                isset($filters['status']),
                fn (EloquentBuilder $query) => $query->where(
                    'is_active',
                    $filters['status'] === 'active',
                ),
            )
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString();

        return view('users.index', [
            'users' => $users,
            'filters' => $filters,
            'roles' => [
                'finance' => 'Keuangan',
                'owner' => 'Direktur',
                'operator' => 'Manager Lapangan',
            ],
            'userCounts' => [
                'all' => User::query()->count(),
                'active' => User::query()->where('is_active', true)->count(),
                'inactive' => User::query()->where('is_active', false)->count(),
                'finance' => User::query()->where('role', 'finance')->count(),
                'owner' => User::query()->where('role', 'owner')->count(),
                'operator' => User::query()->where('role', 'operator')->count(),
            ],
            'hasFilters' => collect($filters)->contains(fn (mixed $value): bool => $value !== null && $value !== ''),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        if (is_string($request->input('email'))) {
            $request->merge(['email' => Str::lower(trim($request->input('email')))]);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
            'role' => ['required', Rule::in(['finance', 'owner', 'operator'])],
            'password' => ['required', 'string', 'min:12', 'confirmed'],
        ]);

        DB::transaction(function () use ($validated, $request): void {
            $user = User::create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'role' => $validated['role'],
                'password' => $validated['password'],
                'is_active' => true,
            ]);

            $this->auditTrail->record(
                $request->user(),
                'user.created',
                $user,
                'Akun pengguna dibuat: '.$user->name,
                [
                    'role' => ['old' => null, 'new' => $user->role],
                    'is_active' => ['old' => null, 'new' => $user->is_active],
                ],
            );
        });

        return redirect()->route('users.index')->with('success', 'Akun pengguna berhasil dibuat.');
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        if (is_string($request->input('email'))) {
            $request->merge(['email' => Str::lower(trim($request->input('email')))]);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'role' => ['required', Rule::in(['finance', 'owner', 'operator'])],
            'is_active' => ['required', 'boolean'],
            'password' => ['nullable', 'string', 'min:12', 'confirmed'],
        ]);

        DB::transaction(function () use ($request, $user, $validated): void {
            $lockedUser = User::query()->lockForUpdate()->findOrFail($user->id);
            $previousName = $lockedUser->name;
            $previousEmail = $lockedUser->email;
            $previousRole = $lockedUser->role;
            $previousActiveStatus = $lockedUser->is_active;
            $isActive = (bool) $validated['is_active'];
            $errors = [];

            if ($lockedUser->id === $request->user()->id && ($validated['role'] !== 'finance' || ! $isActive)) {
                $errors['role'][] = 'Anda tidak dapat menurunkan peran atau menonaktifkan akun sendiri.';
            }

            if (
                $lockedUser->role === 'finance'
                && $lockedUser->is_active
                && ($validated['role'] !== 'finance' || ! $isActive)
            ) {
                $otherActiveFinanceUsers = User::query()
                    ->where('id', '<>', $lockedUser->id)
                    ->where('role', 'finance')
                    ->where('is_active', true)
                    ->lockForUpdate()
                    ->get(['id'])
                    ->count();

                if ($otherActiveFinanceUsers === 0) {
                    $errors['role'][] = 'Sistem harus memiliki minimal satu akun Keuangan aktif.';
                }
            }

            if (
                ($validated['name'] !== $previousName || $validated['email'] !== $previousEmail)
                && $this->hasActivityHistory($lockedUser)
            ) {
                $message = 'Nama atau email akun yang sudah memiliki riwayat tidak dapat diubah. Nonaktifkan akun lama dan buat akun baru agar riwayat tetap akurat.';

                if ($validated['name'] !== $previousName) {
                    $errors['name'][] = $message;
                }

                if ($validated['email'] !== $previousEmail) {
                    $errors['email'][] = $message;
                }
            }

            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }

            $lockedUser->name = $validated['name'];
            $lockedUser->email = $validated['email'];
            $lockedUser->role = $validated['role'];
            $lockedUser->is_active = $isActive;

            if (filled($validated['password'] ?? null)) {
                $lockedUser->password = $validated['password'];
            }

            $lockedUser->save();
            $this->auditTrail->record(
                $request->user(),
                'user.updated',
                $lockedUser,
                'Pengaturan akun diperbarui: '.$lockedUser->name,
                [
                    'name' => ['old' => $previousName, 'new' => $lockedUser->name],
                    'email' => ['old' => $previousEmail, 'new' => $lockedUser->email],
                    'role' => ['old' => $previousRole, 'new' => $lockedUser->role],
                    'is_active' => ['old' => $previousActiveStatus, 'new' => $lockedUser->is_active],
                    'password_changed' => filled($validated['password'] ?? null),
                ],
            );
        });

        return redirect()->route('users.index')->with('success', 'Pengaturan akun berhasil diperbarui.');
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        DB::transaction(function () use ($request, $user): void {
            $lockedUser = User::query()->lockForUpdate()->findOrFail($user->id);

            if ($lockedUser->id === $request->user()->id) {
                throw ValidationException::withMessages([
                    'user' => 'Anda tidak dapat menghapus akun yang sedang digunakan.',
                ]);
            }

            if ($lockedUser->role === 'finance' && $lockedUser->is_active) {
                $otherActiveFinanceUsers = User::query()
                    ->where('id', '<>', $lockedUser->id)
                    ->where('role', 'finance')
                    ->where('is_active', true)
                    ->lockForUpdate()
                    ->get(['id'])
                    ->count();

                if ($otherActiveFinanceUsers === 0) {
                    throw ValidationException::withMessages([
                        'user' => 'Sistem harus memiliki minimal satu akun Keuangan aktif.',
                    ]);
                }
            }

            if ($this->hasActivityHistory($lockedUser)) {
                throw ValidationException::withMessages([
                    'user' => 'Akun dengan riwayat keuangan atau operasional tidak dapat dihapus. Nonaktifkan akun agar riwayat tetap tersimpan.',
                ]);
            }

            $this->auditTrail->record(
                $request->user(),
                'user.deleted',
                $lockedUser,
                'Akun pengguna dihapus: '.$lockedUser->name.' ('.$lockedUser->email.')',
                [
                    'name' => ['old' => $lockedUser->name, 'new' => null],
                    'email' => ['old' => $lockedUser->email, 'new' => null],
                    'role' => ['old' => $lockedUser->role, 'new' => null],
                    'is_active' => ['old' => $lockedUser->is_active, 'new' => null],
                ],
            );

            $lockedUser->notifications()->delete();
            DB::table('sessions')->where('user_id', $lockedUser->id)->delete();
            DB::table('password_reset_tokens')->where('email', $lockedUser->email)->delete();
            $lockedUser->delete();
        });

        return redirect()->route('users.index')->with('success', 'Akun pengguna berhasil dihapus.');
    }

    private function hasActivityHistory(User $user): bool
    {
        $activityReferences = [
            'audit_logs' => ['actor_id'],
            'delivery_order_payments' => ['recorded_by'],
            'delivery_orders' => ['created_by'],
            'deliveries' => ['submitted_by', 'reviewed_by'],
            'expenses' => ['user_id', 'reviewed_by', 'paid_by'],
            'fund_requests' => ['user_id', 'reviewed_by', 'disbursed_by', 'settlement_verified_by'],
            'monthly_budgets' => ['created_by'],
            'payrolls' => ['created_by', 'paid_by'],
            'work_logs' => ['user_id', 'reviewed_by'],
        ];

        foreach ($activityReferences as $table => $columns) {
            $hasHistory = DB::table($table)
                ->where(function (QueryBuilder $query) use ($columns, $user): void {
                    foreach ($columns as $column) {
                        $query->orWhere($column, $user->id);
                    }
                })
                ->exists();

            if ($hasHistory) {
                return true;
            }
        }

        return false;
    }
}
