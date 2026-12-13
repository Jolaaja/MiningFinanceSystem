<?php

namespace Tests\Feature;

use App\Models\CustomerInvoice;
use App\Models\CustomerInvoicePaymentAllocation;
use App\Models\Delivery;
use App\Models\DeliveryOrder;
use App\Models\DeliveryOrderPayment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomerInvoiceWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_finance_invoice_index_guides_and_filters_by_payment_status(): void
    {
        $finance = User::factory()->create(['role' => 'finance']);
        $unpaidOrder = DeliveryOrder::factory()->create(['customer_name' => 'PT Belum Dibayar']);
        $unpaidDelivery = $this->completedDelivery($unpaidOrder, []);
        $unpaid = $this->createInvoiceForDelivery($unpaidOrder, $unpaidDelivery, $finance);
        $partialOrder = DeliveryOrder::factory()->create(['customer_name' => 'PT Sebagian']);
        $partialDelivery = $this->completedDelivery($partialOrder, []);
        $partial = $this->createInvoiceForDelivery($partialOrder, $partialDelivery, $finance);
        $paidOrder = DeliveryOrder::factory()->create(['customer_name' => 'PT Lunas']);
        $paidDelivery = $this->completedDelivery($paidOrder, []);
        $paid = $this->createInvoiceForDelivery($paidOrder, $paidDelivery, $finance);

        CustomerInvoicePaymentAllocation::factory()
            ->forInvoiceAndPayment($partial, DeliveryOrderPayment::factory()->for($partialOrder, 'order')->create())
            ->create(['amount' => 750000]);
        CustomerInvoicePaymentAllocation::factory()
            ->forInvoiceAndPayment($paid, DeliveryOrderPayment::factory()->for($paidOrder, 'order')->create())
            ->create(['amount' => 1500000]);

        $this->actingAs($finance)
            ->get(route('customer-invoices.index'))
            ->assertOk()
            ->assertSeeText('Cara memakai Pemasukan')
            ->assertSeeText('Shortcut invoice')
            ->assertSeeText('Belum dibayar')
            ->assertSeeText('Dibayar sebagian')
            ->assertSeeText('Lunas')
            ->assertViewHas('statusCounts', fn (array $counts): bool => $counts['all'] === 3
                && $counts['unpaid'] === 1
                && $counts['partial'] === 1
                && $counts['paid'] === 1);

        $this->get(route('customer-invoices.index', ['status' => 'partial']))
            ->assertOk()
            ->assertViewHas('invoices', fn ($invoices): bool => $invoices->total() === 1
                && $invoices->getCollection()->contains(fn ($invoice): bool => $invoice->id === $partial->id));

        $this->get(route('customer-invoices.index', ['q' => 'PT Lunas']))
            ->assertOk()
            ->assertViewHas('invoices', fn ($invoices): bool => $invoices->total() === 1
                && $invoices->getCollection()->contains(fn ($invoice): bool => $invoice->id === $paid->id));

        $this->get(route('customer-invoices.index', ['status' => 'unexpected']))
            ->assertSessionHasErrors('status');

        $this->assertModelExists($unpaid);
    }

    public function test_invoice_create_and_detail_guide_users_through_invoice_flow(): void
    {
        $finance = User::factory()->create(['role' => 'finance']);
        $order = DeliveryOrder::factory()->create(['customer_name' => 'PT Panduan Invoice']);
        $delivery = $this->completedDelivery($order, []);
        $invoice = $this->createInvoiceForDelivery($order, $delivery, $finance);

        $this->actingAs($finance)
            ->get(route('customer-invoices.create', ['delivery_order_id' => $order->id]))
            ->assertOk()
            ->assertSeeText('Cara membuat invoice customer')
            ->assertSeeText('Shortcut invoice');

        $this->get(route('customer-invoices.show', $invoice))
            ->assertOk()
            ->assertSeeText('Cara mengelola invoice')
            ->assertSeeText('Alokasi pembayaran')
            ->assertSeeText('Cetak / Simpan PDF');
    }

    public function test_finance_can_issue_and_print_an_invoice_for_selected_completed_deliveries(): void
    {
        $this->freezeTime();
        $finance = User::factory()->create(['role' => 'finance']);
        $order = DeliveryOrder::factory()->create([
            'customer_name' => 'PT Tambang Sentosa',
            'material_name' => 'Batu split',
            'quantity_unit' => DeliveryOrder::UNIT_TON,
            'destination' => 'Lokasi Tambang A',
        ]);
        $firstDelivery = $this->completedDelivery($order, [
            'delivery_date' => today()->subDay()->toDateString(),
            'vehicle_plate' => 'B 1234 NKM',
            'billable_quantity' => 12.5,
            'unit_price' => 200000,
            'revenue_amount' => 2500000,
            'ticket_reference' => 'SJ-INV-001',
        ]);
        $secondDelivery = $this->completedDelivery($order, [
            'vehicle_plate' => 'B 5678 NKM',
            'billable_quantity' => 5,
            'unit_price' => 200000,
            'revenue_amount' => 1000000,
            'ticket_reference' => 'SJ-INV-002',
        ]);

        $this->actingAs($finance)
            ->get(route('customer-invoices.create', ['delivery_order_id' => $order->id]))
            ->assertOk()
            ->assertSee('PT Tambang Sentosa')
            ->assertSee('SJ-INV-001')
            ->assertSee('SJ-INV-002')
            ->assertSee('data-invoice-preview', false)
            ->assertSee('data-invoice-preview-lines', false)
            ->assertSee('data-delivery-amount="2500000"', false)
            ->assertSee('data-delivery-amount="1000000"', false);

        $this->post(route('customer-invoices.store'), [
            'delivery_order_id' => $order->id,
            'invoice_date' => today()->toDateString(),
            'delivery_ids' => [$firstDelivery->id, $secondDelivery->id],
        ])->assertRedirect();

        $invoice = CustomerInvoice::query()->sole();
        $this->assertDatabaseHas('customer_invoices', [
            'id' => $invoice->id,
            'delivery_order_id' => $order->id,
            'created_by' => $finance->id,
        ]);
        $this->assertDatabaseCount('customer_invoice_lines', 2);
        $this->assertDatabaseHas('customer_invoice_lines', [
            'customer_invoice_id' => $invoice->id,
            'delivery_id' => $firstDelivery->id,
            'amount' => 2500000,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'customer_invoice.created',
            'auditable_type' => CustomerInvoice::class,
            'auditable_id' => $invoice->id,
        ]);

        $this->get(route('customer-invoices.show', $invoice))
            ->assertOk()
            ->assertSeeText($invoice->invoiceNumber())
            ->assertSeeText('CV Nadia Karya Mandiri')
            ->assertSeeText('PT Tambang Sentosa')
            ->assertSeeText('Tujuan pengiriman: Lokasi Tambang A')
            ->assertSeeText($order->orderNumber())
            ->assertSeeText('Batu split')
            ->assertSeeText('B 1234 NKM')
            ->assertSeeText('12,50 ton')
            ->assertSeeText('SJ-INV-001')
            ->assertSeeText('Rp 3.500.000')
            ->assertSee('data-invoice-print', false);
    }

    public function test_a_completed_delivery_cannot_be_invoiced_twice(): void
    {
        $this->freezeTime();
        $finance = User::factory()->create(['role' => 'finance']);
        $order = DeliveryOrder::factory()->create();
        $delivery = $this->completedDelivery($order);
        $payload = [
            'delivery_order_id' => $order->id,
            'invoice_date' => today()->toDateString(),
            'delivery_ids' => [$delivery->id],
        ];

        $this->actingAs($finance)
            ->post(route('customer-invoices.store'), $payload)
            ->assertRedirect();

        $this->from(route('customer-invoices.create', ['delivery_order_id' => $order->id]))
            ->post(route('customer-invoices.store'), $payload)
            ->assertRedirect(route('customer-invoices.create', ['delivery_order_id' => $order->id]))
            ->assertSessionHasErrors('delivery_ids');

        $this->assertDatabaseCount('customer_invoices', 1);
        $this->assertDatabaseCount('customer_invoice_lines', 1);
    }

    public function test_a_delivery_cannot_be_invoiced_before_finance_approval(): void
    {
        $this->freezeTime();
        $finance = User::factory()->create(['role' => 'finance']);
        $order = DeliveryOrder::factory()->create();
        $delivery = Delivery::factory()->for($order, 'order')->create([
            'status' => Delivery::STATUS_AWAITING_REVIEW,
            'billable_quantity' => 10,
            'unit_price' => 150000,
            'revenue_amount' => 1500000,
        ]);

        $this->actingAs($finance)
            ->get(route('customer-invoices.create', ['delivery_order_id' => $order->id]))
            ->assertOk()
            ->assertViewHas('availableDeliveries', fn ($deliveries): bool => $deliveries->isEmpty());

        $this->from(route('customer-invoices.create', ['delivery_order_id' => $order->id]))
            ->post(route('customer-invoices.store'), [
                'delivery_order_id' => $order->id,
                'invoice_date' => today()->toDateString(),
                'delivery_ids' => [$delivery->id],
            ])
            ->assertRedirect(route('customer-invoices.create', ['delivery_order_id' => $order->id]))
            ->assertSessionHasErrors('delivery_ids');

        $this->assertDatabaseCount('customer_invoices', 0);
        $this->assertDatabaseCount('customer_invoice_lines', 0);
    }

    public function test_invoice_rejects_deliveries_that_are_unfinished_or_belong_to_another_order(): void
    {
        $this->freezeTime();
        $finance = User::factory()->create(['role' => 'finance']);
        $order = DeliveryOrder::factory()->create();
        $otherOrder = DeliveryOrder::factory()->create();
        $unfinishedDelivery = Delivery::factory()->for($order, 'order')->create([
            'status' => Delivery::STATUS_IN_PROGRESS,
            'revenue_amount' => 0,
        ]);
        $foreignDelivery = $this->completedDelivery($otherOrder);

        $this->actingAs($finance)
            ->from(route('customer-invoices.create', ['delivery_order_id' => $order->id]))
            ->post(route('customer-invoices.store'), [
                'delivery_order_id' => $order->id,
                'invoice_date' => today()->toDateString(),
                'delivery_ids' => [$unfinishedDelivery->id, $foreignDelivery->id],
            ])
            ->assertRedirect(route('customer-invoices.create', ['delivery_order_id' => $order->id]))
            ->assertSessionHasErrors('delivery_ids');

        $this->assertDatabaseCount('customer_invoices', 0);
        $this->assertDatabaseCount('customer_invoice_lines', 0);
    }

    public function test_only_finance_can_access_customer_invoices(): void
    {
        $manager = User::factory()->create(['role' => 'operator']);
        $director = User::factory()->create(['role' => 'owner']);

        foreach ([$manager, $director] as $user) {
            $this->actingAs($user)
                ->get(route('customer-invoices.index'))
                ->assertForbidden();

            $this->get(route('customer-invoices.create'))
                ->assertForbidden();
        }
    }

    public function test_finance_can_allocate_a_partial_payment_and_view_the_invoice_balance(): void
    {
        $finance = User::factory()->create(['role' => 'finance']);
        $order = DeliveryOrder::factory()->create();
        $delivery = $this->completedDelivery($order, ['revenue_amount' => 1000000]);
        $invoice = $this->createInvoiceForDelivery($order, $delivery, $finance);
        $payment = DeliveryOrderPayment::factory()
            ->for($order, 'order')
            ->create(['amount' => 700000, 'recorded_by' => $finance->id]);
        $amountField = 'allocation_amount_'.$payment->id;

        $this->actingAs($finance)
            ->put(route('customer-invoices.allocations.update', [$invoice, $payment]), [
                $amountField => 400000,
            ])
            ->assertRedirect(route('customer-invoices.show', $invoice))
            ->assertSessionHas('success', 'Alokasi pembayaran invoice berhasil diperbarui.');

        $this->assertDatabaseHas('customer_invoice_payment_allocations', [
            'customer_invoice_id' => $invoice->id,
            'delivery_order_payment_id' => $payment->id,
            'amount' => 400000,
            'allocated_by' => $finance->id,
        ]);
        $this->assertDatabaseCount('delivery_order_payments', 1);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'customer_invoice.payment_allocation_updated',
            'auditable_type' => CustomerInvoice::class,
            'auditable_id' => $invoice->id,
        ]);

        $this->get(route('customer-invoices.show', $invoice))
            ->assertOk()
            ->assertViewHas('invoiceTotal', 1000000)
            ->assertViewHas('amountPaid', 400000)
            ->assertViewHas('remainingAmount', 600000)
            ->assertSeeText('Dibayar sebagian')
            ->assertSeeText('Metode: Transfer')
            ->assertSeeText('Rp 400.000')
            ->assertSeeText('Rp 600.000');

        $this->get(route('customer-invoices.index'))
            ->assertOk()
            ->assertSeeText('Dibayar sebagian')
            ->assertSeeText('Rp 600.000');
    }

    public function test_one_payment_can_be_split_across_invoices_but_not_overallocated(): void
    {
        $finance = User::factory()->create(['role' => 'finance']);
        $order = DeliveryOrder::factory()->create();
        $firstDelivery = $this->completedDelivery($order, ['revenue_amount' => 1000000]);
        $secondDelivery = $this->completedDelivery($order, ['revenue_amount' => 1000000]);
        $firstInvoice = $this->createInvoiceForDelivery($order, $firstDelivery, $finance);
        $secondInvoice = $this->createInvoiceForDelivery($order, $secondDelivery, $finance);
        $payment = DeliveryOrderPayment::factory()
            ->for($order, 'order')
            ->create(['amount' => 1500000, 'recorded_by' => $finance->id]);

        $this->actingAs($finance)
            ->put(route('customer-invoices.allocations.update', [$firstInvoice, $payment]), [
                'allocation_amount_'.$payment->id => 1000000,
            ])
            ->assertRedirect(route('customer-invoices.show', $firstInvoice));

        $this->put(route('customer-invoices.allocations.update', [$secondInvoice, $payment]), [
            'allocation_amount_'.$payment->id => 500000,
        ])->assertRedirect(route('customer-invoices.show', $secondInvoice));

        $this->from(route('customer-invoices.show', $secondInvoice))
            ->put(route('customer-invoices.allocations.update', [$secondInvoice, $payment]), [
                'allocation_amount_'.$payment->id => 600000,
            ])
            ->assertRedirect(route('customer-invoices.show', $secondInvoice))
            ->assertSessionHasErrors([
                'allocation_amount_'.$payment->id => 'Nominal alokasi melebihi sisa invoice atau saldo pembayaran yang belum dialokasikan.',
            ]);

        $this->assertDatabaseCount('customer_invoice_payment_allocations', 2);
        $this->assertSame(1500000, (int) $payment->invoiceAllocations()->sum('amount'));
        $this->assertSame(1000000, $firstInvoice->fresh()->amountPaid());
        $this->assertSame(500000, $secondInvoice->fresh()->amountPaid());
        $this->assertSame('Lunas', $firstInvoice->fresh()->paymentStatus());
        $this->assertDatabaseCount('delivery_order_payments', 1);
    }

    public function test_finance_can_reduce_or_release_an_invoice_payment_allocation(): void
    {
        $finance = User::factory()->create(['role' => 'finance']);
        $order = DeliveryOrder::factory()->create();
        $delivery = $this->completedDelivery($order, ['revenue_amount' => 1000000]);
        $invoice = $this->createInvoiceForDelivery($order, $delivery, $finance);
        $payment = DeliveryOrderPayment::factory()
            ->for($order, 'order')
            ->create(['amount' => 800000, 'recorded_by' => $finance->id]);
        $allocationRoute = route('customer-invoices.allocations.update', [$invoice, $payment]);
        $amountField = 'allocation_amount_'.$payment->id;

        $this->actingAs($finance)
            ->put($allocationRoute, [$amountField => 500000])
            ->assertRedirect(route('customer-invoices.show', $invoice));

        $this->put($allocationRoute, [$amountField => 300000])
            ->assertRedirect(route('customer-invoices.show', $invoice));

        $this->assertDatabaseHas('customer_invoice_payment_allocations', [
            'customer_invoice_id' => $invoice->id,
            'delivery_order_payment_id' => $payment->id,
            'amount' => 300000,
        ]);
        $this->assertDatabaseCount('customer_invoice_payment_allocations', 1);

        $this->put($allocationRoute, [$amountField => 0])
            ->assertRedirect(route('customer-invoices.show', $invoice));

        $this->assertDatabaseCount('customer_invoice_payment_allocations', 0);
    }

    public function test_payment_from_another_order_cannot_be_allocated_to_an_invoice(): void
    {
        $finance = User::factory()->create(['role' => 'finance']);
        $order = DeliveryOrder::factory()->create();
        $otherOrder = DeliveryOrder::factory()->create();
        $delivery = $this->completedDelivery($order);
        $invoice = $this->createInvoiceForDelivery($order, $delivery, $finance);
        $payment = DeliveryOrderPayment::factory()
            ->for($otherOrder, 'order')
            ->create();

        $this->actingAs($finance)
            ->put(route('customer-invoices.allocations.update', [$invoice, $payment]), [
                'allocation_amount_'.$payment->id => 100000,
            ])
            ->assertNotFound();

        $this->assertDatabaseCount('customer_invoice_payment_allocations', 0);
    }

    public function test_only_finance_can_allocate_order_payments_to_invoices(): void
    {
        $finance = User::factory()->create(['role' => 'finance']);
        $manager = User::factory()->create(['role' => 'operator']);
        $order = DeliveryOrder::factory()->create();
        $delivery = $this->completedDelivery($order);
        $invoice = $this->createInvoiceForDelivery($order, $delivery, $finance);
        $payment = DeliveryOrderPayment::factory()
            ->for($order, 'order')
            ->create();

        $this->actingAs($manager)
            ->put(route('customer-invoices.allocations.update', [$invoice, $payment]), [
                'allocation_amount_'.$payment->id => 100000,
            ])
            ->assertForbidden();

        $this->assertDatabaseCount('customer_invoice_payment_allocations', 0);
    }

    public function test_payment_allocation_requires_a_valid_nonnegative_integer_amount(): void
    {
        $finance = User::factory()->create(['role' => 'finance']);
        $order = DeliveryOrder::factory()->create();
        $delivery = $this->completedDelivery($order);
        $invoice = $this->createInvoiceForDelivery($order, $delivery, $finance);
        $payment = DeliveryOrderPayment::factory()
            ->for($order, 'order')
            ->create();
        $amountField = 'allocation_amount_'.$payment->id;
        $route = route('customer-invoices.allocations.update', [$invoice, $payment]);
        $invalidPayloads = [
            [
                [],
                'Masukkan nominal alokasi pembayaran.',
            ],
            [
                [$amountField => '1.5'],
                'Nominal alokasi harus berupa angka bulat.',
            ],
            [
                [$amountField => -1],
                'Nominal alokasi tidak boleh kurang dari Rp0.',
            ],
            [
                [$amountField => 1000000000000000],
                'Nominal alokasi melebihi batas maksimum sistem.',
            ],
        ];

        $this->actingAs($finance);

        foreach ($invalidPayloads as [$payload, $message]) {
            $this->from(route('customer-invoices.show', $invoice))
                ->put($route, $payload)
                ->assertRedirect(route('customer-invoices.show', $invoice))
                ->assertSessionHasErrors([$amountField => $message]);
        }

        $this->assertDatabaseCount('customer_invoice_payment_allocations', 0);
    }

    private function completedDelivery(DeliveryOrder $order, array $attributes = []): Delivery
    {
        return Delivery::factory()
            ->for($order, 'order')
            ->create([
                'status' => Delivery::STATUS_APPROVED,
                'billable_quantity' => 10,
                'unit_price' => 150000,
                'revenue_amount' => 1500000,
                ...$attributes,
            ]);
    }

    private function createInvoiceForDelivery(
        DeliveryOrder $order,
        Delivery $delivery,
        User $creator,
    ): CustomerInvoice {
        $invoice = CustomerInvoice::factory()
            ->for($order, 'order')
            ->create(['created_by' => $creator->id]);

        $invoice->lines()->create([
            'delivery_id' => $delivery->id,
            'delivery_date' => $delivery->delivery_date,
            'vehicle_plate' => $delivery->vehicle_plate,
            'driver_name' => $delivery->driver_name,
            'billable_quantity' => $delivery->billable_quantity,
            'quantity_unit' => $delivery->quantity_unit,
            'unit_price' => $delivery->unit_price,
            'amount' => $delivery->revenue_amount,
            'ticket_reference' => $delivery->ticket_reference,
        ]);

        return $invoice;
    }
}
