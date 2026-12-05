<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Expense;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PaymentTrackingTest extends TestCase
{
    use RefreshDatabase;

    public function test_finance_can_record_payment_without_changing_approval_status(): void
    {
        $finance = User::factory()->create(['name' => 'Staf Keuangan', 'role' => 'finance']);
        $expense = Expense::factory()->create([
            'status' => Expense::STATUS_APPROVED,
            'paid_date' => null,
            'payment_reference' => null,
            'paid_by' => null,
        ]);
        $paidDate = today()->subDay()->toDateString();

        $this->actingAs($finance)
            ->post(route('expenses.payment.store', $expense), [
                'paid_date' => $paidDate,
                'payment_reference' => 'TRF-2026-001',
            ])
            ->assertRedirect(route('expenses.index'))
            ->assertSessionHas('success', 'Pembayaran berhasil dicatat.');

        $expense->refresh();
        $this->assertSame(Expense::STATUS_APPROVED, $expense->status);
        $this->assertSame($paidDate, $expense->paid_date->toDateString());
        $this->assertSame('TRF-2026-001', $expense->payment_reference);
        $this->assertSame($finance->id, $expense->paid_by);

        $audit = AuditLog::query()->where('event', 'expense.paid')->sole();
        $this->assertSame($finance->id, $audit->actor_id);
        $this->assertSame('unpaid', $audit->changes['payment_status']['old']);
        $this->assertSame('paid', $audit->changes['payment_status']['new']);
        $this->assertSame('TRF-2026-001', $audit->changes['payment_reference']['new']);

        $this->get(route('expenses.index'))
            ->assertOk()
            ->assertSee('Sudah dibayar')
            ->assertSee('TRF-2026-001')
            ->assertSee('Staf Keuangan');
    }

    public function test_only_finance_can_pay_approved_expenses_and_payment_cannot_be_recorded_twice(): void
    {
        $director = User::factory()->create(['role' => 'owner']);
        $operator = User::factory()->create(['role' => 'operator']);
        $finance = User::factory()->create(['role' => 'finance']);
        $approvedExpense = Expense::factory()->create(['status' => Expense::STATUS_APPROVED]);
        $pendingExpense = Expense::factory()->create(['status' => Expense::STATUS_PENDING]);
        $payload = [
            'paid_date' => today()->toDateString(),
            'payment_reference' => 'TRF-2026-002',
        ];

        $this->actingAs($operator)
            ->post(route('expenses.payment.store', $approvedExpense), $payload)
            ->assertForbidden();

        $this->actingAs($director)
            ->post(route('expenses.payment.store', $approvedExpense), $payload)
            ->assertForbidden();

        $this->actingAs($finance)
            ->post(route('expenses.payment.store', $pendingExpense), $payload)
            ->assertStatus(409);

        $this->post(route('expenses.payment.store', $approvedExpense), $payload)
            ->assertRedirect(route('expenses.index'));

        $this->post(route('expenses.payment.store', $approvedExpense), $payload)
            ->assertStatus(409);

        $this->assertSame(Expense::STATUS_APPROVED, $approvedExpense->fresh()->status);
        $this->assertSame(1, AuditLog::query()->where('event', 'expense.paid')->count());
        $this->assertNull($pendingExpense->fresh()->paid_date);
    }

    public function test_report_separates_paid_and_unpaid_approved_totals_and_exports_payment_details(): void
    {
        $this->freezeTime();
        $finance = User::factory()->create(['role' => 'finance']);
        $payer = User::factory()->create(['role' => 'finance']);
        Expense::factory()->create([
            'amount' => 350000,
            'expense_date' => today()->toDateString(),
            'status' => Expense::STATUS_APPROVED,
            'paid_date' => today()->toDateString(),
            'payment_reference' => 'TRF-REPORT-001',
            'paid_by' => $payer->id,
        ]);
        Expense::factory()->create([
            'amount' => 50000,
            'expense_date' => today()->toDateString(),
            'status' => Expense::STATUS_APPROVED,
            'paid_date' => null,
            'payment_reference' => null,
            'paid_by' => null,
        ]);

        $this->actingAs($finance)
            ->get(route('reports.index', ['month' => today()->format('Y-m')]))
            ->assertOk()
            ->assertSee('400.000')
            ->assertSee('350.000')
            ->assertSee('50.000')
            ->assertSee('TRF-REPORT-001')
            ->assertSee($payer->name);

        $response = $this->get(route('reports.export', ['month' => today()->format('Y-m')]))
            ->assertDownload();

        $this->assertStringContainsString('Tanggal pembayaran', $response->streamedContent());
        $this->assertStringContainsString('TRF-REPORT-001', $response->streamedContent());
    }

    public function test_guests_cannot_record_payment(): void
    {
        $expense = Expense::factory()->create(['status' => Expense::STATUS_APPROVED]);

        $this->post(route('expenses.payment.store', $expense), [
            'paid_date' => today()->toDateString(),
            'payment_reference' => 'TRF-2026-003',
        ])->assertRedirect(route('login'));
    }
}
