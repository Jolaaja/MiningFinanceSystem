<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PaymentTrackingTest extends TestCase
{
    use RefreshDatabase;

    public function test_expense_submission_requires_a_planned_payment_method(): void
    {
        Storage::fake('local');
        $finance = User::factory()->create(['role' => 'finance']);
        $category = ExpenseCategory::factory()->create();

        $this->actingAs($finance)
            ->post(route('expenses.store'), [
                'expense_category_id' => $category->id,
                'amount' => 100000,
                'expense_date' => today()->toDateString(),
                'description' => 'Pengeluaran tanpa metode rencana',
                'evidence' => UploadedFile::fake()->image('receipt.png'),
            ])
            ->assertSessionHasErrors('planned_payment_method');

        $this->assertDatabaseCount('expenses', 0);
    }

    public function test_expense_submission_rejects_an_unsupported_planned_payment_method(): void
    {
        Storage::fake('local');
        $finance = User::factory()->create(['role' => 'finance']);
        $category = ExpenseCategory::factory()->create();

        $this->actingAs($finance)
            ->post(route('expenses.store'), [
                'expense_category_id' => $category->id,
                'amount' => 100000,
                'planned_payment_method' => 'cheque',
                'expense_date' => today()->toDateString(),
                'description' => 'Pengeluaran dengan metode tidak didukung',
                'evidence' => UploadedFile::fake()->image('receipt.png'),
            ])
            ->assertSessionHasErrors('planned_payment_method');

        $this->assertDatabaseCount('expenses', 0);
    }

    public function test_finance_can_record_payment_without_changing_approval_status(): void
    {
        Storage::fake('local');
        $finance = User::factory()->create(['name' => 'Staf Keuangan', 'role' => 'finance']);
        $expense = Expense::factory()->create([
            'status' => Expense::STATUS_APPROVED,
            'paid_date' => null,
            'payment_reference' => null,
            'paid_by' => null,
            'planned_payment_method' => Expense::PAYMENT_METHOD_CASH,
        ]);
        $paidDate = today()->subDay()->toDateString();

        $this->actingAs($finance)
            ->get(route('expenses.show', $expense))
            ->assertOk()
            ->assertSeeText('Metode pembayaran rencana')
            ->assertSeeText('Tunai');

        $this->get(route('expenses.index'))
            ->assertSeeText('Rencana: Tunai');

        $this->actingAs($finance)
            ->get(route('expenses.index'))
            ->assertOk()
            ->assertSee('name="payment_reference"', false)
            ->assertSee('name="payment_method"', false);

        $this->actingAs($finance)
            ->post(route('expenses.payment.store', $expense), [
                'paid_date' => $paidDate,
                'payment_method' => Expense::PAYMENT_METHOD_TRANSFER,
                'payment_reference' => 'TRF-EXP-001',
                'payment_evidence' => UploadedFile::fake()->image('transfer.png'),
            ])
            ->assertRedirect(route('expenses.index'))
            ->assertSessionHas('success', 'Pembayaran berhasil dicatat.');

        $expense->refresh();
        $this->assertSame(Expense::STATUS_APPROVED, $expense->status);
        $this->assertSame($paidDate, $expense->paid_date->toDateString());
        $this->assertSame('TRF-EXP-001', $expense->payment_reference);
        $this->assertSame(Expense::PAYMENT_METHOD_TRANSFER, $expense->payment_method);
        $this->assertSame(Expense::PAYMENT_METHOD_CASH, $expense->planned_payment_method);
        $this->assertSame($finance->id, $expense->paid_by);
        $this->assertTrue(Storage::disk('local')->exists($expense->payment_evidence_path));

        $audit = AuditLog::query()->where('event', 'expense.paid')->sole();
        $this->assertSame($finance->id, $audit->actor_id);
        $this->assertSame('unpaid', $audit->changes['payment_status']['old']);
        $this->assertSame('paid', $audit->changes['payment_status']['new']);
        $this->assertTrue($audit->changes['payment_evidence_attached']['new']);

        $this->get(route('expenses.index'))
            ->assertOk()
            ->assertSee('Sudah dibayar')
            ->assertSee('Staf Keuangan')
            ->assertSee('Lihat foto pembayaran pengeluaran')
            ->assertSee('data-evidence-dialog', false)
            ->assertSee('data-evidence-preview', false)
            ->assertDontSee('target="_blank"', false);

        $this->get(route('reports.ledger', [
            'period' => 'month',
            'month' => today()->format('Y-m'),
        ]))
            ->assertOk()
            ->assertSeeText('transfer');

        $this->get(route('expenses.payment-evidence', $expense))
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->actingAs(User::factory()->create(['role' => 'operator']))
            ->get(route('expenses.payment-evidence', $expense))
            ->assertForbidden();
    }

    public function test_only_finance_can_pay_approved_expenses_and_payment_cannot_be_recorded_twice(): void
    {
        Storage::fake('local');
        $director = User::factory()->create(['role' => 'owner']);
        $operator = User::factory()->create(['role' => 'operator']);
        $finance = User::factory()->create(['role' => 'finance']);
        $approvedExpense = Expense::factory()->create(['status' => Expense::STATUS_APPROVED]);
        $pendingExpense = Expense::factory()->create(['status' => Expense::STATUS_PENDING]);
        $payload = [
            'paid_date' => today()->toDateString(),
            'payment_method' => Expense::PAYMENT_METHOD_TRANSFER,
        ];

        $this->actingAs($operator)
            ->post(route('expenses.payment.store', $approvedExpense), $payload)
            ->assertForbidden();

        $this->actingAs($director)
            ->post(route('expenses.payment.store', $approvedExpense), $payload)
            ->assertForbidden();

        $this->actingAs($finance)
            ->post(route('expenses.payment.store', $pendingExpense), [
                ...$payload,
                'payment_evidence' => UploadedFile::fake()->image('pending.png'),
            ])
            ->assertStatus(409);

        $this->post(route('expenses.payment.store', $approvedExpense), [
            ...$payload,
            'payment_evidence' => UploadedFile::fake()->image('payment.png'),
        ])
            ->assertRedirect(route('expenses.index'));

        $this->post(route('expenses.payment.store', $approvedExpense), [
            ...$payload,
            'payment_evidence' => UploadedFile::fake()->image('duplicate.png'),
        ])
            ->assertStatus(409);

        $this->assertSame(Expense::STATUS_APPROVED, $approvedExpense->fresh()->status);
        $this->assertSame(1, AuditLog::query()->where('event', 'expense.paid')->count());
        $this->assertNull($pendingExpense->fresh()->paid_date);
    }

    public function test_payment_cannot_be_recorded_without_a_photo_evidence(): void
    {
        $finance = User::factory()->create(['role' => 'finance']);
        $expense = Expense::factory()->create(['status' => Expense::STATUS_APPROVED]);

        $this->actingAs($finance)
            ->post(route('expenses.payment.store', $expense), [
                'paid_date' => today()->toDateString(),
                'payment_method' => Expense::PAYMENT_METHOD_TRANSFER,
            ])
            ->assertSessionHasErrors('payment_evidence');

        $this->assertNull($expense->fresh()->paid_date);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_finance_must_record_the_actual_payment_method(): void
    {
        Storage::fake('local');
        $finance = User::factory()->create(['role' => 'finance']);
        $expense = Expense::factory()->create(['status' => Expense::STATUS_APPROVED]);

        $this->actingAs($finance)
            ->post(route('expenses.payment.store', $expense), [
                'paid_date' => today()->toDateString(),
                'payment_evidence' => UploadedFile::fake()->image('payment.png'),
            ])
            ->assertSessionHasErrors('payment_method');

        $this->assertNull($expense->fresh()->paid_date);
        $this->assertDatabaseCount('audit_logs', 0);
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
            'payment_method' => Expense::PAYMENT_METHOD_TRANSFER,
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
            ->assertDontSee('TRF-REPORT-001')
            ->assertSee($payer->name);

        $response = $this->get(route('reports.export', ['month' => today()->format('Y-m')]))
            ->assertDownload();

        $this->assertStringContainsString('Tanggal pembayaran', $response->streamedContent());
        $this->assertStringNotContainsString('TRF-REPORT-001', $response->streamedContent());
    }

    public function test_expense_detail_and_history_are_connected_for_finance(): void
    {
        $finance = User::factory()->create(['role' => 'finance']);
        $expense = Expense::factory()->create([
            'status' => Expense::STATUS_APPROVED,
            'amount' => 2500000,
            'description' => 'Pembelian solar DT',
        ]);

        $this->actingAs($finance)
            ->get(route('expenses.show', $expense))
            ->assertOk()
            ->assertSeeText($expense->expenseNumber())
            ->assertSeeText('Pembelian solar DT')
            ->assertSeeText('Rp 2.500.000');

        $this->get(route('expenses.history', ['q' => 'Pembelian solar DT']))
            ->assertOk()
            ->assertSeeText('Pembelian solar DT')
            ->assertSeeText('Lihat detail');
    }

    public function test_expense_history_totals_follow_the_active_filters(): void
    {
        $finance = User::factory()->create(['role' => 'finance']);
        Expense::factory()->create([
            'amount' => 300000,
            'description' => 'Solar unit utama',
            'status' => Expense::STATUS_APPROVED,
            'paid_date' => today()->toDateString(),
        ]);
        Expense::factory()->create([
            'amount' => 900000,
            'description' => 'Perawatan unit cadangan',
            'status' => Expense::STATUS_APPROVED,
            'paid_date' => today()->toDateString(),
        ]);

        $this->actingAs($finance)
            ->get(route('expenses.history', ['q' => 'unit utama']))
            ->assertOk()
            ->assertSeeText('Solar unit utama')
            ->assertDontSeeText('Perawatan unit cadangan')
            ->assertViewHas('historySummary', [
                'paid_total' => 300000,
                'paid_count' => 1,
            ]);
    }

    public function test_owner_can_approve_expense_but_not_record_payment(): void
    {
        Storage::fake('local');
        $owner = User::factory()->create(['role' => 'owner']);
        $expense = Expense::factory()->create([
            'status' => Expense::STATUS_PENDING,
        ]);

        $this->actingAs($owner)
            ->post(route('expenses.review', $expense), [
                'status' => Expense::STATUS_APPROVED,
            ])
            ->assertRedirect(route('expenses.index'));

        $expense->refresh();
        $this->assertSame(Expense::STATUS_APPROVED, $expense->status);

        $this->post(route('expenses.payment.store', $expense), [
            'paid_date' => today()->toDateString(),
            'payment_method' => Expense::PAYMENT_METHOD_TRANSFER,
            'payment_evidence' => UploadedFile::fake()->image('owner-payment.png'),
        ])->assertForbidden();
    }

    public function test_guests_cannot_record_payment(): void
    {
        $expense = Expense::factory()->create(['status' => Expense::STATUS_APPROVED]);

        $this->post(route('expenses.payment.store', $expense), [
            'paid_date' => today()->toDateString(),
        ])->assertRedirect(route('login'));
    }
}
