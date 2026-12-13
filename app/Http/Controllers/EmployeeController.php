<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Services\AuditTrail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class EmployeeController extends Controller
{
    public function __construct(private AuditTrail $auditTrail) {}

    public function index(): View
    {
        return view('employees.index', [
            'employees' => Employee::query()
                ->withCount('payrolls')
                ->orderByDesc('is_active')
                ->orderBy('name')
                ->paginate(30),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'position' => ['nullable', 'string', 'max:255'],
            'monthly_salary_amount' => ['required', 'integer', 'min:1', 'max:999999999999999'],
        ]);

        DB::transaction(function () use ($validated, $request): void {
            $employee = Employee::query()->create([
                'name' => trim($validated['name']),
                'position' => filled($validated['position'] ?? null) ? trim($validated['position']) : null,
                'monthly_salary_amount' => $validated['monthly_salary_amount'],
                'is_active' => true,
            ]);

            $this->auditTrail->record(
                $request->user(),
                'employee.created',
                $employee,
                'Data karyawan dibuat',
                [
                    'name' => ['old' => null, 'new' => $employee->name],
                    'position' => ['old' => null, 'new' => $employee->position],
                    'monthly_salary_amount' => ['old' => null, 'new' => $employee->monthly_salary_amount],
                ],
            );
        });

        return redirect()->route('employees.index')->with('success', 'Data karyawan berhasil ditambahkan.');
    }

    public function update(Request $request, Employee $employee): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'position' => ['nullable', 'string', 'max:255'],
            'monthly_salary_amount' => ['required', 'integer', 'min:1', 'max:999999999999999'],
            'is_active' => ['required', 'boolean'],
        ]);

        DB::transaction(function () use ($employee, $request, $validated): void {
            $lockedEmployee = Employee::query()->lockForUpdate()->findOrFail($employee->id);
            $previousValues = [
                'name' => $lockedEmployee->name,
                'position' => $lockedEmployee->position,
                'monthly_salary_amount' => $lockedEmployee->monthly_salary_amount,
                'is_active' => $lockedEmployee->is_active,
            ];
            $lockedEmployee->update([
                'name' => trim($validated['name']),
                'position' => filled($validated['position'] ?? null) ? trim($validated['position']) : null,
                'monthly_salary_amount' => $validated['monthly_salary_amount'],
                'is_active' => $validated['is_active'],
            ]);

            $this->auditTrail->record(
                $request->user(),
                'employee.updated',
                $lockedEmployee,
                'Data karyawan diperbarui',
                [
                    'name' => ['old' => $previousValues['name'], 'new' => $lockedEmployee->name],
                    'position' => ['old' => $previousValues['position'], 'new' => $lockedEmployee->position],
                    'monthly_salary_amount' => [
                        'old' => $previousValues['monthly_salary_amount'],
                        'new' => $lockedEmployee->monthly_salary_amount,
                    ],
                    'is_active' => ['old' => $previousValues['is_active'], 'new' => $lockedEmployee->is_active],
                ],
            );
        });

        return redirect()->route('employees.index')->with('success', 'Data karyawan berhasil diperbarui.');
    }
}
