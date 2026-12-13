<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\MonthlyBudget;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BudgetManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_budget_index_guides_and_filters_by_status_shortcut(): void
    {
        $finance = User::factory()->create(['role' => 'finance']);
        $category = ExpenseCategory::factory()->create(['name' => 'BBM']);
        MonthlyBudget::factory()->create([
            'expense_category_id' => $category->id,
            'budget_month' => today()->startOfMonth()->toDateString(),
            'amount' => 100000,
            'created_by' => $finance->id,
        ]);
        Expense::factory()->create([
            'expense_category_id' => $category->id,
            'amount' => 80000,
            'expense_date' => today()->toDateString(),
            'status' => Expense::STATUS_APPROVED,
        ]);

        $this->actingAs($finance)
            ->get(route('budgets.index', ['month' => today()->format('Y-m')]))
            ->assertOk()
            ->assertSeeText('Cara memakai Anggaran')
            ->assertSeeText('Shortcut anggaran')
            ->assertViewHas('statusFilter', 'all')
            ->assertViewHas('allBudgetStatuses', fn ($statuses): bool => $statuses->count() === 1);

        $this->get(route('budgets.index', [
            'month' => today()->format('Y-m'),
            'status' => 'warning',
        ]))
            ->assertOk()
            ->assertViewHas('statusFilter', 'warning')
            ->assertViewHas('budgetStatuses', fn ($statuses): bool => $statuses->count() === 1);

        $this->get(route('budgets.index', [
            'month' => today()->format('Y-m'),
            'status' => 'invalid',
        ]))
            ->assertSessionHasErrors('status');
    }

    public function test_finance_can_create_and_update_one_budget_per_category_and_month(): void
    {
        $finance = User::factory()->create(['role' => 'finance']);
        $category = ExpenseCategory::factory()->create(['name' => 'BBM']);
        $month = today()->format('Y-m');
        $payload = [
            'expense_category_id' => $category->id,
            'budget_month' => $month,
            'amount' => 5000000,
        ];

        $this->actingAs($finance)
            ->post(route('budgets.store'), $payload)
            ->assertRedirect(route('budgets.index', ['month' => $month]));

        $budget = MonthlyBudget::query()->sole();
        $this->assertSame($category->id, $budget->expense_category_id);
        $this->assertSame($month.'-01', $budget->budget_month->toDateString());
        $this->assertSame(5000000, $budget->amount);
        $this->assertSame($finance->id, $budget->created_by);

        $this->post(route('budgets.store'), [...$payload, 'amount' => 6500000])
            ->assertRedirect(route('budgets.index', ['month' => $month]));

        $this->assertDatabaseCount('monthly_budgets', 1);
        $this->assertSame(6500000, $budget->fresh()->amount);
        $this->assertSame(1, MonthlyBudget::query()
            ->where('expense_category_id', $category->id)
            ->whereDate('budget_month', $month.'-01')
            ->count());

        $logs = AuditLog::query()->where('auditable_type', MonthlyBudget::class)->orderBy('id')->get();
        $this->assertSame(2, $logs->count());
        $this->assertSame('monthly_budget.created', $logs[0]->event);
        $this->assertSame('monthly_budget.updated', $logs[1]->event);
        $this->assertSame(5000000, $logs[1]->changes['amount']['old']);
        $this->assertSame(6500000, $logs[1]->changes['amount']['new']);
    }

    public function test_dashboard_warns_at_eighty_percent_and_when_approved_spending_exceeds_budget(): void
    {
        $this->freezeTime();
        $finance = User::factory()->create(['role' => 'finance']);
        $category = ExpenseCategory::factory()->create(['name' => 'Bahan Bakar']);
        $budget = MonthlyBudget::factory()->create([
            'expense_category_id' => $category->id,
            'budget_month' => today()->startOfMonth()->toDateString(),
            'amount' => 100000,
            'created_by' => $finance->id,
        ]);
        Expense::factory()->create([
            'expense_category_id' => $category->id,
            'amount' => 80000,
            'expense_date' => today()->toDateString(),
            'status' => Expense::STATUS_APPROVED,
        ]);
        Expense::factory()->create([
            'expense_category_id' => $category->id,
            'amount' => 50000,
            'expense_date' => today()->toDateString(),
            'status' => Expense::STATUS_PENDING,
        ]);

        $this->actingAs($finance)
            ->get(route('budgets.index', ['month' => today()->format('Y-m')]))
            ->assertOk()
            ->assertSee('80%')
            ->assertSee('Mendekati batas');

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Perhatian anggaran bulan ini')
            ->assertSee('Terpakai 80%')
            ->assertSee('Rp 80.000');

        Expense::factory()->create([
            'expense_category_id' => $category->id,
            'amount' => 20000,
            'expense_date' => today()->toDateString(),
            'status' => Expense::STATUS_APPROVED,
        ]);

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Batas anggaran tercapai')
            ->assertSee('Terpakai 100%');

        Expense::factory()->create([
            'expense_category_id' => $category->id,
            'amount' => 5000,
            'expense_date' => today()->toDateString(),
            'status' => Expense::STATUS_APPROVED,
        ]);

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Anggaran terlampaui')
            ->assertSee('Terpakai 105%');
    }

    public function test_operator_cannot_manage_or_view_budgets_and_inactive_categories_cannot_receive_new_budgets(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);
        $category = ExpenseCategory::factory()->create(['is_active' => false]);

        $this->actingAs($operator)
            ->get(route('budgets.index'))
            ->assertForbidden();

        $this->post(route('budgets.store'), [
            'expense_category_id' => $category->id,
            'budget_month' => today()->format('Y-m'),
            'amount' => 1000000,
        ])->assertForbidden();

        $this->assertDatabaseCount('monthly_budgets', 0);

        $finance = User::factory()->create(['role' => 'finance']);
        $this->actingAs($finance)
            ->post(route('budgets.store'), [
                'expense_category_id' => $category->id,
                'budget_month' => today()->format('Y-m'),
                'amount' => 1000000,
            ])
            ->assertSessionHasErrors('expense_category_id');
    }
}
