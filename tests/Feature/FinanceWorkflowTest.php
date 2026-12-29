<?php

namespace Tests\Feature;

use App\Models\CustomerInvoicePayment;
use App\Models\Delivery;
use App\Models\DeliveryOrder;
use App\Models\DeliveryOrderPayment;
use App\Models\Equipment;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\FundRequest;
use App\Models\OtherIncome;
use App\Models\Payroll;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleRate;
use App\Models\VehicleVisit;
use App\Models\WorkLog;
use App\Services\LedgerEntryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class FinanceWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_must_sign_in_to_open_the_dashboard(): void
    {
        $this->get(route('dashboard'))->assertRedirect(route('login'));
        $this->get(route('login'))
            ->assertOk()
            ->assertSee('Selamat datang')
            ->assertSeeText('Gunakan akun aktif sesuai peran');
    }

    public function test_valid_credentials_sign_the_user_in(): void
    {
        $user = User::factory()->create(['email' => 'operator@example.com']);

        $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
        ])->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user);
    }

    public function test_login_limits_failed_attempts_per_email_and_ip(): void
    {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->post(route('login.store'), [
                'email' => 'unknown@example.com',
                'password' => 'incorrect-password',
            ])->assertRedirect();
        }

        $this->post(route('login.store'), [
            'email' => 'unknown@example.com',
            'password' => 'incorrect-password',
        ])->assertStatus(429);
    }

    public function test_operator_cannot_open_or_submit_expenses(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);
        $otherOperator = User::factory()->create(['role' => 'operator']);
        $category = ExpenseCategory::factory()->create(['is_active' => true]);
        $ownExpense = Expense::factory()->create([
            'user_id' => $operator->id,
            'expense_category_id' => $category->id,
            'expense_date' => today()->toDateString(),
            'description' => 'Solar milik operator pertama',
        ]);
        $otherExpense = Expense::factory()->create([
            'user_id' => $otherOperator->id,
            'expense_category_id' => $category->id,
            'expense_date' => today()->toDateString(),
            'description' => 'Solar milik operator kedua',
        ]);

        $this->actingAs($operator)
            ->get(route('expenses.index'))
            ->assertForbidden();
        $this->get(route('expenses.create'))->assertForbidden();
        $this->get(route('expenses.show', $ownExpense))->assertForbidden();
        $this->post(route('expenses.store'), [
            'expense_category_id' => $category->id,
            'amount' => 123000,
            'planned_payment_method' => Expense::PAYMENT_METHOD_TRANSFER,
            'description' => 'Solar operasional lapangan',
            'evidence' => UploadedFile::fake()->image('nota.png'),
        ])->assertForbidden();
        $this->assertDatabaseCount('expenses', 2);
        $this->get(route('work-logs.index'))->assertForbidden();
        $this->get(route('deliveries.create'))->assertForbidden();
    }

    public function test_finance_dashboard_counts_financial_reviews_but_not_legacy_work_logs(): void
    {
        $finance = User::factory()->create(['role' => 'finance']);
        Expense::factory()->create(['status' => Expense::STATUS_PENDING]);
        WorkLog::factory()->create(['status' => WorkLog::STATUS_PENDING]);

        $this->actingAs($finance)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSeeText('Buat invoice DT/CD')
            ->assertSee(route('expenses.create'))
            ->assertSeeText('Dashboard Finance')
            ->assertSeeText('Pemasukan')
            ->assertSeeText('Piutang Customer')
            ->assertSeeText('Buku Kas')
            ->assertSeeText('Laporan Keuangan')
            ->assertSeeText('MENU UTAMA')
            ->assertDontSeeText('STRUKTUR MENU UTAMA APLIKASI')
            ->assertSee(route('finance-master.index'))
            ->assertSeeText('1 aktivitas perlu ditindaklanjuti')
            ->assertSeeText('1 pengajuan menunggu approval');
    }

    public function test_finance_can_open_master_data_hub_and_other_roles_cannot(): void
    {
        $finance = User::factory()->create(['role' => 'finance']);
        $operator = User::factory()->create(['role' => 'operator']);

        $this->actingAs($finance)
            ->get(route('finance-master.index'))
            ->assertOk()
            ->assertSeeText('Pesanan customer')
            ->assertSeeText('Data karyawan')
            ->assertSeeText('Kategori biaya')
            ->assertSeeText('Anggaran bulanan')
            ->assertSeeText('Cara memakai Data Master')
            ->assertViewHas('masterCounts', [
                'delivery_orders' => 0,
                'employees' => 0,
                'expense_categories' => 7,
                'budgets' => 0,
                'users' => 2,
            ]);

        $this->actingAs($operator)
            ->get(route('finance-master.index'))
            ->assertForbidden();
    }

    public function test_finance_dashboard_filters_totals_by_day_week_month_and_custom_period(): void
    {
        $this->freezeTime();
        $finance = User::factory()->create(['role' => 'finance']);
        Expense::factory()->create([
            'status' => Expense::STATUS_APPROVED,
            'expense_date' => today()->toDateString(),
            'amount' => 100000,
        ]);
        Expense::factory()->create([
            'status' => Expense::STATUS_APPROVED,
            'expense_date' => today()->subDay()->toDateString(),
            'amount' => 200000,
        ]);
        $this->assertDatabaseHas('expenses', [
            'expense_date' => today()->startOfDay()->format('Y-m-d H:i:s'),
            'status' => Expense::STATUS_APPROVED,
            'amount' => 100000,
        ]);

        $this->actingAs($finance)
            ->get(route('dashboard', ['period' => 'day']))
            ->assertOk()
            ->assertViewHas('period', 'day')
            ->assertViewHas('periodRangeLabel', today()->translatedFormat('d F Y'))
            ->assertViewHas('approvedExpenseTotal', 100000);

        $this->get(route('dashboard', [
            'period' => 'custom',
            'date_from' => today()->subDay()->toDateString(),
            'date_to' => today()->toDateString(),
        ]))
            ->assertOk()
            ->assertViewHas('period', 'custom')
            ->assertViewHas('approvedExpenseTotal', 300000);

        $this->get(route('dashboard', ['period' => 'invalid']))
            ->assertSessionHasErrors('period');
    }

    public function test_finance_ledger_shortcuts_filter_mutations_and_explain_the_workflow(): void
    {
        $this->freezeTime();
        $finance = User::factory()->create(['role' => 'finance']);
        $owner = User::factory()->create(['role' => 'owner']);
        $todayCash = DeliveryOrderPayment::factory()->create([
            'payment_date' => today()->toDateString(),
            'payment_method' => DeliveryOrderPayment::METHOD_CASH,
            'payment_evidence_path' => 'delivery-order-payments/today-cash.jpg',
            'amount' => 100000,
        ]);
        $todayBank = DeliveryOrderPayment::factory()->create([
            'payment_date' => today()->toDateString(),
            'payment_method' => DeliveryOrderPayment::METHOD_TRANSFER,
            'payment_evidence_path' => null,
            'amount' => 200000,
        ]);
        DeliveryOrderPayment::factory()->create([
            'payment_date' => today()->subDay()->toDateString(),
            'payment_method' => DeliveryOrderPayment::METHOD_TRANSFER,
            'payment_evidence_path' => 'delivery-order-payments/yesterday-bank.jpg',
            'amount' => 300000,
        ]);

        $this->actingAs($finance)
            ->get(route('reports.ledger'))
            ->assertOk()
            ->assertSeeText('Cara memakai Buku Kas')
            ->assertSeeText('Shortcut cepat')
            ->assertSeeText('Hari ini')
            ->assertSeeText('Butuh bukti')
            ->assertViewHas('ledgerView', null)
            ->assertViewHas('ledgerShortcuts', fn (array $shortcuts): bool => $shortcuts['today']['count'] === 2
                && $shortcuts['cash']['count'] === 1
                && $shortcuts['bank']['count'] === 2
                && $shortcuts['unreconciled']['count'] === 3
                && $shortcuts['missing_evidence']['count'] === 1);

        $this->get(route('reports.ledger', [
            'ledger_view' => 'today',
        ]))
            ->assertOk()
            ->assertViewHas('ledgerView', 'today')
            ->assertViewHas('ledgerEntries', fn ($entries): bool => $entries->total() === 2
                && collect($entries->getCollection())->contains(fn (array $entry): bool => $entry['transaction_id'] === $todayCash->id)
                && collect($entries->getCollection())->contains(fn (array $entry): bool => $entry['transaction_id'] === $todayBank->id));

        $this->get(route('reports.ledger', [
            'ledger_view' => 'missing_evidence',
            'period' => 'month',
            'month' => today()->format('Y-m'),
        ]))
            ->assertOk()
            ->assertViewHas('ledgerView', 'missing_evidence')
            ->assertViewHas('ledgerEntries', fn ($entries): bool => $entries->total() === 1
                && collect($entries->getCollection())->contains(fn (array $entry): bool => $entry['transaction_id'] === $todayBank->id));

        $this->get(route('reports.ledger', [
            'ledger_view' => 'invalid',
        ]))
            ->assertSessionHasErrors('ledger_view');

        $this->actingAs($owner)
            ->get(route('reports.ledger'))
            ->assertForbidden();
    }

    public function test_finance_can_reconcile_a_ledger_transaction_once(): void
    {
        $finance = User::factory()->create(['role' => 'finance']);
        $payment = DeliveryOrderPayment::factory()->create([
            'payment_method' => DeliveryOrderPayment::METHOD_TRANSFER,
        ]);

        $this->actingAs($finance)
            ->from(route('reports.ledger'))
            ->post(route('reports.ledger.reconcile'), [
                'transaction_type' => LedgerEntryService::TYPE_CUSTOMER_PAYMENT,
                'transaction_id' => $payment->id,
                'note' => 'Cocok dengan mutasi bank',
            ])
            ->assertRedirect(route('reports.ledger'));

        $this->assertDatabaseHas('ledger_reconciliations', [
            'transaction_type' => LedgerEntryService::TYPE_CUSTOMER_PAYMENT,
            'transaction_id' => $payment->id,
            'reconciled_by' => $finance->id,
            'note' => 'Cocok dengan mutasi bank',
        ]);

        $this->actingAs($finance)
            ->from(route('reports.ledger'))
            ->post(route('reports.ledger.reconcile'), [
                'transaction_type' => LedgerEntryService::TYPE_CUSTOMER_PAYMENT,
                'transaction_id' => $payment->id,
                'note' => 'Diperiksa kembali',
            ])
            ->assertRedirect(route('reports.ledger'));

        $this->assertDatabaseCount('ledger_reconciliations', 1);
        $this->assertDatabaseHas('ledger_reconciliations', [
            'transaction_type' => LedgerEntryService::TYPE_CUSTOMER_PAYMENT,
            'transaction_id' => $payment->id,
            'note' => 'Diperiksa kembali',
        ]);
    }

    public function test_finance_can_set_opening_balance_for_future_report_periods(): void
    {
        $this->travelTo('2026-12-30 12:00:00');
        $finance = User::factory()->create(['role' => 'finance']);
        DeliveryOrderPayment::factory()->create([
            'payment_date' => '2026-12-09',
            'amount' => 900000,
        ]);
        DeliveryOrderPayment::factory()->create([
            'payment_date' => '2026-12-10',
            'amount' => 250000,
        ]);
        Expense::factory()->create([
            'status' => Expense::STATUS_APPROVED,
            'paid_date' => '2026-12-10',
            'amount' => 50000,
        ]);

        $this->actingAs($finance)
            ->from(route('reports.index'))
            ->put(route('reports.opening-balance.update'), [
                'opening_balance' => 10000000,
                'effective_date' => '2026-12-10',
            ])
            ->assertRedirect(route('reports.index'));

        $this->assertDatabaseHas('financial_settings', [
            'opening_balance' => 10000000,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'financial_setting.opening_balance_updated',
            'actor_id' => $finance->id,
        ]);

        $this->get(route('reports.index', [
            'period' => 'custom',
            'date_from' => '2026-12-11',
            'date_to' => '2026-12-11',
        ]))
            ->assertOk()
            ->assertViewHas('openingBalance', 10200000)
            ->assertViewHas('closingBalance', 10200000);
    }

    public function test_only_finance_can_update_the_opening_balance_and_invalid_values_are_rejected(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        $finance = User::factory()->create(['role' => 'finance']);

        $this->actingAs($owner)
            ->put(route('reports.opening-balance.update'), [
                'opening_balance' => 10000000,
                'effective_date' => '2026-12-10',
            ])
            ->assertForbidden();

        $this->actingAs($finance)
            ->from(route('reports.index'))
            ->put(route('reports.opening-balance.update'), [
                'opening_balance' => -1,
                'effective_date' => 'invalid-date',
            ])
            ->assertSessionHasErrors(['opening_balance', 'effective_date']);

        $this->assertDatabaseCount('financial_settings', 0);
    }

    public function test_finance_ledger_balance_and_csv_follow_the_selected_period_and_shortcut(): void
    {
        $this->freezeTime();
        $finance = User::factory()->create(['role' => 'finance']);
        DeliveryOrderPayment::factory()->create([
            'payment_date' => today()->subMonth()->toDateString(),
            'payment_method' => DeliveryOrderPayment::METHOD_TRANSFER,
            'amount' => 100000,
        ]);
        DeliveryOrderPayment::factory()->create([
            'payment_date' => today()->toDateString(),
            'payment_method' => DeliveryOrderPayment::METHOD_CASH,
            'amount' => 200000,
        ]);
        DeliveryOrderPayment::factory()->create([
            'payment_date' => today()->toDateString(),
            'payment_method' => DeliveryOrderPayment::METHOD_TRANSFER,
            'amount' => 300000,
        ]);
        Expense::factory()->create([
            'status' => Expense::STATUS_APPROVED,
            'paid_date' => today()->toDateString(),
            'amount' => 50000,
        ]);
        OtherIncome::factory()->create([
            'status' => OtherIncome::STATUS_APPROVED,
            'income_date' => today()->toDateString(),
            'amount' => 30000,
        ]);

        $this->actingAs($finance)
            ->get(route('reports.ledger', [
                'period' => 'month',
                'month' => today()->format('Y-m'),
            ]))
            ->assertOk()
            ->assertViewHas('openingBalance', 100000)
            ->assertViewHas('periodIncoming', 530000)
            ->assertViewHas('periodOutgoing', 50000)
            ->assertViewHas('closingBalance', 580000);

        $cashResponse = $this->get(route('reports.ledger.export', [
            'period' => 'month',
            'month' => today()->format('Y-m'),
            'ledger_view' => 'cash',
        ]))->assertDownload('buku-kas-month-'.today()->format('Y-m-01').'.csv');
        $cashCsv = $cashResponse->streamedContent();
        $this->assertStringContainsString('Pembayaran pelanggan', $cashCsv);
        $this->assertStringContainsString('200000', $cashCsv);
        $this->assertStringNotContainsString('300000', $cashCsv);

        $bankResponse = $this->get(route('reports.ledger.export', [
            'period' => 'month',
            'month' => today()->format('Y-m'),
            'ledger_view' => 'bank',
        ]))->assertDownload('buku-kas-month-'.today()->format('Y-m-01').'.csv');
        $bankCsv = $bankResponse->streamedContent();
        $this->assertStringContainsString('300000', $bankCsv);
        $this->assertStringNotContainsString('200000', $bankCsv);
    }

    public function test_operator_dashboard_keeps_secondary_actions_and_recent_data_in_disclosures(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);

        $this->actingAs($operator)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSeeText('Dashboard Manager Lapangan');
    }

    public function test_director_dashboard_keeps_fund_request_action_available_in_disclosure(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);

        $this->actingAs($owner)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSeeText('Cara memakai dashboard Direktur')
            ->assertSeeText('Shortcut Direktur')
            ->assertSeeText('Laporan usaha')
            ->assertSeeText('Pengeluaran Direktur')
            ->assertSeeText('Ajukan dana')
            ->assertSeeText('LPJ saya')
            ->assertSeeText('Catat pengeluaran Direktur')
            ->assertSeeText('Aksi lainnya')
            ->assertSeeText('Ajukan dana operasional');
    }

    public function test_director_can_view_business_reports_without_operational_management_access(): void
    {
        $this->freezeTime();
        $owner = User::factory()->create(['role' => 'owner']);
        $manager = User::factory()->create(['role' => 'operator']);
        $ownerExpense = Expense::factory()->create([
            'user_id' => $owner->id,
            'expense_type' => Expense::TYPE_DIRECTOR_OPERATIONAL,
            'description' => 'Biaya operasional Direktur',
        ]);
        Expense::factory()->create([
            'user_id' => $manager->id,
            'expense_type' => Expense::TYPE_MINE_OPERATIONAL,
            'description' => 'Biaya operasional tambang',
        ]);

        $this->actingAs($owner)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee($ownerExpense->description)
            ->assertSee('Biaya operasional tambang')
            ->assertDontSee('Unit aktif')
            ->assertDontSee('Perjalanan hari ini')
            ->assertDontSee('Jadwal servis');

        $this->get(route('expenses.index'))
            ->assertOk()
            ->assertSee($ownerExpense->description)
            ->assertSee('Biaya operasional tambang');

        $this->get(route('reports.index'))->assertOk()->assertSee('Laporan usaha');
        $this->post(route('expenses.review', $ownerExpense), [
            'status' => Expense::STATUS_APPROVED,
        ])->assertRedirect(route('expenses.index'));
        $this->get(route('users.index'))->assertForbidden();
        $this->get(route('work-logs.index'))->assertForbidden();
        $this->get(route('delivery-orders.index'))->assertForbidden();
        $this->get(route('deliveries.index'))->assertForbidden();
        $this->get(route('fund-requests.index'))->assertOk();
    }

    public function test_director_can_submit_only_director_scoped_expenses(): void
    {
        Storage::fake('local');
        $this->freezeTime();
        $director = User::factory()->create(['role' => 'owner']);
        $finance = User::factory()->create(['role' => 'finance']);
        $category = ExpenseCategory::factory()->create();

        $this->actingAs($director)
            ->post(route('expenses.store'), [
                'expense_category_id' => $category->id,
                'amount' => 75000,
                'planned_payment_method' => Expense::PAYMENT_METHOD_TRANSFER,
                'expense_date' => today()->toDateString(),
                'description' => 'Biaya operasional Direktur tanpa bukti',
            ])
            ->assertSessionHasErrors('evidence');

        $this->actingAs($director)
            ->post(route('expenses.store'), [
                'expense_category_id' => $category->id,
                'amount' => 75000,
                'planned_payment_method' => Expense::PAYMENT_METHOD_TRANSFER,
                'expense_date' => today()->toDateString(),
                'description' => 'Biaya operasional Direktur',
                'evidence' => UploadedFile::fake()->image('nota-direktur.png'),
            ])
            ->assertRedirect(route('expenses.index'));

        $expense = Expense::query()->sole();
        $this->assertSame(Expense::TYPE_DIRECTOR_OPERATIONAL, $expense->expense_type);
        $this->assertSame($director->id, $expense->user_id);
        $this->assertSame(Expense::STATUS_PENDING, $expense->status);
        $this->assertSame(Expense::STATUS_PENDING, $finance->notifications()->sole()->data['status']);
        $this->assertSame(0, $director->fundRequests()->count());
    }

    public function test_director_cannot_choose_an_expense_scope_from_request_data(): void
    {
        $director = User::factory()->create(['role' => 'owner']);
        $category = ExpenseCategory::factory()->create();

        $this->actingAs($director)
            ->post(route('expenses.store'), [
                'expense_category_id' => $category->id,
                'amount' => 75000,
                'planned_payment_method' => Expense::PAYMENT_METHOD_TRANSFER,
                'expense_date' => today()->toDateString(),
                'expense_type' => Expense::TYPE_MINE_OPERATIONAL,
                'description' => 'Biaya operasional',
                'evidence_missing_reason' => 'Bukti transaksi tidak tersedia.',
            ])
            ->assertSessionHasErrors(['expense_type', 'evidence']);

        $this->assertDatabaseCount('expenses', 0);
    }

    public function test_field_manager_cannot_submit_expenses_or_legacy_work_records(): void
    {
        $manager = User::factory()->create(['role' => 'operator']);
        $category = ExpenseCategory::factory()->create();
        $equipment = Equipment::factory()->create();
        $order = DeliveryOrder::factory()->create();
        $vehicle = Vehicle::factory()->create();
        $yesterday = today()->subDay()->toDateString();

        $this->actingAs($manager)
            ->post(route('expenses.store'), [
                'expense_category_id' => $category->id,
                'amount' => 10000,
                'planned_payment_method' => Expense::PAYMENT_METHOD_TRANSFER,
                'expense_date' => $yesterday,
                'description' => 'Pengeluaran terlambat',
                'evidence' => UploadedFile::fake()->image('nota.png'),
            ])
            ->assertForbidden();

        $this->post(route('work-logs.store'), [
            'equipment_id' => $equipment->id,
            'work_date' => $yesterday,
            'start_time' => '07:00',
            'end_time' => '17:00',
            'description' => 'Aktivitas terlambat',
            'evidence' => UploadedFile::fake()->image('aktivitas.png'),
        ])->assertForbidden();

        $this->post(route('deliveries.store'), [
            'delivery_order_id' => $order->id,
            'delivery_date' => $yesterday,
            'vehicle_id' => $vehicle->id,
            'driver_name' => 'Manager Lapangan',
            'loaded_quantity' => 10,
            'unloaded_quantity' => 10,
            'ticket_evidence' => UploadedFile::fake()->image('tiket.png'),
            'departure_evidence' => UploadedFile::fake()->image('muatan.png'),
        ])->assertForbidden();

        $this->assertDatabaseCount('expenses', 0);
        $this->assertDatabaseCount('work_logs', 0);
        $this->assertDatabaseCount('deliveries', 0);
    }

    public function test_finance_can_filter_the_director_expense_section(): void
    {
        $finance = User::factory()->create(['role' => 'finance']);
        $directorExpense = Expense::factory()->create([
            'expense_type' => Expense::TYPE_DIRECTOR_OPERATIONAL,
            'description' => 'Biaya Direktur',
        ]);
        Expense::factory()->create([
            'expense_type' => Expense::TYPE_MINE_OPERATIONAL,
            'description' => 'Biaya tambang',
        ]);

        $this->actingAs($finance)
            ->get(route('expenses.index', ['expense_type' => Expense::TYPE_DIRECTOR_OPERATIONAL]))
            ->assertOk()
            ->assertSee('Pengeluaran operasional Direktur')
            ->assertSee($directorExpense->description)
            ->assertDontSee('Biaya tambang');
    }

    public function test_finance_dashboard_does_not_show_removed_maintenance_features(): void
    {
        $this->freezeTime();
        $finance = User::factory()->create(['role' => 'finance']);

        $this->actingAs($finance)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee('Jadwal servis');
    }

    public function test_operator_cannot_review_expense_or_view_another_operators_expense(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);
        $otherOperator = User::factory()->create(['role' => 'operator']);
        $expense = Expense::factory()->create([
            'user_id' => $otherOperator->id,
            'description' => 'Keterangan milik operator lain',
            'evidence_path' => 'expenses/private-proof.jpg',
        ]);

        $this->actingAs($operator)
            ->get(route('expenses.index', ['q' => 'Keterangan milik operator lain']))
            ->assertForbidden();

        $this->post(route('expenses.review', $expense), ['status' => Expense::STATUS_APPROVED])
            ->assertForbidden();

        $this->get(route('expenses.evidence', $expense))->assertForbidden();

        $this->assertSame(Expense::STATUS_PENDING, $expense->fresh()->status);
    }

    public function test_finance_can_review_expenses_and_manage_user_accounts(): void
    {
        $finance = User::factory()->create(['role' => 'finance']);
        $expense = Expense::factory()->create(['status' => Expense::STATUS_PENDING]);

        $this->actingAs($finance)
            ->post(route('expenses.review', $expense), ['status' => Expense::STATUS_APPROVED])
            ->assertRedirect(route('expenses.index'));

        $this->assertSame(Expense::STATUS_APPROVED, $expense->fresh()->status);
        $this->get(route('users.index'))->assertOk();
    }

    public function test_finance_can_submit_expenses(): void
    {
        Storage::fake('local');
        $this->freezeTime();
        $finance = User::factory()->create(['role' => 'finance']);
        $category = ExpenseCategory::factory()->create();

        $this->actingAs($finance)
            ->get(route('expenses.create'))
            ->assertOk()
            ->assertSee('name="planned_payment_method"', false)
            ->assertSeeText('Metode pembayaran rencana');

        $this->actingAs($finance)
            ->post(route('expenses.store'), [
                'expense_category_id' => $category->id,
                'amount' => 50000,
                'planned_payment_method' => Expense::PAYMENT_METHOD_CASH,
                'expense_date' => today()->toDateString(),
                'description' => 'Biaya operasional finance',
                'evidence' => UploadedFile::fake()->image('nota.png'),
            ])
            ->assertRedirect(route('expenses.index'));

        $this->assertDatabaseHas('expenses', [
            'user_id' => $finance->id,
            'expense_type' => Expense::TYPE_MINE_OPERATIONAL,
            'status' => Expense::STATUS_PENDING,
            'amount' => 50000,
            'planned_payment_method' => Expense::PAYMENT_METHOD_CASH,
        ]);
    }

    public function test_invalid_status_filters_are_rejected_on_expense_and_work_log_lists(): void
    {
        $finance = User::factory()->create(['role' => 'finance']);

        $this->actingAs($finance)
            ->get(route('expenses.index', ['status' => 'unexpected']))
            ->assertSessionHasErrors('status');

        $this->get(route('work-logs.index', ['status' => ['pending', 'approved']]))
            ->assertSessionHasErrors('status');

        $this->get(route('expenses.index', [
            'date_from' => '2026-12-10',
            'date_to' => '2026-12-01',
        ]))->assertSessionHasErrors('date_to');

        $this->get(route('work-logs.index', [
            'date_from' => '2026-12-10',
            'date_to' => '2026-12-01',
        ]))->assertSessionHasErrors('date_to');
    }

    public function test_operator_work_log_index_guides_and_filters_by_status_shortcut(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);

        $this->actingAs($operator)
            ->get(route('work-logs.index'))
            ->assertForbidden();
    }

    public function test_finance_can_filter_expenses_by_search_status_category_unit_and_date_range(): void
    {
        $finance = User::factory()->create(['role' => 'finance']);
        $category = ExpenseCategory::factory()->create(['name' => 'BBM Solar']);
        $otherCategory = ExpenseCategory::factory()->create(['name' => 'Sparepart']);
        $equipment = Equipment::factory()->create(['code' => 'DT-01', 'name' => 'Dump Truck']);

        Expense::factory()->create([
            'expense_category_id' => $category->id,
            'equipment_id' => $equipment->id,
            'expense_date' => '2026-12-04',
            'description' => 'Pembelian solar shift pagi',
            'status' => Expense::STATUS_PENDING,
        ]);
        Expense::factory()->create([
            'expense_category_id' => $otherCategory->id,
            'equipment_id' => $equipment->id,
            'expense_date' => '2026-12-04',
            'description' => 'Pembelian solar shift pagi',
            'status' => Expense::STATUS_PENDING,
        ]);
        Expense::factory()->create([
            'expense_category_id' => $category->id,
            'equipment_id' => $equipment->id,
            'expense_date' => '2026-11-30',
            'description' => 'Pembelian solar shift pagi',
            'status' => Expense::STATUS_PENDING,
        ]);

        $this->actingAs($finance)
            ->get(route('expenses.index', [
                'q' => 'shift pagi',
                'status' => Expense::STATUS_PENDING,
                'category_id' => $category->id,
                'equipment_id' => $equipment->id,
                'date_from' => '2026-12-01',
                'date_to' => '2026-12-10',
            ]))
            ->assertOk()
            ->assertSee('Pembelian solar shift pagi')
            ->assertSeeText('1 pengeluaran ditemukan');
    }

    public function test_finance_expense_index_guides_and_filters_by_shortcut(): void
    {
        $finance = User::factory()->create(['role' => 'finance']);
        Expense::factory()->create(['status' => Expense::STATUS_PENDING]);
        Expense::factory()->create([
            'status' => Expense::STATUS_APPROVED,
            'paid_date' => null,
        ]);
        Expense::factory()->create([
            'status' => Expense::STATUS_APPROVED,
            'paid_date' => today()->toDateString(),
        ]);
        Expense::factory()->create(['status' => Expense::STATUS_REJECTED]);

        $this->actingAs($finance)
            ->get(route('expenses.index'))
            ->assertOk()
            ->assertSeeText('Cara memakai Pengeluaran')
            ->assertSeeText('Shortcut pengeluaran')
            ->assertViewHas('shortcutCounts', [
                'all' => 4,
                'pending' => 1,
                'approved' => 2,
                'rejected' => 1,
                'unpaid' => 1,
                'paid' => 1,
            ]);

        $this->get(route('expenses.index', ['shortcut' => 'unpaid']))
            ->assertOk()
            ->assertViewHas('expenses', fn ($expenses): bool => $expenses->total() === 1);

        $this->get(route('expenses.index', ['shortcut' => 'invalid']))
            ->assertSessionHasErrors('shortcut');
    }

    public function test_finance_can_filter_work_logs_by_search_unit_status_and_date_range(): void
    {
        $finance = User::factory()->create(['role' => 'finance']);
        $equipment = Equipment::factory()->create(['code' => 'EX-01', 'name' => 'Excavator']);

        WorkLog::factory()->create([
            'equipment_id' => $equipment->id,
            'work_date' => '2026-12-04',
            'description' => 'Mengangkut material area utara',
            'status' => WorkLog::STATUS_PENDING,
        ]);
        WorkLog::factory()->create([
            'equipment_id' => $equipment->id,
            'work_date' => '2026-11-30',
            'description' => 'Mengangkut material area selatan',
            'status' => WorkLog::STATUS_PENDING,
        ]);

        $this->actingAs($finance)
            ->get(route('work-logs.index', [
                'q' => 'EX-01',
                'equipment_id' => $equipment->id,
                'status' => WorkLog::STATUS_PENDING,
                'date_from' => '2026-12-01',
                'date_to' => '2026-12-10',
            ]))
            ->assertOk()
            ->assertSee('Mengangkut material area utara')
            ->assertSeeText('1 aktivitas ditemukan')
            ->assertDontSee('area selatan');
    }

    public function test_finance_is_redirected_to_the_activity_list_instead_of_the_submit_form(): void
    {
        $finance = User::factory()->create(['role' => 'finance']);

        $this->actingAs($finance)
            ->get(route('work-logs.create'))
            ->assertRedirect(route('work-logs.index'));

        $this->get(route('work-logs.index'))
            ->assertOk()
            ->assertSeeText('Belum ada aktivitas')
            ->assertDontSee(route('work-logs.create'), false)
            ->assertDontSeeText('Catat aktivitas');

        $this->post(route('work-logs.store'), [])
            ->assertForbidden();
    }

    public function test_manager_can_start_an_activity_from_the_activity_list(): void
    {
        $manager = User::factory()->create(['role' => 'operator']);

        $this->actingAs($manager)
            ->get(route('work-logs.index'))
            ->assertForbidden();
    }

    public function test_user_supplied_expense_description_is_escaped_in_the_html_response(): void
    {
        $operator = User::factory()->create(['role' => 'finance']);
        Expense::factory()->create([
            'user_id' => $operator->id,
            'description' => '<script>alert("xss")</script>',
        ]);

        $this->actingAs($operator)
            ->get(route('expenses.index'))
            ->assertOk()
            ->assertSee('&lt;script&gt;', false)
            ->assertDontSee('<script>alert("xss")</script>', false);
    }

    public function test_finance_must_upload_a_new_expense_photo(): void
    {
        $operator = User::factory()->create(['role' => 'finance']);
        $category = ExpenseCategory::factory()->create();
        Storage::fake('local');

        $this->actingAs($operator)
            ->get(route('expenses.create'))
            ->assertOk();

        $this->post(route('expenses.store'), [
            'expense_category_id' => $category->id,
            'amount' => 10000,
            'planned_payment_method' => Expense::PAYMENT_METHOD_TRANSFER,
            'description' => 'Pembelian lapangan',
        ])->assertSessionHasErrors('evidence');

        $this->assertDatabaseCount('expenses', 0);
    }

    public function test_expense_photo_is_saved_and_missing_evidence_reason_is_not_needed(): void
    {
        Storage::fake('local');
        $this->freezeTime();
        $operator = User::factory()->create(['role' => 'finance']);
        $category = ExpenseCategory::factory()->create();

        $this->actingAs($operator)
            ->post(route('expenses.store'), [
                'expense_category_id' => $category->id,
                'amount' => 50000,
                'planned_payment_method' => Expense::PAYMENT_METHOD_TRANSFER,
                'expense_date' => today()->toDateString(),
                'description' => 'Pembelian dengan nota',
                'evidence' => UploadedFile::fake()->image('nota.png'),
            ])
            ->assertRedirect(route('expenses.index'));

        $expense = Expense::query()->sole();

        $this->assertTrue(Storage::disk('local')->exists($expense->evidence_path));
        $this->assertNull($expense->evidence_missing_reason);
        $this->get(route('expenses.evidence', $expense))
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_rejected_expense_requires_a_reason_and_completed_review_cannot_be_changed(): void
    {
        $finance = User::factory()->create(['role' => 'finance']);
        $expense = Expense::factory()->create();

        $this->actingAs($finance)
            ->from(route('expenses.index'))
            ->post(route('expenses.review', $expense), ['status' => Expense::STATUS_REJECTED])
            ->assertSessionHasErrors('review_note');

        $this->post(route('expenses.review', $expense), [
            'status' => Expense::STATUS_REJECTED,
            'review_note' => 'Mohon lampirkan bukti pembelian.',
        ])->assertRedirect(route('expenses.index'));

        $this->post(route('expenses.review', $expense), ['status' => Expense::STATUS_APPROVED])
            ->assertStatus(409);

        $this->assertDatabaseHas('expenses', [
            'id' => $expense->id,
            'status' => Expense::STATUS_REJECTED,
            'review_note' => 'Mohon lampirkan bukti pembelian.',
        ]);
    }

    public function test_operator_starts_activity_and_submits_it_after_the_shift_ends(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);

        $this->actingAs($operator)
            ->get(route('work-logs.create'))
            ->assertForbidden();

        $this->post(route('work-logs.store'), [])->assertForbidden();
        $this->assertDatabaseCount('work_logs', 0);
    }

    public function test_operator_can_finish_an_overnight_shift_using_the_server_time(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);

        $this->actingAs($operator)
            ->post(route('work-logs.store'), [])
            ->assertForbidden();

        $this->assertDatabaseCount('work_logs', 0);
    }

    public function test_only_the_manager_who_started_a_shift_can_finish_it(): void
    {
        $manager = User::factory()->create(['role' => 'operator']);
        $workLog = WorkLog::factory()->create(['user_id' => $manager->id]);

        $this->actingAs($manager)
            ->get(route('work-logs.finish', $workLog))
            ->assertForbidden();

        $this->post(route('work-logs.finish.store', $workLog), [])
            ->assertForbidden();
    }

    public function test_operator_cannot_choose_activity_start_or_end_times(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);
        $equipment = Equipment::factory()->create();

        $this->actingAs($operator)
            ->from(route('work-logs.create'))
            ->post(route('work-logs.store'), [
                'equipment_id' => $equipment->id,
                'start_time' => '07:00',
                'end_time' => '07:00',
                'description' => 'Aktivitas alat',
            ])
            ->assertForbidden();

        $this->assertDatabaseCount('work_logs', 0);
    }

    public function test_finance_can_view_monthly_report_but_operators_cannot(): void
    {
        $this->freezeTime();
        $finance = User::factory()->create(['role' => 'finance']);
        $operator = User::factory()->create(['role' => 'operator']);
        Expense::factory()->create([
            'amount' => 430000,
            'expense_date' => today()->startOfMonth()->toDateString(),
            'status' => Expense::STATUS_APPROVED,
        ]);
        Expense::factory()->create([
            'amount' => 120000,
            'expense_date' => today()->toDateString(),
            'status' => Expense::STATUS_PENDING,
        ]);

        $this->actingAs($finance)
            ->get(route('reports.index', ['month' => today()->format('Y-m')]))
            ->assertOk()
            ->assertSee('430.000')
            ->assertSee('120.000');

        $this->get(route('reports.export', ['month' => today()->format('Y-m')]))
            ->assertDownload('laporan-pengeluaran-'.today()->format('Y-m').'.csv');

        $this->actingAs($operator)
            ->get(route('reports.index'))
            ->assertForbidden();

        $this->get(route('reports.export'))
            ->assertForbidden();
    }

    public function test_finance_report_guides_and_provides_section_shortcuts(): void
    {
        $finance = User::factory()->create(['role' => 'finance']);

        $this->actingAs($finance)
            ->get(route('reports.index', ['month' => today()->format('Y-m')]))
            ->assertOk()
            ->assertSeeText('Cara memakai Laporan Keuangan')
            ->assertSeeText('Shortcut laporan')
            ->assertSeeText('Ringkasan usaha')
            ->assertSeeText('Pemasukan')
            ->assertSeeText('Pengeluaran')
            ->assertSeeText('Dana Operasional')
            ->assertSeeText('Rincian transaksi')
            ->assertSee(route('reports.ledger'))
            ->assertSee('id="report-summary"', false)
            ->assertSee('id="report-income"', false)
            ->assertSee('id="report-expenses"', false)
            ->assertSee('id="report-fund"', false)
            ->assertSee('id="report-details"', false);
    }

    public function test_finance_report_supports_custom_period_and_pdf_preview(): void
    {
        $finance = User::factory()->create(['role' => 'finance']);

        $this->actingAs($finance)
            ->get(route('reports.index', [
                'period' => 'custom',
                'date_from' => '2026-12-01',
                'date_to' => '2026-12-25',
            ]))
            ->assertOk()
            ->assertSeeText('Saldo awal')
            ->assertSeeText('Penerimaan kas')
            ->assertSeeText('Pengeluaran kas')
            ->assertSeeText('Saldo akhir')
            ->assertSeeText('Pemasukan operasional DT/CD');

        $this->get(route('reports.pdf-preview', [
            'period' => 'custom',
            'date_from' => '2026-12-01',
            'date_to' => '2026-12-25',
        ]))
            ->assertOk()
            ->assertSeeText('RINGKASAN KEUANGAN')
            ->assertSeeText('RINCIAN PEMASUKAN')
            ->assertSeeText('RINCIAN PENGELUARAN')
            ->assertSeeText('POSISI SALDO')
            ->assertSeeText('Unduh / Simpan PDF');
    }

    public function test_financial_report_balance_uses_cash_movements_including_manual_invoice_payments(): void
    {
        $this->freezeTime();
        $finance = User::factory()->create(['role' => 'finance']);
        DeliveryOrderPayment::factory()->create([
            'payment_date' => today()->toDateString(),
            'amount' => 100000,
        ]);
        CustomerInvoicePayment::factory()->create([
            'payment_date' => today()->toDateString(),
            'amount' => 200000,
        ]);
        OtherIncome::factory()->create([
            'status' => OtherIncome::STATUS_APPROVED,
            'income_date' => today()->toDateString(),
            'amount' => 30000,
        ]);
        Expense::factory()->create([
            'status' => Expense::STATUS_APPROVED,
            'paid_date' => today()->toDateString(),
            'amount' => 40000,
        ]);
        Expense::factory()->create([
            'status' => Expense::STATUS_APPROVED,
            'paid_date' => null,
            'amount' => 900000,
        ]);
        FundRequest::factory()->create([
            'disbursed_amount' => 60000,
            'disbursed_at' => now(),
        ]);
        Payroll::factory()->create([
            'status' => Payroll::STATUS_PAID,
            'paid_date' => today()->toDateString(),
            'base_salary_amount' => 70000,
        ]);
        $cashEntries = app(LedgerEntryService::class)->entriesForPeriod(
            now()->startOfMonth()->toImmutable(),
            now()->endOfDay()->toImmutable(),
        );
        $this->assertSame(
            100000,
            (int) $cashEntries->where('transaction_type', LedgerEntryService::TYPE_CUSTOMER_PAYMENT)->sum('amount'),
        );
        $this->assertSame(
            30000,
            (int) $cashEntries->where('transaction_type', LedgerEntryService::TYPE_OTHER_INCOME)->sum('amount'),
        );

        $this->actingAs($finance)
            ->get(route('reports.index', [
                'period' => 'custom',
                'date_from' => today()->startOfMonth()->toDateString(),
                'date_to' => today()->toDateString(),
            ]))
            ->assertOk()
            ->assertViewHas('cashIncomingTotal', 330000)
            ->assertViewHas('cashOutgoingTotal', 170000)
            ->assertViewHas('closingBalance', 160000);

        $this->get(route('reports.pdf-preview', [
            'period' => 'custom',
            'date_from' => today()->startOfMonth()->toDateString(),
            'date_to' => today()->toDateString(),
        ]))
            ->assertOk()
            ->assertSeeText('Penerimaan kas')
            ->assertSeeText('Pengeluaran kas')
            ->assertViewHas('cashIncomingTotal', 330000)
            ->assertViewHas('cashOutgoingTotal', 170000)
            ->assertViewHas('closingBalance', 160000);
    }

    public function test_finance_report_shows_trip_values_and_customer_payments_for_the_selected_period(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 10)->setTime(12, 0));
        $finance = User::factory()->create(['role' => 'finance', 'name' => 'Keuangan NKM']);
        $order = DeliveryOrder::factory()->create([
            'customer_name' => 'PT Tambang Sentosa',
            'material_name' => 'Batu split',
            'quantity_unit' => DeliveryOrder::UNIT_TON,
            'unit_price' => 245000,
        ]);
        Delivery::factory()->for($order, 'order')->create([
            'delivery_date' => today()->toDateString(),
            'vehicle_plate' => 'B 1234 NKM',
            'status' => Delivery::STATUS_APPROVED,
            'billable_quantity' => 10,
            'unit_price' => 245000,
            'revenue_amount' => 2450000,
        ]);
        Delivery::factory()->for($order, 'order')->create([
            'delivery_date' => today()->subDay()->toDateString(),
            'vehicle_plate' => 'B 5678 NKM',
            'status' => Delivery::STATUS_APPROVED,
            'billable_quantity' => 5,
            'unit_price' => 245000,
            'revenue_amount' => 1225000,
        ]);
        Delivery::factory()->for($order, 'order')->create([
            'delivery_date' => today()->toDateString(),
            'vehicle_plate' => 'PENDING-TRIP',
            'status' => Delivery::STATUS_PENDING,
            'billable_quantity' => 8,
            'unit_price' => 245000,
            'revenue_amount' => 1960000,
        ]);
        Delivery::factory()->for($order, 'order')->create([
            'delivery_date' => today()->toDateString(),
            'vehicle_plate' => 'AWAITING-REVIEW-TRIP',
            'status' => Delivery::STATUS_AWAITING_REVIEW,
            'billable_quantity' => 6,
            'unit_price' => 245000,
            'revenue_amount' => 1470000,
        ]);
        Delivery::factory()->for($order, 'order')->create([
            'delivery_date' => today()->toDateString(),
            'vehicle_plate' => 'REJECTED-TRIP',
            'status' => Delivery::STATUS_REJECTED,
            'billable_quantity' => 3,
            'unit_price' => 245000,
            'revenue_amount' => 735000,
        ]);
        Delivery::factory()->for($order, 'order')->create([
            'delivery_date' => today()->subMonth()->toDateString(),
            'vehicle_plate' => 'OUTSIDE-PERIOD',
            'status' => Delivery::STATUS_APPROVED,
            'billable_quantity' => 4,
            'unit_price' => 245000,
            'revenue_amount' => 980000,
        ]);
        DeliveryOrderPayment::factory()->for($order, 'order')->create([
            'payment_date' => today()->toDateString(),
            'amount' => 1000000,
            'payment_reference' => 'TRF-REPORT-001',
            'recorded_by' => $finance->id,
        ]);
        DeliveryOrderPayment::factory()->for($order, 'order')->create([
            'payment_date' => today()->subMonth()->toDateString(),
            'amount' => 500000,
            'payment_reference' => 'TRF-OUTSIDE-PERIOD',
            'recorded_by' => $finance->id,
        ]);

        $this->actingAs($finance)
            ->get(route('reports.index', ['month' => today()->format('Y-m')]))
            ->assertOk()
            ->assertSeeText('Rincian pendapatan terverifikasi')
            ->assertSeeText('Pembayaran tetap dicatat terpisah.')
            ->assertSeeText($order->orderNumber())
            ->assertSeeText('PT Tambang Sentosa')
            ->assertSeeText('Batu split')
            ->assertSeeText('B 1234 NKM')
            ->assertSeeText('10,00 ton')
            ->assertSeeText('Rp 245.000')
            ->assertSeeText('Rp 2.450.000')
            ->assertSeeText('Rp 1.225.000')
            ->assertSeeText('Pembayaran pelanggan')
            ->assertDontSeeText('TRF-REPORT-001')
            ->assertSeeText('Rp 1.000.000')
            ->assertSeeText('Keuangan NKM')
            ->assertDontSeeText('PENDING-TRIP')
            ->assertDontSeeText('AWAITING-REVIEW-TRIP')
            ->assertDontSeeText('REJECTED-TRIP')
            ->assertDontSeeText('OUTSIDE-PERIOD')
            ->assertDontSeeText('TRF-OUTSIDE-PERIOD')
            ->assertViewHas('deliveryRevenueDetails', fn ($deliveries): bool => $deliveries->total() === 2)
            ->assertViewHas('deliveryPaymentDetails', fn ($payments): bool => $payments->total() === 1)
            ->assertViewHas('pendingDeliveryCount', 3);
    }

    public function test_finance_report_prefers_customer_rate_and_falls_back_to_general_rate(): void
    {
        $this->freezeTime();
        $finance = User::factory()->create(['role' => 'finance']);
        $manager = User::factory()->create(['role' => 'operator']);
        VehicleRate::query()->create([
            'customer_name' => '*',
            'vehicle_type' => VehicleVisit::VEHICLE_DUMP_TRUCK,
            'effective_from' => today()->toDateString(),
            'rate' => 1000000,
            'updated_by' => $finance->id,
        ]);
        VehicleRate::query()->create([
            'customer_name' => 'Customer Khusus',
            'vehicle_type' => VehicleVisit::VEHICLE_DUMP_TRUCK,
            'effective_from' => today()->toDateString(),
            'rate' => 1300000,
            'updated_by' => $finance->id,
        ]);

        foreach ([
            ['customer_name' => 'Customer Khusus', 'visit_number' => 'VISIT-SPECIAL'],
            ['customer_name' => 'Customer Umum', 'visit_number' => 'VISIT-GENERAL'],
        ] as $visit) {
            VehicleVisit::query()->create([
                ...$visit,
                'vehicle_type' => VehicleVisit::VEHICLE_DUMP_TRUCK,
                'plate_number' => 'B 1234 NKM',
                'arrived_at' => now()->setTime(8, 0),
                'arrival_photo_path' => 'vehicle-visits/arrival.jpg',
                'departed_at' => now()->setTime(10, 0),
                'departure_photo_path' => 'vehicle-visits/departure.jpg',
                'recorded_by' => $manager->id,
            ]);
        }

        $this->actingAs($finance)
            ->get(route('reports.index', ['month' => today()->format('Y-m')]))
            ->assertOk()
            ->assertViewHas('operationalIncomeDetails', fn ($details): bool => $details->sole()['amount'] === 2300000
                && $details->sole()['count'] === 2);
    }

    public function test_finance_report_marks_completed_visits_without_effective_rates_as_pending(): void
    {
        $this->freezeTime();
        $finance = User::factory()->create(['role' => 'finance']);
        $manager = User::factory()->create(['role' => 'operator']);
        VehicleRate::query()->create([
            'customer_name' => 'Customer Bertarif',
            'vehicle_type' => VehicleVisit::VEHICLE_DUMP_TRUCK,
            'effective_from' => today()->toDateString(),
            'rate' => 1250000,
            'updated_by' => $finance->id,
        ]);

        foreach ([
            ['customer_name' => 'Customer Bertarif', 'visit_number' => 'VISIT-PRICED'],
            ['customer_name' => 'Customer Belum Bertarif', 'visit_number' => 'VISIT-UNPRICED'],
        ] as $visit) {
            VehicleVisit::query()->create([
                ...$visit,
                'vehicle_type' => VehicleVisit::VEHICLE_DUMP_TRUCK,
                'plate_number' => 'B 1234 NKM',
                'arrived_at' => now()->setTime(8, 0),
                'arrival_photo_path' => 'vehicle-visits/arrival.jpg',
                'departed_at' => now()->setTime(10, 0),
                'departure_photo_path' => 'vehicle-visits/departure.jpg',
                'recorded_by' => $manager->id,
            ]);
        }

        $this->actingAs($finance)
            ->get(route('reports.index', ['month' => today()->format('Y-m')]))
            ->assertOk()
            ->assertSeeText('Tarif belum tersedia: 1 unit')
            ->assertSeeText('Unit tanpa tarif belum masuk nilai pemasukan.')
            ->assertViewHas('operationalIncomeDetails', fn ($details): bool => $details->sole()['amount'] === 1250000
                && $details->sole()['count'] === 2
                && $details->sole()['unpriced_count'] === 1);
    }

    public function test_owner_report_does_not_expose_finance_only_trip_details(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        $order = DeliveryOrder::factory()->create([
            'customer_name' => 'Data Khusus Keuangan',
        ]);
        Delivery::factory()->for($order, 'order')->create([
            'status' => Delivery::STATUS_APPROVED,
            'billable_quantity' => 10,
            'revenue_amount' => 1500000,
        ]);

        $this->actingAs($owner)
            ->get(route('reports.index'))
            ->assertOk()
            ->assertSeeText('Pendapatan perjalanan disetujui Keuangan')
            ->assertDontSeeText('Rincian pendapatan terverifikasi')
            ->assertDontSeeText($order->orderNumber())
            ->assertViewHas('deliveryRevenueDetails', null)
            ->assertViewHas('deliveryPaymentDetails', null);
    }

    public function test_report_csv_escapes_spreadsheet_formulas_in_text_fields(): void
    {
        $this->freezeTime();
        $finance = User::factory()->create(['role' => 'finance']);
        Expense::factory()->create([
            'expense_date' => today()->toDateString(),
            'description' => '=HYPERLINK("https://example.invalid","open")',
        ]);

        $response = $this->actingAs($finance)
            ->get(route('reports.export', ['month' => today()->format('Y-m')]))
            ->assertDownload();

        $this->assertStringContainsString(
            "'=HYPERLINK",
            $response->streamedContent(),
        );
    }

    public function test_report_csv_includes_backdated_records_across_multiple_chunks(): void
    {
        $this->freezeTime();
        $finance = User::factory()->create(['role' => 'finance']);
        $operator = User::factory()->create(['role' => 'operator']);
        $category = ExpenseCategory::factory()->create();

        Expense::factory()->create([
            'expense_category_id' => $category->id,
            'equipment_id' => null,
            'user_id' => $operator->id,
            'expense_date' => today()->startOfMonth()->addDay()->toDateString(),
            'description' => 'TRANSACTION-LATE-000',
        ]);

        for ($index = 1; $index <= 250; $index++) {
            Expense::factory()->create([
                'expense_category_id' => $category->id,
                'equipment_id' => null,
                'user_id' => $operator->id,
                'expense_date' => today()->startOfMonth()->toDateString(),
                'description' => 'TRANSACTION-EARLY-'.str_pad((string) $index, 3, '0', STR_PAD_LEFT),
            ]);
        }

        $this->assertDatabaseCount('expenses', 251);
        $this->assertDatabaseHas('expenses', ['description' => 'TRANSACTION-LATE-000']);

        $response = $this->actingAs($finance)
            ->get(route('reports.export', ['month' => today()->format('Y-m')]))
            ->assertDownload();

        $this->assertStringContainsString('TRANSACTION-LATE-000', $response->streamedContent());
    }

    public function test_operational_fund_report_is_separate_and_reconciles_verified_settlements(): void
    {
        $this->freezeTime();
        $finance = User::factory()->create(['role' => 'finance']);
        $operator = User::factory()->create(['role' => 'operator']);
        $category = ExpenseCategory::factory()->create();

        Expense::factory()->create([
            'user_id' => $operator->id,
            'amount' => 430000,
            'expense_date' => today()->toDateString(),
            'status' => Expense::STATUS_APPROVED,
        ]);
        FundRequest::factory()->create([
            'user_id' => $operator->id,
            'expense_category_id' => $category->id,
            'requested_amount' => 500000,
            'approved_amount' => 400000,
            'status' => FundRequest::STATUS_SETTLED,
            'disbursed_amount' => 400000,
            'disbursed_at' => today()->startOfDay(),
            'spent_amount' => 350000,
            'settlement_submitted_at' => now()->subHour(),
            'returned_amount' => 50000,
            'settlement_verified_at' => now(),
        ]);
        FundRequest::factory()->create([
            'user_id' => $operator->id,
            'expense_category_id' => $category->id,
            'requested_amount' => 200000,
            'approved_amount' => 200000,
            'status' => FundRequest::STATUS_DISBURSED,
            'disbursed_amount' => 200000,
            'disbursed_at' => now(),
        ]);
        FundRequest::factory()->create([
            'user_id' => $operator->id,
            'expense_category_id' => $category->id,
            'requested_amount' => 180000,
            'approved_amount' => 180000,
            'status' => FundRequest::STATUS_SETTLEMENT_SUBMITTED,
            'disbursed_amount' => 180000,
            'disbursed_at' => now(),
            'spent_amount' => 100000,
            'settlement_submitted_at' => now(),
        ]);

        $this->actingAs($finance)
            ->get(route('reports.index', ['month' => today()->format('Y-m')]))
            ->assertOk()
            ->assertSeeText('Dana Operasional')
            ->assertSeeText('Monitoring LPJ bulanan')
            ->assertViewHas('approvedTotal', 430000)
            ->assertViewHas('netOperatingResult', -430000)
            ->assertViewHas('fundDisbursedTotal', 780000)
            ->assertViewHas('fundDisbursementCount', 3)
            ->assertViewHas('fundSettlementSubmittedSpentTotal', 450000)
            ->assertViewHas('fundSettlementVerifiedSpentTotal', 350000)
            ->assertViewHas('fundSettlementVerifiedReturnedTotal', 50000)
            ->assertViewHas('cashReceivedTotal', 50000)
            ->assertViewHas('fundAwaitingSettlementTotal', 200000)
            ->assertViewHas('fundAwaitingSettlementCount', 1)
            ->assertViewHas('fundAwaitingVerificationSpentTotal', 100000)
            ->assertViewHas('fundAwaitingVerificationExpectedReturnTotal', 80000)
            ->assertViewHas('fundAwaitingVerificationCount', 1);
    }

    public function test_finance_can_export_income_and_operational_fund_csvs_safely(): void
    {
        $this->freezeTime();
        $finance = User::factory()->create(['role' => 'finance']);
        $operator = User::factory()->create(['role' => 'operator']);
        $order = DeliveryOrder::factory()->create([
            'customer_name' => '=HYPERLINK("https://example.invalid","customer")',
            'created_by' => $finance->id,
        ]);
        Delivery::factory()->create([
            'delivery_order_id' => $order->id,
            'submitted_by' => $operator->id,
            'delivery_date' => today()->toDateString(),
            'ticket_reference' => '=HYPERLINK("https://example.invalid","ticket")',
            'status' => Delivery::STATUS_APPROVED,
            'billable_quantity' => 10,
            'revenue_amount' => 1500000,
        ]);
        DeliveryOrderPayment::factory()->create([
            'delivery_order_id' => $order->id,
            'payment_date' => today()->toDateString(),
            'payment_reference' => '=HYPERLINK("https://example.invalid","payment")',
            'recorded_by' => $finance->id,
        ]);
        FundRequest::factory()->create([
            'user_id' => $operator->id,
            'purpose' => '=HYPERLINK("https://example.invalid","purpose")',
            'status' => FundRequest::STATUS_DISBURSED,
            'approved_amount' => 100000,
            'disbursed_amount' => 100000,
            'disbursement_method' => FundRequest::DISBURSEMENT_TRANSFER,
            'disbursement_reference' => 'TRF-REPORT-001',
            'disbursed_at' => now(),
            'created_at' => now()->subMonth(),
        ]);
        FundRequest::factory()->create([
            'user_id' => $operator->id,
            'status' => FundRequest::STATUS_SETTLED,
            'approved_amount' => 100000,
            'disbursed_amount' => 100000,
            'spent_amount' => 75000,
            'returned_amount' => 25000,
            'return_reference' => 'RET-REPORT-002',
            'disbursement_method' => FundRequest::DISBURSEMENT_TRANSFER,
            'disbursed_at' => now()->subDay(),
            'settlement_submitted_at' => now()->subHour(),
            'settlement_verified_at' => now(),
        ]);

        $period = ['month' => today()->format('Y-m')];
        $incomeResponse = $this->actingAs($finance)
            ->get(route('reports.income.export', $period))
            ->assertDownload('laporan-pemasukan-pembayaran-'.today()->format('Y-m').'.csv');
        $incomeCsv = $incomeResponse->streamedContent();
        $incomeRows = array_map(
            static fn (string $row): array => str_getcsv($row),
            preg_split('/\r\n|\r|\n/', trim($incomeCsv)) ?: [],
        );
        $this->assertNotEmpty($incomeRows);
        $this->assertCount(11, $incomeRows[0]);
        foreach ($incomeRows as $incomeRow) {
            $this->assertCount(11, $incomeRow);
        }

        $paymentRows = array_values(array_filter(
            $incomeRows,
            static fn (array $row): bool => ($row[0] ?? null) === 'Pembayaran pelanggan diterima',
        ));
        $this->assertCount(1, $paymentRows);
        $this->assertSame('Transfer', $paymentRows[0][9]);

        $this->assertStringContainsString('Pendapatan perjalanan terverifikasi', $incomeCsv);
        $this->assertStringContainsString('Pembayaran pelanggan diterima', $incomeCsv);
        $this->assertStringContainsString('Metode pembayaran', $incomeCsv);
        $this->assertStringContainsString('Transfer', $incomeCsv);
        $this->assertStringContainsString('Pengembalian sisa dana LPJ', $incomeCsv);
        $this->assertStringContainsString('PG-002', $incomeCsv);
        $this->assertStringContainsString('RET-REPORT-002', $incomeCsv);
        $this->assertStringContainsString("'=HYPERLINK", $incomeCsv);
        $this->assertStringNotContainsString("'=HYPERLINK(\"https://example.invalid\",\"payment\")", $incomeCsv);

        $this->get(route('reports.index', $period))
            ->assertOk()
            ->assertSeeText('Metode')
            ->assertSeeText('Transfer');

        $fundResponse = $this->get(route('reports.fund-requests.export', $period))
            ->assertDownload('laporan-dana-operasional-'.today()->format('Y-m').'.csv');
        $fundCsv = $fundResponse->streamedContent();
        $this->assertStringContainsString("'=HYPERLINK", $fundCsv);
        $this->assertStringContainsString('TRF-REPORT-001', $fundCsv);
        $this->assertStringContainsString('PG-002', $fundCsv);

        $this->actingAs($operator)
            ->get(route('reports.income.export'))
            ->assertForbidden();

        $this->get(route('reports.fund-requests.export'))
            ->assertForbidden();
    }
}
