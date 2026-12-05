<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Delivery;
use App\Models\DeliveryOrder;
use App\Models\DeliveryOrderPayment;
use App\Models\Expense;
use App\Models\User;
use App\Models\WorkLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DeliveryOrderWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_finance_creates_orders_and_manager_submits_deliveries(): void
    {
        $this->freezeTime();
        Storage::fake('local');
        $finance = User::factory()->create(['role' => 'finance']);
        $operator = User::factory()->create(['role' => 'operator']);
        $order = DeliveryOrder::factory()->create();

        $this->actingAs($finance)
            ->get(route('delivery-orders.create'))
            ->assertOk();

        $this->actingAs($operator)
            ->get(route('delivery-orders.create'))
            ->assertForbidden();

        $this->get(route('deliveries.create'))
            ->assertOk()
            ->assertSee('Foto tiket timbang / surat jalan')
            ->assertSee('Foto muatan sebelum berangkat')
            ->assertSee('Upload foto dari perangkat')
            ->assertSee('upload file JPG, PNG, atau WebP maksimal 5 MB');

        $this->actingAs($finance)
            ->post(route('delivery-orders.store'), [
                'customer_name' => 'Pelanggan Baru',
                'material_name' => 'Pasir beton',
                'destination' => 'Proyek Utara',
                'order_date' => today()->toDateString(),
                'ordered_quantity' => 80,
                'quantity_unit' => DeliveryOrder::UNIT_TON,
                'unit_price' => 175000,
                'revenue_trigger' => DeliveryOrder::BILLING_ACCEPTED_UNLOAD,
            ])->assertRedirect();

        $this->assertDatabaseHas('delivery_orders', [
            'customer_name' => 'Pelanggan Baru',
            'created_by' => $finance->id,
        ]);

        $this->actingAs($operator)
            ->post(route('deliveries.store'), [
                'delivery_order_id' => $order->id,
                'vehicle_plate' => 'b 1234 xyz',
                'vehicle_type' => Delivery::VEHICLE_DUMP_TRUCK,
                'driver_name' => 'Sopir Lapangan',
                'loaded_quantity' => 12,
                'unloaded_quantity' => 10,
                'ticket_reference' => 'SJ-778',
                'note' => 'Muatan sesuai surat jalan.',
                ...$this->initialDeliveryEvidence(),
            ])->assertRedirect(route('deliveries.index'));

        $delivery = Delivery::query()->sole();
        $this->assertSame($operator->id, $delivery->submitted_by);
        $this->assertSame('B 1234 XYZ', $delivery->vehicle_plate);
        $this->assertSame(Delivery::VEHICLE_DUMP_TRUCK, $delivery->vehicle_type);
        $this->assertSame('Dump Truck (DT)', $delivery->vehicleTypeLabel());
        $this->assertSame('Muatan sesuai surat jalan.', $delivery->note);
        $this->assertSame(Delivery::STATUS_IN_PROGRESS, $delivery->status);
        $this->assertNotNull($delivery->ticket_evidence_path);
        $this->assertNotNull($delivery->departure_evidence_path);
        $this->assertNull($delivery->arrival_evidence_path);
        $this->assertNull($delivery->unloading_evidence_path);
        $this->assertNotNull($delivery->ticket_evidence_captured_at);
        $this->assertNotNull($delivery->departure_evidence_captured_at);
        Storage::disk('local')->assertExists([
            $delivery->ticket_evidence_path,
            $delivery->departure_evidence_path,
        ]);
        $this->get(route('deliveries.index'))
            ->assertOk()
            ->assertSee('Upload foto dari perangkat')
            ->assertSee('Langkah 2 · Saat tiba di tujuan');
        $this->actingAs($operator)
            ->post(route('deliveries.arrival', $delivery), [
                'arrival_evidence' => UploadedFile::fake()->image('saat-tiba.jpg'),
            ])
            ->assertRedirect(route('deliveries.index'));
        $this->assertNotNull($delivery->fresh()->arrival_evidence_captured_at);
        $this->assertSame(Delivery::STATUS_IN_PROGRESS, $delivery->fresh()->status);
        $this->get(route('deliveries.index'))
            ->assertOk()
            ->assertSee('Upload foto dari perangkat')
            ->assertSee('Langkah 3 · Setelah bongkar / serah terima');
        $this->post(route('deliveries.complete', $delivery), [
            'unloading_evidence' => UploadedFile::fake()->image('setelah-bongkar.jpg'),
        ])->assertRedirect(route('deliveries.index'));

        $delivery->refresh();
        $this->assertSame(Delivery::STATUS_PENDING, $delivery->status);
        $this->assertNotNull($delivery->arrival_evidence_path);
        $this->assertNotNull($delivery->unloading_evidence_path);
        $this->assertNotNull($delivery->unloading_evidence_captured_at);
        $this->assertNotNull($delivery->arrival_evidence_path);
        Storage::disk('local')->assertExists([
            $delivery->ticket_evidence_path,
            $delivery->departure_evidence_path,
            $delivery->arrival_evidence_path,
            $delivery->unloading_evidence_path,
        ]);
        $this->actingAs($operator)
            ->get(route('deliveries.evidence', ['delivery' => $delivery, 'evidenceType' => 'ticket']))
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->get(route('deliveries.index'))
            ->assertOk()
            ->assertSee('Lihat foto Tiket / surat jalan')
            ->assertSee('Lihat foto Sebelum berangkat')
            ->assertSee('Lihat foto Saat tiba')
            ->assertSee('Lihat foto Setelah bongkar / serah terima');

        $audit = AuditLog::query()
            ->where('auditable_type', Delivery::class)
            ->where('event', 'delivery.started')
            ->sole();
        $this->assertSame('Muatan sesuai surat jalan.', $audit->changes['note']['new']);
        $this->assertSame('SJ-778', $audit->changes['ticket_reference']['new']);

        $this->post(route('deliveries.review', $delivery), [
            'status' => Delivery::STATUS_APPROVED,
        ])->assertForbidden();

        $this->assertSame(Delivery::STATUS_PENDING, $delivery->fresh()->status);
    }

    public function test_starting_a_delivery_requires_ticket_and_departure_evidence(): void
    {
        Storage::fake('local');
        $operator = User::factory()->create(['role' => 'operator']);
        $order = DeliveryOrder::factory()->create();

        $this->actingAs($operator)
            ->from(route('deliveries.create'))
            ->post(route('deliveries.store'), [
                'delivery_order_id' => $order->id,
                'vehicle_plate' => 'B 1234 XYZ',
                'vehicle_type' => Delivery::VEHICLE_DUMP_TRUCK,
                'driver_name' => 'Operator Lapangan',
                'loaded_quantity' => 12,
                'unloaded_quantity' => 10,
            ])
            ->assertSessionHasErrors([
                'ticket_evidence',
                'departure_evidence',
            ]);

        $this->assertDatabaseCount('deliveries', 0);
        Storage::disk('local')->assertEmpty();
    }

    public function test_delivery_submission_rejects_non_image_ticket_evidence(): void
    {
        Storage::fake('local');
        $operator = User::factory()->create(['role' => 'operator']);
        $order = DeliveryOrder::factory()->create();

        $this->actingAs($operator)
            ->post(route('deliveries.store'), [
                'delivery_order_id' => $order->id,
                'vehicle_plate' => 'B 1234 XYZ',
                'vehicle_type' => Delivery::VEHICLE_DUMP_TRUCK,
                'driver_name' => 'Operator Lapangan',
                'loaded_quantity' => 12,
                'unloaded_quantity' => 10,
                'ticket_evidence' => UploadedFile::fake()->create('ticket.pdf', 100, 'application/pdf'),
                'departure_evidence' => UploadedFile::fake()->image('sebelum-berangkat.jpg'),
            ])
            ->assertSessionHasErrors('ticket_evidence');

        $this->assertDatabaseCount('deliveries', 0);
        Storage::disk('local')->assertEmpty();
    }

    public function test_new_deliveries_require_a_vehicle_type(): void
    {
        Storage::fake('local');
        $operator = User::factory()->create(['role' => 'operator']);
        $order = DeliveryOrder::factory()->create();

        $this->actingAs($operator)
            ->post(route('deliveries.store'), [
                'delivery_order_id' => $order->id,
                'vehicle_plate' => 'B 1234 XYZ',
                'driver_name' => 'Manager Lapangan',
                'loaded_quantity' => 12,
                'unloaded_quantity' => 10,
                ...$this->initialDeliveryEvidence(),
            ])
            ->assertSessionHasErrors('vehicle_type');

        $this->assertDatabaseCount('deliveries', 0);
        Storage::disk('local')->assertEmpty();
    }

    public function test_delivery_evidence_can_be_submitted_after_midnight(): void
    {
        $this->freezeTime();
        Storage::fake('local');
        $operator = User::factory()->create(['role' => 'operator']);
        $order = DeliveryOrder::factory()->create();
        $startedAt = now();

        $this->actingAs($operator)
            ->get(route('deliveries.create'))
            ->assertOk()
            ->assertDontSee('name="delivery_date"', false);

        $this->post(route('deliveries.store'), [
            'delivery_order_id' => $order->id,
            'vehicle_plate' => 'B 5678 CD',
            'vehicle_type' => Delivery::VEHICLE_COLT_DIESEL,
            'driver_name' => 'Manager Lapangan',
            'loaded_quantity' => 12,
            'unloaded_quantity' => 10,
            ...$this->initialDeliveryEvidence(),
        ])->assertRedirect(route('deliveries.index'));

        $delivery = Delivery::query()->sole();
        $this->travelTo($startedAt->copy()->addDay());

        $this->post(route('deliveries.arrival', $delivery), [
            'arrival_evidence' => UploadedFile::fake()->image('saat-tiba.jpg'),
        ])->assertRedirect(route('deliveries.index'));

        $this->post(route('deliveries.complete', $delivery), [
            'unloading_evidence' => UploadedFile::fake()->image('setelah-bongkar.jpg'),
        ])->assertRedirect(route('deliveries.index'));

        $delivery->refresh();
        $this->assertSame($startedAt->toDateString(), $delivery->delivery_date->toDateString());
        $this->assertSame($startedAt->copy()->addDay()->format('Y-m-d H:i'), $delivery->arrival_evidence_captured_at->format('Y-m-d H:i'));
        $this->assertSame($startedAt->copy()->addDay()->format('Y-m-d H:i'), $delivery->unloading_evidence_captured_at->format('Y-m-d H:i'));
        $this->assertSame(Delivery::STATUS_PENDING, $delivery->status);
    }

    public function test_delivery_evidence_is_hidden_from_other_operators_but_visible_to_finance(): void
    {
        Storage::fake('local');
        $operator = User::factory()->create(['role' => 'operator']);
        $otherOperator = User::factory()->create(['role' => 'operator']);
        $finance = User::factory()->create(['role' => 'finance']);
        $delivery = Delivery::factory()->for(DeliveryOrder::factory(), 'order')->create([
            'submitted_by' => $operator->id,
        ]);
        $evidencePath = UploadedFile::fake()
            ->image('tiket.jpg')
            ->store('deliveries/'.$delivery->id, 'local');
        $delivery->update(['ticket_evidence_path' => $evidencePath]);

        $this->actingAs($operator)
            ->get(route('deliveries.evidence', ['delivery' => $delivery, 'evidenceType' => 'ticket']))
            ->assertOk();

        $this->actingAs($otherOperator)
            ->get(route('deliveries.evidence', ['delivery' => $delivery, 'evidenceType' => 'ticket']))
            ->assertNotFound();

        $this->actingAs($finance)
            ->get(route('deliveries.evidence', ['delivery' => $delivery, 'evidenceType' => 'ticket']))
            ->assertOk();
    }

    public function test_finance_cannot_see_an_in_progress_delivery_or_its_evidence(): void
    {
        Storage::fake('local');
        $operator = User::factory()->create(['role' => 'operator']);
        $finance = User::factory()->create(['role' => 'finance']);
        $delivery = Delivery::factory()->for(DeliveryOrder::factory(), 'order')->create([
            'submitted_by' => $operator->id,
            'status' => Delivery::STATUS_IN_PROGRESS,
            'vehicle_plate' => 'B 9921 TEST',
        ]);
        $evidencePath = UploadedFile::fake()
            ->image('tiket.jpg')
            ->store('deliveries/'.$delivery->id, 'local');
        $delivery->update(['ticket_evidence_path' => $evidencePath]);
        AuditLog::query()->create([
            'actor_id' => $operator->id,
            'event' => 'delivery.started',
            'auditable_type' => $delivery->getMorphClass(),
            'auditable_id' => $delivery->id,
            'summary' => 'Perjalanan muat-bongkar dimulai',
            'changes' => ['status' => ['old' => null, 'new' => Delivery::STATUS_IN_PROGRESS]],
        ]);

        $this->actingAs($finance)
            ->get(route('deliveries.index'))
            ->assertOk()
            ->assertDontSee('B 9921 TEST');

        $this->get(route('delivery-orders.show', $delivery->order))
            ->assertOk()
            ->assertDontSee('B 9921 TEST');

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee('B 9921 TEST');

        $this->get(route('audit-logs.index'))
            ->assertOk()
            ->assertDontSee('Perjalanan muat-bongkar dimulai');

        $this->get(route('deliveries.evidence', ['delivery' => $delivery, 'evidenceType' => 'ticket']))
            ->assertNotFound();
    }

    public function test_delivery_cannot_skip_arrival_or_record_arrival_twice(): void
    {
        Storage::fake('local');
        $operator = User::factory()->create(['role' => 'operator']);
        $delivery = Delivery::factory()->for(DeliveryOrder::factory(), 'order')->create([
            'submitted_by' => $operator->id,
            'status' => Delivery::STATUS_IN_PROGRESS,
        ]);

        $this->actingAs($operator)
            ->post(route('deliveries.complete', $delivery), [
                'unloading_evidence' => UploadedFile::fake()->image('setelah-bongkar.jpg'),
            ])
            ->assertStatus(409);

        $this->post(route('deliveries.arrival', $delivery), [
            'arrival_evidence' => UploadedFile::fake()->image('saat-tiba.jpg'),
        ])->assertRedirect(route('deliveries.index'));

        $this->post(route('deliveries.arrival', $delivery), [
            'arrival_evidence' => UploadedFile::fake()->image('saat-tiba-lagi.jpg'),
        ])->assertStatus(409);

        $this->assertSame(Delivery::STATUS_IN_PROGRESS, $delivery->fresh()->status);
        $this->assertNull($delivery->fresh()->unloading_evidence_path);
    }

    public function test_finance_can_review_but_cannot_submit_field_deliveries(): void
    {
        $finance = User::factory()->create(['role' => 'finance']);
        $order = DeliveryOrder::factory()->create();

        $this->actingAs($finance)
            ->get(route('deliveries.create'))
            ->assertForbidden();

        $this->post(route('deliveries.store'), [
            'delivery_order_id' => $order->id,
            'delivery_date' => today()->toDateString(),
            'vehicle_plate' => 'B 1234 XYZ',
            'vehicle_type' => Delivery::VEHICLE_DUMP_TRUCK,
            'driver_name' => 'Operator',
            'loaded_quantity' => 10,
            'unloaded_quantity' => 10,
        ])->assertForbidden();

        $this->assertDatabaseCount('deliveries', 0);
    }

    public function test_delivery_submission_notifies_finance_and_review_notifies_the_operator(): void
    {
        $this->freezeTime();
        Storage::fake('local');
        $operator = User::factory()->create(['name' => 'Operator Lapangan', 'role' => 'operator']);
        $finance = User::factory()->create(['role' => 'finance']);
        $director = User::factory()->create(['role' => 'owner']);
        $inactiveFinance = User::factory()->create(['role' => 'finance', 'is_active' => false]);
        $order = DeliveryOrder::factory()->create();

        $this->actingAs($operator)
            ->post(route('deliveries.store'), [
                'delivery_order_id' => $order->id,
                'vehicle_plate' => 'B 1234 XYZ',
                'vehicle_type' => Delivery::VEHICLE_COLT_DIESEL,
                'driver_name' => 'Operator Lapangan',
                'loaded_quantity' => 12,
                'unloaded_quantity' => 10,
                'note' => 'Bongkar selesai.',
                ...$this->initialDeliveryEvidence(),
            ])
            ->assertRedirect(route('deliveries.index'));

        $delivery = Delivery::query()->sole();
        $this->assertSame(Delivery::STATUS_IN_PROGRESS, $delivery->status);
        $this->assertSame(0, $finance->notifications()->count());
        $this->actingAs($operator)
            ->post(route('deliveries.arrival', $delivery), [
                'arrival_evidence' => UploadedFile::fake()->image('saat-tiba.jpg'),
            ])
            ->assertRedirect(route('deliveries.index'));
        $this->assertSame(0, $finance->notifications()->count());
        $this->post(route('deliveries.complete', $delivery), [
            'unloading_evidence' => UploadedFile::fake()->image('setelah-bongkar.jpg'),
        ])->assertRedirect(route('deliveries.index'));

        $financeNotification = $finance->notifications()->sole();
        $this->assertSame(0, $director->notifications()->count());
        $this->assertSame(0, $inactiveFinance->notifications()->count());
        $this->assertSame('delivery', $financeNotification->data['subject']);
        $this->assertSame($delivery->id, $financeNotification->data['subject_id']);

        $this->actingAs($finance)
            ->post(route('deliveries.review', $delivery), [
                'status' => Delivery::STATUS_REJECTED,
                'review_note' => 'Mohon cocokkan ulang jumlah bongkar dengan tiket.',
            ])
            ->assertRedirect(route('deliveries.index'));

        $operatorNotification = $operator->notifications()->sole();
        $this->assertSame(Delivery::STATUS_REJECTED, $operatorNotification->data['status']);
        $this->assertStringContainsString(
            'Mohon cocokkan ulang jumlah bongkar dengan tiket.',
            $operatorNotification->data['message'],
        );
        $this->assertSame(Delivery::STATUS_REJECTED, $delivery->fresh()->status);
    }

    public function test_approved_unload_trigger_calculates_revenue_from_the_received_quantity(): void
    {
        $this->assertDeliveryRevenue(
            DeliveryOrder::BILLING_ACCEPTED_UNLOAD,
            null,
            '10.00',
            1500000,
        );
    }

    public function test_loaded_dispatch_trigger_calculates_revenue_from_the_loaded_quantity(): void
    {
        $this->assertDeliveryRevenue(
            DeliveryOrder::BILLING_LOADED_DISPATCH,
            null,
            '12.00',
            1800000,
        );
    }

    public function test_manual_trigger_uses_the_quantity_confirmed_by_finance(): void
    {
        $this->assertDeliveryRevenue(
            DeliveryOrder::BILLING_MANUAL,
            8.5,
            '8.50',
            1275000,
        );
    }

    public function test_manual_billing_cannot_exceed_the_unloaded_quantity(): void
    {
        $finance = User::factory()->create(['role' => 'finance']);
        $order = DeliveryOrder::factory()->create([
            'revenue_trigger' => DeliveryOrder::BILLING_MANUAL,
        ]);
        $delivery = Delivery::factory()->for($order, 'order')->create([
            'revenue_trigger' => DeliveryOrder::BILLING_MANUAL,
            'unloaded_quantity' => 10,
        ]);

        $this->actingAs($finance)
            ->post(route('deliveries.review', $delivery), [
                'status' => Delivery::STATUS_APPROVED,
                'billable_quantity' => 10.01,
            ])
            ->assertSessionHasErrors('billable_quantity');

        $this->assertSame(Delivery::STATUS_PENDING, $delivery->fresh()->status);
    }

    public function test_delivery_review_cannot_exceed_the_remaining_order_quantity(): void
    {
        $finance = User::factory()->create(['role' => 'finance']);
        $order = DeliveryOrder::factory()->create(['ordered_quantity' => 10]);
        Delivery::factory()->for($order, 'order')->create([
            'status' => Delivery::STATUS_APPROVED,
            'billable_quantity' => 8,
            'revenue_amount' => 1200000,
        ]);
        $delivery = Delivery::factory()->for($order, 'order')->create([
            'unloaded_quantity' => 3,
            'revenue_trigger' => DeliveryOrder::BILLING_ACCEPTED_UNLOAD,
        ]);

        $this->actingAs($finance)
            ->post(route('deliveries.review', $delivery), [
                'status' => Delivery::STATUS_APPROVED,
            ])
            ->assertSessionHasErrors('billable_quantity');

        $this->assertSame(Delivery::STATUS_PENDING, $delivery->fresh()->status);
        $this->assertSame(0, $delivery->fresh()->revenue_amount);

        $this->actingAs(User::factory()->create(['role' => 'operator']))
            ->get(route('deliveries.create'))
            ->assertOk()
            ->assertSeeText('sisa 2,00 ton');
    }

    public function test_order_payment_cannot_exceed_approved_revenue_and_records_valid_receipt(): void
    {
        $this->freezeTime();
        $finance = User::factory()->create(['role' => 'finance']);
        $order = DeliveryOrder::factory()->create();
        Delivery::factory()->for($order, 'order')->create([
            'status' => Delivery::STATUS_APPROVED,
            'billable_quantity' => 10,
            'revenue_amount' => 1500000,
        ]);
        $payment = [
            'payment_date' => today()->toDateString(),
            'amount' => 1500001,
            'payment_reference' => 'TRF-001',
        ];

        $this->actingAs($finance)
            ->from(route('delivery-orders.show', $order))
            ->post(route('delivery-order-payments.store', $order), $payment)
            ->assertSessionHasErrors('amount');

        $this->assertDatabaseCount('delivery_order_payments', 0);

        $this->post(route('delivery-order-payments.store', $order), [
            ...$payment,
            'amount' => 1500000,
        ])->assertRedirect(route('delivery-orders.show', $order));

        $this->assertDatabaseHas('delivery_order_payments', [
            'delivery_order_id' => $order->id,
            'amount' => 1500000,
            'recorded_by' => $finance->id,
        ]);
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
            ->assertDontSeeText('900.000')
            ->assertDontSeeText('500.000')
            ->assertDontSeeText('Unit aktif');

        $this->get(route('reports.index'))->assertForbidden();
    }

    public function test_order_and_delivery_pages_render_progress_payments_and_manual_review_fields(): void
    {
        $this->freezeTime();
        $finance = User::factory()->create(['role' => 'finance']);
        $approvedOrder = DeliveryOrder::factory()->create([
            'customer_name' => 'Pelanggan Aktif',
            'ordered_quantity' => 100,
        ]);
        Delivery::factory()->for($approvedOrder, 'order')->create([
            'status' => Delivery::STATUS_APPROVED,
            'billable_quantity' => 10,
            'revenue_amount' => 1500000,
        ]);
        DeliveryOrderPayment::factory()->for($approvedOrder, 'order')->create([
            'amount' => 500000,
        ]);
        $manualOrder = DeliveryOrder::factory()->create([
            'customer_name' => 'Pelanggan Manual',
            'revenue_trigger' => DeliveryOrder::BILLING_MANUAL,
        ]);
        Delivery::factory()->for($manualOrder, 'order')->create([
            'revenue_trigger' => DeliveryOrder::BILLING_MANUAL,
            'status' => Delivery::STATUS_PENDING,
        ]);

        $this->actingAs($finance)
            ->get(route('delivery-orders.index'))
            ->assertOk()
            ->assertSeeText('Pelanggan Aktif')
            ->assertSeeText('Pelanggan Manual')
            ->assertSeeText('1.500.000');

        $this->get(route('delivery-orders.show', $approvedOrder))
            ->assertOk()
            ->assertSeeText('Penerimaan pembayaran')
            ->assertSeeText('500.000');

        $this->get(route('deliveries.index'))
            ->assertOk()
            ->assertSeeText('Pelanggan Manual')
            ->assertSee('name="billable_quantity"', false);
    }

    public function test_weekly_report_excludes_revenue_expenses_and_payments_outside_the_selected_week(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 10)->setTime(12, 0));
        $finance = User::factory()->create(['role' => 'finance']);
        $order = DeliveryOrder::factory()->create();
        Delivery::factory()->for($order, 'order')->create([
            'delivery_date' => '2026-12-10',
            'status' => Delivery::STATUS_APPROVED,
            'billable_quantity' => 2,
            'revenue_amount' => 300000,
        ]);
        Delivery::factory()->for($order, 'order')->create([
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
        DeliveryOrderPayment::factory()->for($order, 'order')->create([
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
            ->assertDontSeeText('700.000')
            ->assertDontSeeText('500.000');
    }

    private function assertDeliveryRevenue(
        string $revenueTrigger,
        ?float $manualQuantity,
        string $expectedQuantity,
        int $expectedRevenue,
    ): void {
        $this->freezeTime();
        $finance = User::factory()->create(['role' => 'finance']);
        $operator = User::factory()->create(['role' => 'operator']);
        $order = DeliveryOrder::factory()->create([
            'revenue_trigger' => $revenueTrigger,
            'unit_price' => 150000,
        ]);
        $delivery = Delivery::factory()->for($order, 'order')->create([
            'submitted_by' => $operator->id,
            'loaded_quantity' => 12,
            'unloaded_quantity' => 10,
            'revenue_trigger' => $revenueTrigger,
            'unit_price' => 150000,
        ]);

        $this->actingAs($finance)
            ->post(route('deliveries.review', $delivery), [
                'status' => Delivery::STATUS_APPROVED,
                'billable_quantity' => $manualQuantity,
            ])
            ->assertRedirect(route('deliveries.index'));

        $this->assertSame(Delivery::STATUS_APPROVED, $delivery->fresh()->status);
        $this->assertSame($expectedQuantity, $delivery->fresh()->billable_quantity);
        $this->assertSame($expectedRevenue, $delivery->fresh()->revenue_amount);
    }

    /**
     * @return array<string, UploadedFile>
     */
    private function initialDeliveryEvidence(): array
    {
        return [
            'ticket_evidence' => UploadedFile::fake()->image('tiket.jpg'),
            'departure_evidence' => UploadedFile::fake()->image('sebelum-berangkat.jpg'),
        ];
    }
}
