<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\CustomerInvoice;
use App\Models\Delivery;
use App\Models\DeliveryOrder;
use App\Models\DeliveryOrderPayment;
use App\Models\Expense;
use App\Models\User;
use App\Models\WorkLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DeliveryOrderWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_operator_cannot_open_legacy_order_or_delivery_workflows(): void
    {
        $finance = User::factory()->create(['role' => 'finance']);
        $operator = User::factory()->create(['role' => 'operator']);

        $this->actingAs($operator)
            ->get(route('delivery-orders.index'))
            ->assertForbidden();
        $this->get(route('delivery-orders.create'))->assertForbidden();
        $this->get(route('deliveries.create'))->assertForbidden();
        $order = DeliveryOrder::factory()->create();
        $this->get(route('deliveries.index'))->assertForbidden();
        $this->post(route('deliveries.store'), [
            'delivery_order_id' => $order->id,
            'driver_name' => 'Operator',
        ])->assertForbidden();
        $this->get(route('vehicles.index'))->assertForbidden();

        $this->actingAs($finance)
            ->get(route('delivery-orders.index'))
            ->assertOk();
    }

    public function test_delivery_order_create_and_detail_guide_users_through_the_flow(): void
    {
        $manager = User::factory()->create(['role' => 'finance']);
        $order = DeliveryOrder::factory()->create([
            'customer_name' => 'PT Contoh Alur',
            'deposit_percentage' => 0,
        ]);

        $this->actingAs($manager)
            ->get(route('delivery-orders.create'))
            ->assertOk()
            ->assertSeeText('Cara membuat pesanan pelanggan')
            ->assertSeeText('Shortcut pesanan');

        $this->get(route('delivery-orders.show', $order))
            ->assertOk()
            ->assertSeeText('Cara membaca rincian pesanan')
            ->assertSeeText('Shortcut pesanan')
            ->assertSeeText('Daftar pesanan');
    }

    public function test_finance_can_update_an_unstarted_order_and_receives_a_history_notification(): void
    {
        $manager = User::factory()->create(['role' => 'finance']);
        $finance = User::factory()->create(['role' => 'finance']);
        $order = DeliveryOrder::factory()->create([
            'customer_name' => 'Pelanggan Lama',
            'material_name' => 'Pasir',
            'unit_price' => 150000,
            'created_by' => $manager->id,
        ]);

        $this->actingAs($manager)
            ->get(route('delivery-orders.edit', $order))
            ->assertOk()
            ->assertSee('value="Pelanggan Lama"', false)
            ->assertSee('value="150000"', false)
            ->assertSee('Simpan perubahan pesanan');

        $this->put(route('delivery-orders.update', $order), [
            'customer_name' => 'Pelanggan Baru',
            'material_name' => 'Pasir urug',
            'destination' => 'Proyek Selatan',
            'order_date' => '2026-02-10',
            'ordered_quantity' => 125.5,
            'quantity_unit' => DeliveryOrder::UNIT_CUBIC_METER,
            'unit_price' => 180000,
            'deposit_percentage' => 20,
            'revenue_trigger' => DeliveryOrder::BILLING_LOADED_DISPATCH,
        ])->assertRedirect(route('delivery-orders.show', $order));

        $this->assertDatabaseHas('delivery_orders', [
            'id' => $order->id,
            'customer_name' => 'Pelanggan Baru',
            'unit_price' => 180000,
            'created_by' => $manager->id,
        ]);

        $auditLog = AuditLog::query()->where('event', 'delivery_order.updated')->sole();
        $this->assertSame(
            ['old' => 'Pelanggan Lama', 'new' => 'Pelanggan Baru'],
            $auditLog->changes['customer_name'],
        );
        $this->assertSame(
            ['old' => 150000, 'new' => 180000],
            $auditLog->changes['unit_price'],
        );

        $notification = $finance->notifications()->sole();
        $this->assertSame('audit_activity', $notification->data['subject']);
        $this->assertSame($auditLog->id, $notification->data['subject_id']);
        $this->assertSame('Pesanan muatan pasir diperbarui', $notification->data['title']);

        $this->actingAs($finance)
            ->post(route('notifications.open', $notification->id))
            ->assertRedirect(route('audit-logs.index', ['category' => 'finance']).'#audit-log-'.$auditLog->id);

        $this->get(route('audit-logs.index', ['category' => 'finance']))
            ->assertOk()
            ->assertSee('Pelanggan Lama')
            ->assertSee('Pelanggan Baru');
    }

    public function test_finance_can_delete_an_unstarted_order_and_keeps_its_audit_record(): void
    {
        $manager = User::factory()->create(['role' => 'finance']);
        $finance = User::factory()->create(['role' => 'finance']);
        $order = DeliveryOrder::factory()->create([
            'customer_name' => 'Pesanan untuk dihapus',
            'created_by' => $manager->id,
        ]);

        $this->actingAs($manager)
            ->delete(route('delivery-orders.destroy', $order))
            ->assertRedirect(route('delivery-orders.index'));

        $this->assertModelMissing($order);
        $auditLog = AuditLog::query()->where('event', 'delivery_order.deleted')->sole();
        $this->assertSame(
            ['old' => 'Pesanan untuk dihapus', 'new' => null],
            $auditLog->changes['customer_name'],
        );
        $this->assertSame($manager->id, $auditLog->actor_id);
        $this->assertSame($auditLog->id, $finance->notifications()->sole()->data['subject_id']);
    }

    #[DataProvider('linkedOrderActivityTypes')]
    public function test_finance_cannot_update_an_order_with_linked_activity(string $activityType): void
    {
        $manager = User::factory()->create(['role' => 'finance']);
        $order = DeliveryOrder::factory()->create([
            'customer_name' => 'Pesanan terkunci',
            'created_by' => $manager->id,
        ]);
        $this->createLinkedOrderActivity($order, $activityType);

        $this->actingAs($manager)
            ->from(route('delivery-orders.show', $order))
            ->put(route('delivery-orders.update', $order), $this->validOrderPayload([
                'customer_name' => 'Perubahan tidak boleh disimpan',
            ]))
            ->assertRedirectBackWithErrors(['order'])
            ->assertSessionHasErrors([
                'order' => 'Pesanan tidak dapat diubah atau dihapus setelah memiliki perjalanan, pembayaran, atau invoice.',
            ]);

        $this->assertSame('Pesanan terkunci', $order->fresh()->customer_name);
        $this->assertDatabaseCount('audit_logs', 0);
        $this->assertDatabaseCount('notifications', 0);
    }

    #[DataProvider('linkedOrderActivityTypes')]
    public function test_finance_cannot_delete_an_order_with_linked_activity(string $activityType): void
    {
        $manager = User::factory()->create(['role' => 'finance']);
        $order = DeliveryOrder::factory()->create(['created_by' => $manager->id]);
        $this->createLinkedOrderActivity($order, $activityType);

        $this->actingAs($manager)
            ->from(route('delivery-orders.show', $order))
            ->delete(route('delivery-orders.destroy', $order))
            ->assertRedirectBackWithErrors(['order']);

        $this->assertModelExists($order->fresh());
        $this->assertDatabaseCount('audit_logs', 0);
        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_finance_can_edit_and_delete_an_unstarted_delivery_order(): void
    {
        $finance = User::factory()->create(['role' => 'finance']);
        $order = DeliveryOrder::factory()->create();

        $this->actingAs($finance)
            ->get(route('delivery-orders.edit', $order))
            ->assertOk();

        $this->put(route('delivery-orders.update', $order), $this->validOrderPayload())
            ->assertRedirect(route('delivery-orders.show', $order));

        $this->delete(route('delivery-orders.destroy', $order))
            ->assertRedirect(route('delivery-orders.index'));

        $this->assertModelMissing($order);
        $this->assertDatabaseHas('audit_logs', ['event' => 'delivery_order.deleted']);
    }

    public static function linkedOrderActivityTypes(): array
    {
        return [
            'delivery' => ['delivery'],
            'payment' => ['payment'],
            'invoice' => ['invoice'],
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function validOrderPayload(array $overrides = []): array
    {
        return [
            'customer_name' => 'Pelanggan Baru',
            'material_name' => 'Pasir',
            'destination' => 'Proyek Utara',
            'order_date' => today()->toDateString(),
            'ordered_quantity' => 80,
            'quantity_unit' => DeliveryOrder::UNIT_TON,
            'unit_price' => 175000,
            'deposit_percentage' => 20,
            'revenue_trigger' => DeliveryOrder::BILLING_ACCEPTED_UNLOAD,
            ...$overrides,
        ];
    }

    private function createLinkedOrderActivity(DeliveryOrder $order, string $activityType): void
    {
        match ($activityType) {
            'delivery' => Delivery::factory()->for($order, 'order')->create(),
            'payment' => DeliveryOrderPayment::factory()->for($order, 'order')->create(),
            'invoice' => CustomerInvoice::factory()->for($order, 'order')->create(),
            default => throw new \InvalidArgumentException('Unsupported delivery order activity.'),
        };
    }

    public function test_finance_receivable_index_guides_and_filters_orders_by_status(): void
    {
        $finance = User::factory()->create(['role' => 'finance']);
        $depositPending = DeliveryOrder::factory()->create([
            'customer_name' => 'PT DP Belum',
            'ordered_quantity' => 10,
            'unit_price' => 100000,
            'deposit_percentage' => 50,
        ]);
        $outstanding = DeliveryOrder::factory()->create([
            'customer_name' => 'PT Belum Lunas',
            'ordered_quantity' => 10,
            'unit_price' => 100000,
            'deposit_percentage' => 0,
        ]);
        Delivery::factory()->for($outstanding, 'order')->create([
            'status' => Delivery::STATUS_APPROVED,
            'billable_quantity' => 10,
            'revenue_amount' => 1000000,
        ]);
        DeliveryOrderPayment::factory()->for($outstanding, 'order')->create([
            'amount' => 500000,
            'payment_method' => DeliveryOrderPayment::METHOD_TRANSFER,
        ]);
        $completed = DeliveryOrder::factory()->create([
            'customer_name' => 'PT Jumlah Terpenuhi',
            'ordered_quantity' => 10,
        ]);
        Delivery::factory()->for($completed, 'order')->create([
            'status' => Delivery::STATUS_APPROVED,
            'billable_quantity' => 10,
            'revenue_amount' => 1500000,
        ]);

        $this->actingAs($finance)
            ->get(route('delivery-orders.index'))
            ->assertOk()
            ->assertSeeText('Cara memakai Piutang Customer')
            ->assertSeeText('Shortcut piutang')
            ->assertViewHas('statusCounts', [
                'all' => 3,
                'deposit_pending' => 1,
                'outstanding' => 2,
                'completed' => 2,
            ]);

        $this->get(route('delivery-orders.index', ['status' => 'outstanding']))
            ->assertOk()
            ->assertViewHas('orders', fn ($orders): bool => $orders->total() === 2
                && $orders->getCollection()->contains(fn ($order): bool => $order->id === $outstanding->id));

        $this->get(route('delivery-orders.index', ['status' => 'invalid']))
            ->assertSessionHasErrors('status');

        $this->assertModelExists($depositPending);
    }

    public function test_order_requires_an_explicit_deposit_percentage_between_zero_and_one_hundred(): void
    {
        $manager = User::factory()->create(['role' => 'finance']);

        $this->actingAs($manager)
            ->post(route('delivery-orders.store'), [
                'customer_name' => 'Pelanggan Baru',
                'material_name' => 'Pasir beton',
                'order_date' => today()->toDateString(),
                'ordered_quantity' => 10,
                'quantity_unit' => DeliveryOrder::UNIT_TON,
                'unit_price' => 150000,
                'deposit_percentage' => 101,
                'revenue_trigger' => DeliveryOrder::BILLING_ACCEPTED_UNLOAD,
            ])
            ->assertRedirectBackWithErrors(['deposit_percentage']);

        $this->assertDatabaseCount('delivery_orders', 0);
    }

    public function test_finance_can_view_trip_price_breakdown_on_delivery_evidence_page(): void
    {
        $this->freezeTime();
        $manager = User::factory()->create(['role' => 'operator']);
        $finance = User::factory()->create(['role' => 'finance']);
        $order = DeliveryOrder::factory()->create([
            'customer_name' => 'PT Tambang Sentosa',
            'material_name' => 'Batu split',
            'quantity_unit' => DeliveryOrder::UNIT_TON,
        ]);
        $delivery = Delivery::factory()->for($order, 'order')->create([
            'submitted_by' => $manager->id,
            'status' => Delivery::STATUS_APPROVED,
            'vehicle_plate' => 'B 1234 NKM',
            'billable_quantity' => 12.5,
            'unit_price' => 200000,
            'revenue_amount' => 2500000,
        ]);
        DeliveryOrderPayment::factory()->for($order, 'order')->create([
            'amount' => 1000000,
            'payment_reference' => 'TRF-PAGE-001',
        ]);

        $this->actingAs($finance)
            ->get(route('deliveries.show', $delivery))
            ->assertOk()
            ->assertSeeText('Rincian pendapatan perjalanan')
            ->assertSeeText($order->orderNumber())
            ->assertSeeText('PT Tambang Sentosa')
            ->assertSeeText('Batu split')
            ->assertSeeText('B 1234 NKM')
            ->assertSeeText('12,50 ton')
            ->assertSeeText('Rp 200.000 / ton')
            ->assertSeeText('Rp 2.500.000')
            ->assertSeeText('Pembayaran pelanggan dicatat terpisah.')
            ->assertSeeText('Mode lihat saja')
            ->assertDontSeeText('TRF-PAGE-001');
    }

    public function test_finance_sees_order_rate_but_not_final_trip_value_before_approval(): void
    {
        $manager = User::factory()->create(['role' => 'operator']);
        $finance = User::factory()->create(['role' => 'finance']);
        $order = DeliveryOrder::factory()->create();
        $delivery = Delivery::factory()->for($order, 'order')->create([
            'submitted_by' => $manager->id,
            'status' => Delivery::STATUS_PENDING,
            'billable_quantity' => 12.5,
            'unit_price' => 200000,
            'revenue_amount' => 0,
        ]);

        $this->actingAs($finance)
            ->get(route('deliveries.show', $delivery))
            ->assertOk()
            ->assertSeeText('Tarif mengikuti pesanan.')
            ->assertSeeText('Rp 200.000 / ton')
            ->assertSeeText('Nilai perjalanan')
            ->assertSeeText('Belum final')
            ->assertDontSeeText('12,50 ton');
    }

    public function test_only_finance_can_record_customer_payments_and_view_their_evidence(): void
    {
        $this->freezeTime();
        Storage::fake('local');
        $finance = User::factory()->create(['role' => 'finance']);
        $manager = User::factory()->create(['role' => 'operator']);
        $owner = User::factory()->create(['role' => 'owner']);
        $order = DeliveryOrder::factory()->create();
        Delivery::factory()->for($order, 'order')->create([
            'status' => Delivery::STATUS_APPROVED,
            'billable_quantity' => 10,
            'revenue_amount' => 1500000,
        ]);
        $payment = [
            'payment_date' => today()->toDateString(),
            'amount' => 1500001,
            'payment_method' => DeliveryOrderPayment::METHOD_CASH,
        ];

        $this->actingAs($manager)
            ->get(route('delivery-orders.show', $order))
            ->assertForbidden();

        $this->actingAs($finance)
            ->get(route('delivery-orders.show', $order))
            ->assertOk()
            ->assertSee('name="amount"', false)
            ->assertSee('name="payment_method"', false);

        $this->actingAs($manager)
            ->post(route('delivery-order-payments.store', $order), [
                ...$payment,
                'payment_evidence' => UploadedFile::fake()->image('manager-payment.png'),
            ])
            ->assertForbidden();

        $this->actingAs($finance)
            ->from(route('delivery-orders.show', $order))
            ->post(route('delivery-order-payments.store', $order), [
                ...$payment,
                'payment_evidence' => UploadedFile::fake()->image('too-much.png'),
            ])
            ->assertSessionHasErrors('amount');

        $this->assertDatabaseCount('delivery_order_payments', 0);

        $this->actingAs($finance)
            ->from(route('delivery-orders.show', $order))
            ->post(route('delivery-order-payments.store', $order), [
                ...$payment,
                'amount' => 1500000,
            ])->assertSessionHasErrors('payment_evidence');

        $this->post(route('delivery-order-payments.store', $order), [
            ...$payment,
            'amount' => 1500000,
            'payment_evidence' => UploadedFile::fake()->image('customer-payment.png'),
        ])->assertRedirect(route('delivery-orders.show', $order));

        $paymentRecord = DeliveryOrderPayment::query()->sole();
        $this->assertDatabaseHas('delivery_order_payments', [
            'delivery_order_id' => $order->id,
            'amount' => 1500000,
            'payment_method' => DeliveryOrderPayment::METHOD_CASH,
            'payment_reference' => null,
            'recorded_by' => $finance->id,
        ]);
        $this->assertTrue(Storage::disk('local')->exists($paymentRecord->payment_evidence_path));
        $this->actingAs($manager)
            ->get(route('delivery-order-payments.evidence', $paymentRecord))
            ->assertForbidden();
        $this->actingAs($owner)
            ->get(route('delivery-order-payments.evidence', $paymentRecord))
            ->assertForbidden();
        $this->actingAs($finance)
            ->get(route('delivery-order-payments.evidence', $paymentRecord))
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_finance_must_choose_a_supported_payment_method(): void
    {
        Storage::fake('local');
        $finance = User::factory()->create(['role' => 'finance']);
        $order = DeliveryOrder::factory()->create();
        $payload = [
            'payment_date' => today()->toDateString(),
            'amount' => 1000,
            'payment_evidence' => UploadedFile::fake()->image('payment.png'),
        ];

        $this->actingAs($finance)
            ->from(route('delivery-orders.show', $order))
            ->post(route('delivery-order-payments.store', $order), $payload)
            ->assertSessionHasErrors([
                'payment_method' => 'Pilih metode pembayaran.',
            ]);

        $this->post(route('delivery-order-payments.store', $order), [
            ...$payload,
            'payment_method' => 'cheque',
        ])->assertSessionHasErrors([
            'payment_method' => 'Metode pembayaran harus Transfer atau Tunai.',
        ]);

        $this->assertDatabaseCount('delivery_order_payments', 0);
    }

    public function test_legacy_customer_payments_without_a_method_are_labeled_as_unrecorded(): void
    {
        $finance = User::factory()->create(['role' => 'finance']);
        $payment = DeliveryOrderPayment::factory()->create(['payment_method' => null]);

        $this->actingAs($finance)
            ->get(route('delivery-orders.show', $payment->order))
            ->assertOk()
            ->assertSeeText('Belum dicatat');
    }

    public function test_customer_payments_are_limited_to_agreed_deposit_and_approved_delivery_value(): void
    {
        $this->freezeTime();
        Storage::fake('local');
        $finance = User::factory()->create(['role' => 'finance']);
        $manager = User::factory()->create(['role' => 'operator']);
        $order = DeliveryOrder::factory()->create([
            'ordered_quantity' => 10,
            'unit_price' => 150000,
            'deposit_percentage' => 30,
        ]);

        $this->actingAs($finance)
            ->post(route('delivery-order-payments.store', $order), [
                'payment_date' => today()->toDateString(),
                'amount' => 450001,
                'payment_method' => DeliveryOrderPayment::METHOD_TRANSFER,
                'payment_evidence' => UploadedFile::fake()->image('over-deposit.png'),
            ])
            ->assertSessionHasErrors('amount');

        $this->actingAs($finance)
            ->post(route('delivery-order-payments.store', $order), [
                'payment_date' => today()->toDateString(),
                'amount' => 450000,
                'payment_method' => DeliveryOrderPayment::METHOD_TRANSFER,
                'payment_evidence' => UploadedFile::fake()->image('deposit.png'),
            ])->assertRedirect(route('delivery-orders.show', $order));

        $delivery = Delivery::factory()->for($order, 'order')->create([
            'status' => Delivery::STATUS_AWAITING_REVIEW,
            'billable_quantity' => 4,
            'revenue_amount' => 600000,
        ]);

        $this->post(route('delivery-order-payments.store', $order), [
            'payment_date' => today()->toDateString(),
            'amount' => 1,
            'payment_method' => DeliveryOrderPayment::METHOD_TRANSFER,
            'payment_evidence' => UploadedFile::fake()->image('before-approval.png'),
        ])->assertSessionHasErrors('amount');

        $delivery->update(['status' => Delivery::STATUS_APPROVED]);

        $this->post(route('delivery-order-payments.store', $order), [
            'payment_date' => today()->toDateString(),
            'amount' => 150001,
            'payment_method' => DeliveryOrderPayment::METHOD_TRANSFER,
            'payment_evidence' => UploadedFile::fake()->image('over-delivery.png'),
        ])->assertSessionHasErrors('amount');

        $this->post(route('delivery-order-payments.store', $order), [
            'payment_date' => today()->toDateString(),
            'amount' => 150000,
            'payment_method' => DeliveryOrderPayment::METHOD_TRANSFER,
            'payment_evidence' => UploadedFile::fake()->image('delivery-payment.png'),
        ])->assertRedirect(route('delivery-orders.show', $order));

        $this->assertDatabaseHas('delivery_order_payments', [
            'delivery_order_id' => $order->id,
            'amount' => 450000,
        ]);
        $this->assertDatabaseHas('delivery_order_payments', [
            'delivery_order_id' => $order->id,
            'amount' => 150000,
        ]);
        $this->assertSame(600000, (int) $order->payments()->sum('amount'));
    }

    public function test_director_dashboard_does_not_expose_companywide_operational_data(): void
    {
        $this->freezeTime();
        $director = User::factory()->create(['role' => 'owner']);
        $manager = User::factory()->create(['role' => 'operator']);
        $order = DeliveryOrder::factory()->create(['customer_name' => 'Pelanggan Dashboard']);
        Delivery::factory()->for($order, 'order')->create([
            'submitted_by' => $manager->id,
            'vehicle_plate' => 'B 5678 ABC',
            'delivery_date' => today()->toDateString(),
            'status' => Delivery::STATUS_APPROVED,
            'billable_quantity' => 6,
            'revenue_amount' => 900000,
        ]);
        Expense::factory()->create([
            'user_id' => $director->id,
            'expense_type' => Expense::TYPE_DIRECTOR_OPERATIONAL,
            'description' => 'Pengeluaran Direktur',
            'amount' => 125000,
            'expense_date' => today()->toDateString(),
            'status' => Expense::STATUS_APPROVED,
        ]);
        Expense::factory()->create([
            'user_id' => $manager->id,
            'amount' => 125000,
            'expense_date' => today()->toDateString(),
            'status' => Expense::STATUS_APPROVED,
        ]);
        WorkLog::factory()->create([
            'user_id' => $manager->id,
            'work_date' => today()->toDateString(),
        ]);
        DeliveryOrderPayment::factory()->for($order, 'order')->create([
            'payment_date' => today()->toDateString(),
            'amount' => 500000,
        ]);

        $this->actingAs($director)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSeeText('Pengeluaran Direktur')
            ->assertDontSeeText('Pelanggan Dashboard')
            ->assertDontSeeText('B 5678 ABC')
            ->assertSeeText('900.000')
            ->assertSeeText('500.000')
            ->assertDontSeeText('Unit aktif');

        $this->get(route('reports.index'))->assertOk();
    }

    public function test_weekly_report_excludes_revenue_expenses_and_payments_outside_the_selected_week(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 10)->setTime(12, 0));
        $finance = User::factory()->create(['role' => 'finance']);
        $order = DeliveryOrder::factory()->create(['customer_name' => 'Pelanggan Pekan Ini']);
        $outsideOrder = DeliveryOrder::factory()->create(['customer_name' => 'Pelanggan Luar Pekan']);
        Delivery::factory()->for($order, 'order')->create([
            'delivery_date' => '2026-12-10',
            'status' => Delivery::STATUS_APPROVED,
            'billable_quantity' => 2,
            'revenue_amount' => 300000,
        ]);
        Delivery::factory()->for($outsideOrder, 'order')->create([
            'delivery_date' => '2026-12-01',
            'status' => Delivery::STATUS_APPROVED,
            'billable_quantity' => 5,
            'revenue_amount' => 700000,
        ]);
        Expense::factory()->create([
            'amount' => 150000,
            'expense_date' => '2026-12-10',
            'status' => Expense::STATUS_APPROVED,
        ]);
        Expense::factory()->create([
            'amount' => 100000,
            'expense_date' => '2026-12-01',
            'status' => Expense::STATUS_APPROVED,
        ]);
        DeliveryOrderPayment::factory()->for($order, 'order')->create([
            'payment_date' => '2026-12-10',
            'amount' => 200000,
        ]);
        DeliveryOrderPayment::factory()->for($outsideOrder, 'order')->create([
            'payment_date' => '2026-12-01',
            'amount' => 500000,
        ]);

        $this->actingAs($finance)
            ->get(route('reports.index', [
                'period' => 'week',
                'week_start' => '2026-12-07',
            ]))
            ->assertOk()
            ->assertSeeText('300.000')
            ->assertSeeText('200.000')
            ->assertSeeText('150.000')
            ->assertViewHas('approvedRevenueTotal', 300000)
            ->assertViewHas('cashIncomingTotal', 200000)
            ->assertViewHas('approvedTotal', 150000)
            ->assertDontSeeText('Pelanggan Luar Pekan');
    }
}
