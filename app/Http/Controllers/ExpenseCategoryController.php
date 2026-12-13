<?php

namespace App\Http\Controllers;

use App\Models\ExpenseCategory;
use App\Models\User;
use App\Services\AuditTrail;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ExpenseCategoryController extends Controller
{
    public function __construct(private AuditTrail $auditTrail) {}

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(['all', 'active', 'inactive'])],
        ]);
        $search = trim($filters['q'] ?? '');
        $status = $filters['status'] ?? 'all';

        return view('expense-categories.index', [
            'categories' => ExpenseCategory::query()
                ->withCount('expenses')
                ->when($search !== '', fn (Builder $query) => $query
                    ->where('name', 'like', '%'.$search.'%'))
                ->when(
                    $status === 'active',
                    fn (Builder $query) => $query->where('is_active', true),
                )
                ->when(
                    $status === 'inactive',
                    fn (Builder $query) => $query->where('is_active', false),
                )
                ->orderBy('name')
                ->paginate(20)
                ->withQueryString(),
            'filters' => $filters,
            'statusCounts' => [
                'all' => ExpenseCategory::query()->count(),
                'active' => ExpenseCategory::query()->where('is_active', true)->count(),
                'inactive' => ExpenseCategory::query()->where('is_active', false)->count(),
            ],
            'hasFilters' => collect($filters)->contains(fn (mixed $value): bool => $value !== null && $value !== ''),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('expense_categories', 'name')],
        ]);

        /** @var User $user */
        $user = $request->user();
        DB::transaction(function () use ($validated, $user): void {
            $baseSlug = Str::slug($validated['name']);
            $baseSlug = $baseSlug === '' ? 'category' : substr($baseSlug, 0, 240);
            $slug = $baseSlug;
            $suffix = 2;

            while (ExpenseCategory::query()->where('slug', $slug)->exists()) {
                $suffixText = '-'.$suffix;
                $slug = substr($baseSlug, 0, 255 - strlen($suffixText)).$suffixText;
                $suffix++;
            }

            $category = ExpenseCategory::query()->create([
                'name' => $validated['name'],
                'slug' => $slug,
                'is_active' => true,
            ]);

            $this->auditTrail->record(
                $user,
                'expense_category.created',
                $category,
                'Kategori biaya dibuat: '.$category->name,
                ['name' => ['old' => null, 'new' => $category->name]],
            );
        });

        return redirect()->route('expense-categories.index')->with('success', 'Kategori biaya berhasil ditambahkan.');
    }

    public function update(Request $request, ExpenseCategory $expenseCategory): RedirectResponse
    {
        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('expense_categories', 'name')->ignore($expenseCategory->id),
            ],
            'is_active' => ['required', 'boolean'],
        ]);

        DB::transaction(function () use ($expenseCategory, $request, $validated): void {
            $lockedCategory = ExpenseCategory::query()->lockForUpdate()->findOrFail($expenseCategory->id);
            $previousValues = [
                'name' => $lockedCategory->name,
                'is_active' => $lockedCategory->is_active,
            ];
            $lockedCategory->update($validated);

            $this->auditTrail->record(
                $request->user(),
                'expense_category.updated',
                $lockedCategory,
                'Kategori biaya diperbarui: '.$lockedCategory->name,
                [
                    'name' => ['old' => $previousValues['name'], 'new' => $lockedCategory->name],
                    'is_active' => ['old' => $previousValues['is_active'], 'new' => $lockedCategory->is_active],
                ],
            );
        });

        return redirect()->route('expense-categories.index')->with('success', 'Kategori biaya berhasil diperbarui.');
    }
}
