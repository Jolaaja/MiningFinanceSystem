<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\AuditTrail;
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

    public function index(): View
    {
        return view('users.index', [
            'users' => User::query()->orderBy('name')->paginate(20),
            'roles' => [
                'admin' => 'Administrator',
                'finance' => 'Keuangan',
                'owner' => 'Direktur',
                'operator' => 'Manager Lapangan',
            ],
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
            'role' => ['required', Rule::in(['admin', 'finance', 'owner', 'operator'])],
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
        $validated = $request->validate([
            'role' => ['required', Rule::in(['admin', 'finance', 'owner', 'operator'])],
            'is_active' => ['required', 'boolean'],
            'password' => ['nullable', 'string', 'min:12', 'confirmed'],
        ]);

        DB::transaction(function () use ($request, $user, $validated): void {
            $lockedUser = User::query()->lockForUpdate()->findOrFail($user->id);
            $previousRole = $lockedUser->role;
            $previousActiveStatus = $lockedUser->is_active;
            $isActive = (bool) $validated['is_active'];
            $errors = [];

            if ($lockedUser->id === $request->user()->id && ($validated['role'] !== 'admin' || ! $isActive)) {
                $errors['role'][] = 'Anda tidak dapat menurunkan peran atau menonaktifkan akun sendiri.';
            }

            if (
                $lockedUser->role === 'admin'
                && $lockedUser->is_active
                && ($validated['role'] !== 'admin' || ! $isActive)
            ) {
                $otherActiveAdmins = User::query()
                    ->where('id', '<>', $lockedUser->id)
                    ->where('role', 'admin')
                    ->where('is_active', true)
                    ->lockForUpdate()
                    ->get(['id'])
                    ->count();

                if ($otherActiveAdmins === 0) {
                    $errors['role'][] = 'Sistem harus memiliki minimal satu administrator aktif.';
                }
            }

            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }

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
                    'role' => ['old' => $previousRole, 'new' => $lockedUser->role],
                    'is_active' => ['old' => $previousActiveStatus, 'new' => $lockedUser->is_active],
                    'password_changed' => filled($validated['password'] ?? null),
                ],
            );
        });

        return redirect()->route('users.index')->with('success', 'Pengaturan akun berhasil diperbarui.');
    }
}
