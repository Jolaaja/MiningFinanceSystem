<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\CustomerInvoice;
use App\Models\Delivery;
use App\Models\DeliveryOrder;
use App\Models\DeliveryOrderPayment;
use App\Models\Expense;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\WorkLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DeliveryOrderWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_manager_manages_orders_while_finance_records_payments_and_manager_uses_orders_for_deliveries(): void
    {
        $this->freezeTime();
        Storage::fake('local');
        $finance = User::factory()->create(['role' => 'finance']);
        $manager = User::factory()->create(['role' => 'operator']);

        $this->actingAs($finance)
            ->get(route('delivery-orders.create'))
            ->assertForbidden();

        $this->actingAs($manager)
            ->get(route('delivery-orders.create'))
            ->assertOk();

        $this->actingAs($finance)
            ->post(route('delivery-orders.store'), [
                'customer_name' => 'Pelanggan Baru',
                'material_name' => 'Pasir beton',
                'destination' => 'Proyek Utara',
                'order_date' => today()->toDateString(),
                'ordered_quantity' => 80,
                'quantity_unit' => DeliveryOrder::UNIT_TON,
                'unit_price' => 175000,
                'deposit_percentage' => 0,
                'revenue_trigger' => DeliveryOrder::BILLING_ACCEPTED_UNLOAD,
            ])->assertForbidden();

        $this->actingAs($manager)
            ->post(route('delivery-orders.store'), [
                'customer_name' => 'Pelanggan Baru',
                'material_name' => 'Pasir beton',
                'destination' => 'Proyek Utara',
                'order_date' => today()->toDateString(),
                'ordered_quantity' => 80,
                'quantity_unit' => DeliveryOrder::UNIT_TON,
                'unit_price' => 175000,
                'deposit_percentage' => 0,
                'revenue_trigger' => DeliveryOrder::BILLING_ACCEPTED_UNLOAD,
            ])->assertRedirect();

        $order = DeliveryOrder::query()->sole();
        $this->assertDatabaseHas('delivery_orders', [
            'customer_name' => 'Pelanggan Baru',
            'deposit_percentage' => 0,
            'created_by' => $manager->id,
        ]);
        $this->actingAs($manager)
            ->get(route('delivery-orders.show', $order))
            ->assertOk()
            ->assertViewHas('canViewFinancials', false)
            ->assertViewHas('canViewOrderTerms', true)
            ->assertViewHas('canStartDelivery', true)
            ->assertSeeText('Rp 175.000 / ton')
            ->assertDontSee('Penerimaan pembayaran')
            ->assertDontSee('name="amount"', false);
        $this->actingAs($finance)
            ->get(route('delivery-orders.show', $order))
            ->assertOk()
            ->assertViewHas('canViewFinancials', true);
        $this->get(route('delivery-orders.index'))
            ->assertOk()
            ->assertSee('Rp 175.000 / ton');
        $this->actingAs($manager);

        $vehicle = Vehicle::factory()->create([
            'vehicle_type' => Delivery::VEHICLE_DUMP_TRUCK,
            'plate_number' => 'B 1234 XYZ',
        ]);

        $this->get(route('deliveries.create'))
            ->assertOk()
            ->assertSee('B 1234 XYZ')
            ->assertSee('Foto tiket timbang / surat jalan')
            ->assertSee('Foto muatan sebelum berangkat')
            ->assertSeeText('Cara mencatat muat-bongkar')
            ->assertSeeText('Shortcut perjalanan')
            ->assertSee('Gunakan kamera langsung')
            ->assertDontSee('Upload foto dari perangkat')
            ->assertDontSee('upload file JPG, PNG, atau WebP maksimal 5 MB');

        $this->post(route('deliveries.store'), [
            'delivery_order_id' => $order->id,
            'vehicle_id' => $vehicle->id,
            'vehicle_plate' => 'B 9999 XXX',
            'vehicle_type' => Delivery::VEHICLE_COLT_DIESEL,
            'driver_name' => 'Sopir Lapangan',
            'loaded_quantity' => 12,
            'unloaded_quantity' => 10,
            'ticket_reference' => 'SJ-778',
            'note' => 'Muatan sesuai surat jalan.',
            ...$this->initialDeliveryEvidence(),
        ])->assertRedirect(route('deliveries.index'));

        $delivery = Delivery::query()->sole();
        $this->assertSame($manager->id, $delivery->submitted_by);
        $this->assertSame($vehicle->id, $delivery->vehicle_id);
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
        $this->get(route('deliveries.show', $delivery))
            ->assertOk()
            ->assertSeeText('Cara membaca bukti perjalanan')
            ->assertSee('Gunakan kamera langsung')
            ->assertDontSee('Upload foto dari perangkat')
            ->assertSee('Lengkapi foto tiba dan serah-terima')
            ->assertSee('name="arrival_evidence"', false)
            ->assertSee('name="unloading_evidence"', false);

        $this->post(route('deliveries.complete', $delivery), [
            'arrival_evidence' => UploadedFile::fake()->image('saat-tiba.jpg'),
            'unloading_evidence' => UploadedFile::fake()->image('setelah-bongkar.jpg'),
        ])->assertRedirect(route('deliveries.index'));

        $delivery->refresh();
        $this->assertSame(Delivery::STATUS_AWAITING_REVIEW, $delivery->status);
        $this->assertSame('10.00', $delivery->billable_quantity);
        $this->assertSame(1750000, $delivery->revenue_amount);
        $this->assertNotNull($delivery->arrival_evidence_path);
        $this->assertNotNull($delivery->unloading_evidence_path);
        $this->assertNotNull($delivery->arrival_evidence_captured_at);
        $this->assertNotNull($delivery->unloading_evidence_captured_at);
        Storage::disk('local')->assertExists([
            $delivery->ticket_evidence_path,
            $delivery->departure_evidence_path,
            $delivery->arrival_evidence_path,
            $delivery->unloading_evidence_path,
        ]);
        $this->get(route('deliveries.evidence', ['delivery' => $delivery, 'evidenceType' => 'ticket']))
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->get(route('deliveries.index'))
            ->assertOk()
            ->assertSee('Bukti foto perjalanan')
            ->assertSee(route('deliveries.show', $delivery), false)
            ->assertDontSee('B 1234 XYZ')
            ->assertDontSee('Lihat foto Tiket / surat jalan');

        $this->get(route('deliveries.show', $delivery))
            ->assertOk()
            ->assertSeeText('Klik foto untuk melihat tanpa meninggalkan halaman.')
            ->assertSee('Lihat foto Tiket / surat jalan')
            ->assertSee('Lihat foto Sebelum berangkat')
            ->assertSee('Lihat foto Saat tiba')
            ->assertSee('Lihat foto Setelah bongkar / serah terima')
            ->assertSee('B 1234 XYZ');

        $this->actingAs($finance)
            ->get(route('delivery-orders.show', $order))
            ->assertOk()
            ->assertViewHas('approvedRevenue', 0)
            ->assertViewHas('verificationRevenue', 1750000)
            ->assertSeeText('Pendapatan perjalanan disetujui');

        $this->get(route('deliveries.index', ['q' => 'B 1234 XYZ', 'status' => Delivery::STATUS_AWAITING_REVIEW]))
            ->assertOk()
            ->assertSee('Bukti foto perjalanan')
            ->assertSee(route('deliveries.show', $delivery), false)
            ->assertDontSee('Lihat foto Tiket / surat jalan')
            ->assertDontSee('Pelanggan Baru')
            ->assertDontSee('SJ-778')
            ->assertDontSee('1.750.000');

        $this->get(route('deliveries.show', $delivery))
            ->assertOk()
            ->assertSeeText('Klik foto untuk melihat tanpa meninggalkan halaman.')
            ->assertSee('Lihat foto Tiket / surat jalan')
            ->assertSeeText('Rincian pendapatan perjalanan')
            ->assertSeeText('Pelanggan Baru')
            ->assertSeeText('B 1234 XYZ')
            ->assertSeeText('10,00 ton')
            ->assertSeeText('Rp 175.000 / ton')
            ->assertSeeText('Rp 1.750.000')
            ->assertDontSee('SJ-778')
            ->assertSeeText('Mode lihat saja');

        $this->post(route('deliveries.review', $delivery), [
            'status' => Delivery::STATUS_APPROVED,
        ])->assertRedirect(route('deliveries.show', $delivery));

        $this->assertSame(Delivery::STATUS_APPROVED, $delivery->fresh()->status);
        $this->assertSame($finance->id, $delivery->fresh()->reviewed_by);

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee('B 1234 XYZ')
            ->assertDontSee('Pelanggan Baru');

        $audit = AuditLog::query()
            ->where('auditable_type', Delivery::class)
            ->where('event', 'delivery.started')
            ->sole();
        $this->assertSame('Muatan sesuai surat jalan.', $audit->changes['note']['new']);
        $this->assertSame('SJ-778', $audit->changes['ticket_reference']['new']);

        $this->assertDatabaseHas('audit_logs', [
            'auditable_type' => Delivery::class,
            'auditable_id' => $delivery->id,
            'event' => 'delivery.completed',
        ]);
    }

    public function test_delivery_order_create_and_detail_guide_users_through_the_flow(): void
    {
        $manager = User::factory()->create(['role' => 'operator']);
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

    public function test_manager_can_update_an_unstarted_order_and_finance_receives_a_history_notification(): void
    {
        $manager = User::factory()->create(['role' => 'operator']);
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

    public function test_manager_can_delete_an_unstarted_order_and_keeps_its_audit_record(): void
    {
        $manager = User::factory()->create(['role' => 'operator']);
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
    public function test_manager_cannot_update_an_order_with_linked_activity(string $activityType): void
    {
        $manager = User::factory()->create(['role' => 'operator']);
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
    public function test_manager_cannot_delete_an_order_with_linked_activity(string $activityType): void
    {
        $manager = User::factory()->create(['role' => 'operator']);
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

    public function test_finance_cannot_edit_or_delete_a_delivery_order(): void
    {
        $finance = User::factory()->create(['role' => 'finance']);
        $order = DeliveryOrder::factory()->create();

        $this->actingAs($finance)
            ->get(route('delivery-orders.edit', $order))
            ->assertForbidden();

        $this->put(route('delivery-orders.update', $order), $this->validOrderPayload())
            ->assertForbidden();

        $this->delete(route('delivery-orders.destroy', $order))
            ->assertForbidden();

        $this->assertModelExists($order->fresh());
        $this->assertDatabaseCount('audit_logs', 0);
        $this->assertDatabaseCount('notifications', 0);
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

    public function test_finance_must_approve_a_returned_delivery_after_manager_corrections(): void
    {
        $this->freezeTime();
        Storage::fake('local');
        $manager = User::factory()->create(['role' => 'operator']);
        $finance = User::factory()->create(['role' => 'finance']);
        $order = DeliveryOrder::factory()->create([
            'ordered_quantity' => 100,
            'unit_price' => 150000,
        ]);
        $delivery = $this->completeDeliveryForReview($order, $manager);
        $this->travelTo(now()->addDay());

        $this->actingAs($finance)
            ->post(route('deliveries.review', $delivery), [
                'status' => Delivery::STATUS_REJECTED,
                'review_note' => 'Ganti foto saat tiba dan perbaiki jumlah bongkar.',
            ])
            ->assertRedirect(route('deliveries.show', $delivery));

        $this->assertSame(Delivery::STATUS_REJECTED, $delivery->fresh()->status);
        $this->assertSame($finance->id, $delivery->fresh()->reviewed_by);
        $this->assertSame('Ganti foto saat tiba dan perbaiki jumlah bongkar.', $delivery->fresh()->review_note);
        $this->assertSame(1, $manager->notifications()->count());

        $arrivalEvidence = $delivery->photoEvidences()
            ->where('evidence_type', 'delivery_arrival')
            ->firstOrFail();
        $originalPhotoPath = $arrivalEvidence->file_path;

        $this->actingAs($manager)
            ->get(route('deliveries.show', $delivery))
            ->assertOk()
            ->assertSeeText('Catatan sebelumnya')
            ->assertSeeText('Ganti foto saat tiba dan perbaiki jumlah bongkar.')
            ->assertSeeText('Foto yang diminta dapat diganti oleh pengunggah awal selama perjalanan menunggu perbaikan.')
            ->assertSeeText('Ganti foto untuk perbaikan yang diminta Keuangan');

        $this->put(route('photo-evidences.update', $arrivalEvidence), [
            'evidence_'.$arrivalEvidence->id => UploadedFile::fake()->image('foto-tiba-koreksi.jpg'),
        ])->assertRedirect();

        $arrivalEvidence->refresh();
        $this->assertNotSame($originalPhotoPath, $arrivalEvidence->file_path);
        $this->assertSame(2, $arrivalEvidence->version);

        $this->post(route('deliveries.resubmit', $delivery), [
            'loaded_quantity' => 11,
            'unloaded_quantity' => 9,
        ])->assertRedirect(route('deliveries.show', $delivery));

        $delivery->refresh();
        $this->assertSame(Delivery::STATUS_AWAITING_REVIEW, $delivery->status);
        $this->assertNull($delivery->review_note);
        $this->assertNull($delivery->reviewed_by);
        $this->assertSame('11.00', $delivery->loaded_quantity);
        $this->assertSame('9.00', $delivery->unloaded_quantity);
        $this->assertSame('9.00', $delivery->billable_quantity);
        $this->assertSame(1350000, $delivery->revenue_amount);
        $this->assertSame(3, $finance->notifications()->count());
        $this->assertDatabaseHas('audit_logs', [
            'auditable_type' => Delivery::class,
            'auditable_id' => $delivery->id,
            'event' => 'delivery.resubmitted',
        ]);

        $this->actingAs($finance)
            ->post(route('deliveries.review', $delivery), [
                'status' => Delivery::STATUS_APPROVED,
            ])
            ->assertRedirect(route('deliveries.show', $delivery));

        $this->assertSame(Delivery::STATUS_APPROVED, $delivery->fresh()->status);
        $this->assertSame(1350000, $delivery->fresh()->revenue_amount);
    }

    public function test_only_finance_can_review_and_return_requires_a_note(): void
    {
        Storage::fake('local');
        $manager = User::factory()->create(['role' => 'operator']);
        $finance = User::factory()->create(['role' => 'finance']);
        $order = DeliveryOrder::factory()->create();
        $delivery = $this->completeDeliveryForReview($order, $manager);

        $this->actingAs($manager)
            ->post(route('deliveries.review', $delivery), [
                'status' => Delivery::STATUS_APPROVED,
            ])
            ->assertForbidden();

        $this->actingAs($finance)
            ->from(route('deliveries.show', $delivery))
            ->post(route('deliveries.review', $delivery), [
                'status' => Delivery::STATUS_REJECTED,
            ])
            ->assertRedirect(route('deliveries.show', $delivery))
            ->assertSessionHasErrors('review_note');

        $this->assertSame(Delivery::STATUS_AWAITING_REVIEW, $delivery->fresh()->status);
        $this->assertNull($delivery->fresh()->reviewed_by);
        $this->assertSame(0, $manager->notifications()->count());
    }

    public function test_order_requires_an_explicit_deposit_percentage_between_zero_and_one_hundred(): void
    {
        $manager = User::factory()->create(['role' => 'operator']);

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

    public function test_starting_a_delivery_requires_ticket_and_departure_evidence(): void
    {
        Storage::fake('local');
        $operator = User::factory()->create(['role' => 'operator']);
        $order = DeliveryOrder::factory()->create();
        $vehicle = Vehicle::factory()->create();

        $this->actingAs($operator)
            ->from(route('deliveries.create'))
            ->post(route('deliveries.store'), [
                'delivery_order_id' => $order->id,
                'vehicle_id' => $vehicle->id,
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
        $vehicle = Vehicle::factory()->create();

        $this->actingAs($operator)
            ->post(route('deliveries.store'), [
                'delivery_order_id' => $order->id,
                'vehicle_id' => $vehicle->id,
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

    public function test_new_deliveries_require_an_active_registered_vehicle(): void
    {
        Storage::fake('local');
        $operator = User::factory()->create(['role' => 'operator']);
        $order = DeliveryOrder::factory()->create();

        $this->actingAs($operator)
            ->post(route('deliveries.store'), [
                'delivery_order_id' => $order->id,
                'driver_name' => 'Manager Lapangan',
                'loaded_quantity' => 12,
                'unloaded_quantity' => 10,
                ...$this->initialDeliveryEvidence(),
            ])
            ->assertSessionHasErrors('vehicle_id');

        $this->assertDatabaseCount('deliveries', 0);
        Storage::disk('local')->assertEmpty();
    }

    public function test_inactive_vehicles_cannot_be_used_to_start_a_delivery(): void
    {
        Storage::fake('local');
        $operator = User::factory()->create(['role' => 'operator']);
        $order = DeliveryOrder::factory()->create();
        $vehicle = Vehicle::factory()->inactive()->create();

        $this->actingAs($operator)
            ->post(route('deliveries.store'), [
                'delivery_order_id' => $order->id,
                'vehicle_id' => $vehicle->id,
                'driver_name' => 'Manager Lapangan',
                'loaded_quantity' => 12,
                'unloaded_quantity' => 10,
                ...$this->initialDeliveryEvidence(),
            ])
            ->assertSessionHasErrors('vehicle_id');

        $this->assertDatabaseCount('deliveries', 0);
        Storage::disk('local')->assertEmpty();
    }

    public function test_delivery_form_explains_when_no_active_vehicle_is_available(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);
        DeliveryOrder::factory()->create();

        $this->actingAs($operator)
            ->get(route('deliveries.create'))
            ->assertOk()
            ->assertSee('Belum ada kendaraan aktif')
            ->assertSee('Tambahkan atau aktifkan kendaraan di menu Kendaraan')
            ->assertSee(route('vehicles.index'))
            ->assertDontSee('name="vehicle_id"', false);
    }

    public function test_delivery_evidence_can_be_submitted_after_midnight(): void
    {
        $this->freezeTime();
        Storage::fake('local');
        $operator = User::factory()->create(['role' => 'operator']);
        $order = DeliveryOrder::factory()->create();
        $vehicle = Vehicle::factory()->create([
            'vehicle_type' => Delivery::VEHICLE_COLT_DIESEL,
            'plate_number' => 'B 5678 CD',
        ]);
        $startedAt = now();

        $this->actingAs($operator)
            ->get(route('deliveries.create'))
            ->assertOk()
            ->assertDontSee('name="delivery_date"', false);

        $this->post(route('deliveries.store'), [
            'delivery_order_id' => $order->id,
            'vehicle_id' => $vehicle->id,
            'driver_name' => 'Manager Lapangan',
            'loaded_quantity' => 12,
            'unloaded_quantity' => 10,
            ...$this->initialDeliveryEvidence(),
        ])->assertRedirect(route('deliveries.index'));

        $delivery = Delivery::query()->sole();
        $this->assertSame($vehicle->id, $delivery->vehicle_id);
        $this->assertSame('B 5678 CD', $delivery->vehicle_plate);
        $this->travelTo($startedAt->copy()->addDay());

        $this->post(route('deliveries.complete', $delivery), [
            'arrival_evidence' => UploadedFile::fake()->image('saat-tiba.jpg'),
            'unloading_evidence' => UploadedFile::fake()->image('setelah-bongkar.jpg'),
        ])->assertRedirect(route('deliveries.index'));

        $delivery->refresh();
        $this->assertSame($startedAt->toDateString(), $delivery->delivery_date->toDateString());
        $this->assertSame($startedAt->copy()->addDay()->format('Y-m-d H:i'), $delivery->arrival_evidence_captured_at->format('Y-m-d H:i'));
        $this->assertSame($startedAt->copy()->addDay()->format('Y-m-d H:i'), $delivery->unloading_evidence_captured_at->format('Y-m-d H:i'));
        $this->assertSame(Delivery::STATUS_AWAITING_REVIEW, $delivery->status);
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

        $this->get(route('deliveries.show', $delivery))
            ->assertNotFound();

        $this->actingAs($finance)
            ->get(route('deliveries.evidence', ['delivery' => $delivery, 'evidenceType' => 'ticket']))
            ->assertOk();
    }

    public function test_manager_replaces_own_delivery_photo_on_the_same_day_and_finance_sees_latest_upload(): void
    {
        $this->travelTo('2026-12-14 12:00:00');
        Storage::fake('local');
        $manager = User::factory()->create(['name' => 'Manager Lapangan', 'role' => 'operator']);
        $finance = User::factory()->create(['role' => 'finance']);
        $delivery = Delivery::factory()->for(DeliveryOrder::factory(), 'order')->create([
            'submitted_by' => $manager->id,
            'status' => Delivery::STATUS_APPROVED,
            'delivery_date' => today()->subDay(),
        ]);
        $previousUpload = now()->subHour();
        $previousPath = UploadedFile::fake()
            ->image('foto-lama.jpg')
            ->store('deliveries/'.$delivery->id, 'local');
        $delivery->update([
            'ticket_evidence_path' => $previousPath,
            'ticket_evidence_captured_at' => $previousUpload,
        ]);

        $this->actingAs($manager)
            ->get(route('deliveries.show', $delivery))
            ->assertOk()
            ->assertSee('data-evidence-dialog', false)
            ->assertSee('data-evidence-preview', false)
            ->assertSee('Ganti foto hari ini')
            ->assertDontSee('target="_blank"', false);

        $this->put(route('deliveries.evidence.update', [
            'delivery' => $delivery,
            'evidenceType' => 'ticket',
        ]), [
            'evidence' => UploadedFile::fake()->image('foto-baru.jpg'),
        ])->assertRedirect(route('deliveries.show', $delivery));

        $delivery->refresh();
        $this->assertNotSame($previousPath, $delivery->ticket_evidence_path);
        $this->assertSame(now()->toIso8601String(), $delivery->ticket_evidence_captured_at->toIso8601String());
        Storage::disk('local')->assertMissing($previousPath);
        Storage::disk('local')->assertExists($delivery->ticket_evidence_path);

        $auditLog = AuditLog::query()->where('event', 'delivery.evidence_updated')->sole();
        $this->assertSame($manager->id, $auditLog->actor_id);
        $this->assertSame('ticket', $auditLog->changes['evidence_type']['new']);
        $this->assertSame($previousUpload->toIso8601String(), $auditLog->changes['previous_uploaded_at']['old']);
        $this->assertSame(now()->toIso8601String(), $auditLog->changes['uploaded_at']['new']);
        $financeNotification = $finance->notifications()->sole();
        $this->assertSame('audit_activity', $financeNotification->data['subject']);
        $this->assertSame($auditLog->id, $financeNotification->data['subject_id']);
        $this->assertSame('Foto bukti perjalanan diperbarui', $financeNotification->data['title']);
        $this->assertStringNotContainsString('B 1234', $financeNotification->data['message']);

        $firstReplacementPath = $delivery->ticket_evidence_path;
        $this->put(route('deliveries.evidence.update', [
            'delivery' => $delivery,
            'evidenceType' => 'ticket',
        ]), [
            'evidence' => UploadedFile::fake()->image('foto-terbaru.jpg'),
        ])->assertRedirect(route('deliveries.show', $delivery));

        $delivery->refresh();
        $latestAuditLog = AuditLog::query()->where('event', 'delivery.evidence_updated')->latest('id')->firstOrFail();
        $this->assertNotSame($firstReplacementPath, $delivery->ticket_evidence_path);
        $this->assertGreaterThan($auditLog->id, $latestAuditLog->id);
        $this->assertSame(2, $finance->notifications()->count());
        Storage::disk('local')->assertMissing($firstReplacementPath);
        Storage::disk('local')->assertExists($delivery->ticket_evidence_path);

        $this->actingAs($finance)
            ->get(route('deliveries.show', $delivery))
            ->assertOk()
            ->assertSee('Unggah terakhir:')
            ->assertSee('Manager Lapangan')
            ->assertSee('Mode lihat saja')
            ->assertDontSee('Pilih foto pengganti');

        $this->get(route('deliveries.evidence-status', $delivery))
            ->assertOk()
            ->assertJsonPath('evidence.ticket.uploaded_by', 'Manager Lapangan')
            ->assertJsonPath('evidence.ticket.uploaded_at', now()->toIso8601String())
            ->assertJsonPath('evidence.ticket.version', $latestAuditLog->id)
            ->assertJsonPath(
                'evidence.ticket.url',
                route('deliveries.evidence', [
                    'delivery' => $delivery,
                    'evidenceType' => 'ticket',
                    'v' => $latestAuditLog->id,
                ]),
            );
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

    public function test_manager_cannot_replace_delivery_photo_after_first_upload_day(): void
    {
        $this->freezeTime();
        Storage::fake('local');
        $manager = User::factory()->create(['role' => 'operator']);
        $delivery = Delivery::factory()->for(DeliveryOrder::factory(), 'order')->create([
            'submitted_by' => $manager->id,
            'delivery_date' => today(),
        ]);
        $previousPath = UploadedFile::fake()
            ->image('foto-lama.jpg')
            ->store('deliveries/'.$delivery->id, 'local');
        $delivery->update(['ticket_evidence_path' => $previousPath]);
        $this->travelTo(now()->addDay());

        $this->actingAs($manager)
            ->get(route('deliveries.show', $delivery))
            ->assertOk()
            ->assertSee('Foto hanya dapat diganti pada hari pertama diunggah')
            ->assertDontSee('Ganti foto hari ini');

        $this->actingAs($manager)
            ->from(route('deliveries.show', $delivery))
            ->put(route('deliveries.evidence.update', [
                'delivery' => $delivery,
                'evidenceType' => 'ticket',
            ]), [
                'evidence' => UploadedFile::fake()->image('foto-terlambat.jpg'),
            ])
            ->assertRedirect(route('deliveries.show', $delivery))
            ->assertSessionHasErrors([
                'evidence' => 'Foto hanya dapat diganti pada tanggal pertama foto tersebut diunggah.',
            ]);

        $this->assertSame($previousPath, $delivery->fresh()->ticket_evidence_path);
        Storage::disk('local')->assertExists($previousPath);
        $this->assertDatabaseMissing('audit_logs', ['event' => 'delivery.evidence_updated']);
    }

    public function test_manager_cannot_replace_delivery_photo_with_a_non_image_file(): void
    {
        Storage::fake('local');
        $manager = User::factory()->create(['role' => 'operator']);
        $delivery = Delivery::factory()->for(DeliveryOrder::factory(), 'order')->create([
            'submitted_by' => $manager->id,
            'delivery_date' => today(),
        ]);
        $previousPath = UploadedFile::fake()
            ->image('foto-lama.jpg')
            ->store('deliveries/'.$delivery->id, 'local');
        $delivery->update(['ticket_evidence_path' => $previousPath]);

        $this->actingAs($manager)
            ->from(route('deliveries.show', $delivery))
            ->put(route('deliveries.evidence.update', [
                'delivery' => $delivery,
                'evidenceType' => 'ticket',
            ]), [
                'evidence' => UploadedFile::fake()->create('dokumen.pdf', 20, 'application/pdf'),
            ])
            ->assertRedirect(route('deliveries.show', $delivery))
            ->assertSessionHasErrors([
                'evidence' => 'File pengganti harus berupa foto.',
            ]);

        $this->assertSame($previousPath, $delivery->fresh()->ticket_evidence_path);
        Storage::disk('local')->assertExists($previousPath);
        $this->assertDatabaseMissing('audit_logs', ['event' => 'delivery.evidence_updated']);
    }

    public function test_only_the_submitting_manager_can_replace_a_delivery_photo(): void
    {
        Storage::fake('local');
        $manager = User::factory()->create(['role' => 'operator']);
        $otherManager = User::factory()->create(['role' => 'operator']);
        $finance = User::factory()->create(['role' => 'finance']);
        $delivery = Delivery::factory()->for(DeliveryOrder::factory(), 'order')->create([
            'submitted_by' => $manager->id,
            'delivery_date' => today(),
        ]);
        $previousPath = UploadedFile::fake()
            ->image('foto-lama.jpg')
            ->store('deliveries/'.$delivery->id, 'local');
        $delivery->update(['ticket_evidence_path' => $previousPath]);

        $this->actingAs($otherManager)
            ->put(route('deliveries.evidence.update', [
                'delivery' => $delivery,
                'evidenceType' => 'ticket',
            ]), [
                'evidence' => UploadedFile::fake()->image('foto-manager-lain.jpg'),
            ])
            ->assertNotFound();

        $this->actingAs($finance)
            ->put(route('deliveries.evidence.update', [
                'delivery' => $delivery,
                'evidenceType' => 'ticket',
            ]), [
                'evidence' => UploadedFile::fake()->image('foto-keuangan.jpg'),
            ])
            ->assertForbidden();

        $this->assertSame($previousPath, $delivery->fresh()->ticket_evidence_path);
        Storage::disk('local')->assertExists($previousPath);
        $this->assertDatabaseMissing('audit_logs', ['event' => 'delivery.evidence_updated']);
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

        $this->get(route('deliveries.index', ['status' => Delivery::STATUS_IN_PROGRESS]))
            ->assertSessionHasErrors('status');

        $this->get(route('deliveries.show', $delivery))
            ->assertNotFound();

        $this->get(route('delivery-orders.show', $delivery->order))
            ->assertOk()
            ->assertDontSeeText('B 9921 TEST');

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee('B 9921 TEST');

        $this->get(route('audit-logs.index'))
            ->assertOk()
            ->assertDontSee('Perjalanan muat-bongkar dimulai');

        $this->get(route('deliveries.evidence', ['delivery' => $delivery, 'evidenceType' => 'ticket']))
            ->assertNotFound();
    }

    public function test_delivery_index_guides_and_filters_by_status_shortcut(): void
    {
        $manager = User::factory()->create(['role' => 'operator']);
        $order = DeliveryOrder::factory()->create();
        Delivery::factory()->for($order, 'order')->create([
            'submitted_by' => $manager->id,
            'status' => Delivery::STATUS_IN_PROGRESS,
        ]);
        Delivery::factory()->for($order, 'order')->create([
            'submitted_by' => $manager->id,
            'status' => Delivery::STATUS_AWAITING_REVIEW,
        ]);
        Delivery::factory()->for($order, 'order')->create([
            'submitted_by' => $manager->id,
            'status' => Delivery::STATUS_APPROVED,
        ]);

        $this->actingAs($manager)
            ->get(route('deliveries.index'))
            ->assertOk()
            ->assertSeeText('Cara memakai Muat & bongkar')
            ->assertSeeText('Shortcut perjalanan')
            ->assertViewHas('statusCounts', fn (array $counts): bool => $counts['all'] === 3
                && $counts['in_progress'] === 1
                && $counts['awaiting_review'] === 1
                && $counts['approved'] === 1);

        $this->get(route('deliveries.index', ['status' => Delivery::STATUS_AWAITING_REVIEW]))
            ->assertOk()
            ->assertViewHas('deliveries', fn ($deliveries): bool => $deliveries->total() === 1);

        $this->get(route('deliveries.index', ['status' => 'invalid']))
            ->assertSessionHasErrors('status');
    }

    public function test_delivery_cannot_finish_without_both_final_photos_or_finish_twice(): void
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
            ->assertSessionHasErrors('arrival_evidence');

        $this->post(route('deliveries.complete', $delivery), [
            'arrival_evidence' => UploadedFile::fake()->image('saat-tiba.jpg'),
        ])->assertSessionHasErrors('unloading_evidence');

        $this->post(route('deliveries.complete', $delivery), [
            'arrival_evidence' => UploadedFile::fake()->image('saat-tiba.jpg'),
            'unloading_evidence' => UploadedFile::fake()->image('setelah-bongkar.jpg'),
        ])->assertRedirect(route('deliveries.index'));

        $this->post(route('deliveries.complete', $delivery), [
            'arrival_evidence' => UploadedFile::fake()->image('saat-tiba-lagi.jpg'),
            'unloading_evidence' => UploadedFile::fake()->image('setelah-bongkar-lagi.jpg'),
        ])->assertStatus(409);

        $this->assertSame(Delivery::STATUS_AWAITING_REVIEW, $delivery->fresh()->status);
        $this->assertNotNull($delivery->fresh()->unloading_evidence_path);
    }

    public function test_manager_can_finish_a_legacy_in_progress_delivery_that_already_has_an_arrival_photo(): void
    {
        $this->freezeTime();
        Storage::fake('local');
        $manager = User::factory()->create(['role' => 'operator']);
        $delivery = Delivery::factory()->for(DeliveryOrder::factory(), 'order')->create([
            'submitted_by' => $manager->id,
            'status' => Delivery::STATUS_IN_PROGRESS,
        ]);
        $arrivalPath = UploadedFile::fake()
            ->image('saat-tiba.jpg')
            ->store('deliveries/'.$delivery->id, 'local');
        $arrivalCapturedAt = now()->subHour();
        $delivery->update([
            'arrival_evidence_path' => $arrivalPath,
            'arrival_evidence_captured_at' => $arrivalCapturedAt,
        ]);

        $this->actingAs($manager)
            ->get(route('deliveries.show', $delivery))
            ->assertOk()
            ->assertSee('Foto saat tiba sudah tercatat.')
            ->assertDontSee('name="arrival_evidence"', false)
            ->assertSee('name="unloading_evidence"', false);

        $this->post(route('deliveries.complete', $delivery), [
            'unloading_evidence' => UploadedFile::fake()->image('setelah-bongkar.jpg'),
        ])->assertRedirect(route('deliveries.index'));

        $this->assertSame(Delivery::STATUS_AWAITING_REVIEW, $delivery->fresh()->status);
        $this->assertSame($arrivalPath, $delivery->fresh()->arrival_evidence_path);
        $this->assertSame($arrivalCapturedAt->toIso8601String(), $delivery->fresh()->arrival_evidence_captured_at->toIso8601String());
    }

    public function test_manager_can_finalize_an_old_pending_delivery_without_reuploading_photos(): void
    {
        Storage::fake('local');
        $manager = User::factory()->create(['role' => 'operator']);
        $finance = User::factory()->create(['role' => 'finance']);
        $order = DeliveryOrder::factory()->create();
        $delivery = Delivery::factory()->for($order, 'order')->create([
            'submitted_by' => $manager->id,
            'status' => Delivery::STATUS_PENDING,
        ]);
        $evidencePaths = [];

        foreach (['ticket', 'departure', 'arrival', 'unloading'] as $evidenceType) {
            $evidencePaths[$evidenceType.'_evidence_path'] = UploadedFile::fake()
                ->image($evidenceType.'.jpg')
                ->store('deliveries/'.$delivery->id, 'local');
        }

        $delivery->update($evidencePaths);

        $this->actingAs($manager)
            ->get(route('deliveries.show', $delivery))
            ->assertOk()
            ->assertSee('Selesaikan catatan lama');

        $this->actingAs($finance)
            ->post(route('deliveries.legacy-complete', $delivery))
            ->assertForbidden();

        $this->actingAs($manager)
            ->post(route('deliveries.legacy-complete', $delivery))
            ->assertRedirect(route('deliveries.index'));

        $this->assertSame(Delivery::STATUS_AWAITING_REVIEW, $delivery->fresh()->status);
        $this->assertSame('10.00', $delivery->fresh()->billable_quantity);
        $this->assertSame(1500000, $delivery->fresh()->revenue_amount);
        $this->assertSame(1, $finance->notifications()->count());
    }

    public function test_delivery_completion_notifies_finance_with_photo_only_details(): void
    {
        $this->freezeTime();
        Storage::fake('local');
        $operator = User::factory()->create(['name' => 'Operator Lapangan', 'role' => 'operator']);
        $finance = User::factory()->create(['role' => 'finance']);
        $director = User::factory()->create(['role' => 'owner']);
        $inactiveFinance = User::factory()->create(['role' => 'finance', 'is_active' => false]);
        $order = DeliveryOrder::factory()->create();
        $vehicle = Vehicle::factory()->create([
            'vehicle_type' => Delivery::VEHICLE_COLT_DIESEL,
            'plate_number' => 'B 1234 XYZ',
        ]);

        $this->actingAs($operator)
            ->post(route('deliveries.store'), [
                'delivery_order_id' => $order->id,
                'vehicle_id' => $vehicle->id,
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
        $this->post(route('deliveries.complete', $delivery), [
            'arrival_evidence' => UploadedFile::fake()->image('saat-tiba.jpg'),
            'unloading_evidence' => UploadedFile::fake()->image('setelah-bongkar.jpg'),
        ])->assertRedirect(route('deliveries.index'));

        $financeNotification = $finance->notifications()->sole();
        $this->assertSame(0, $director->notifications()->count());
        $this->assertSame(0, $inactiveFinance->notifications()->count());
        $this->assertSame('delivery', $financeNotification->data['subject']);
        $this->assertSame($delivery->id, $financeNotification->data['subject_id']);
        $this->assertSame(Delivery::STATUS_AWAITING_REVIEW, $financeNotification->data['status']);
        $this->assertSame('Pendapatan perjalanan perlu diverifikasi', $financeNotification->data['title']);
        $this->assertStringNotContainsString('B 1234 XYZ', $financeNotification->data['message']);
        $this->assertSame(0, $operator->notifications()->count());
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

    public function test_manual_trigger_uses_the_quantity_confirmed_by_manager(): void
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
        Storage::fake('local');
        $manager = User::factory()->create(['role' => 'operator']);
        $order = DeliveryOrder::factory()->create([
            'revenue_trigger' => DeliveryOrder::BILLING_MANUAL,
        ]);
        $delivery = Delivery::factory()->for($order, 'order')->create([
            'submitted_by' => $manager->id,
            'revenue_trigger' => DeliveryOrder::BILLING_MANUAL,
            'unloaded_quantity' => 10,
            'status' => Delivery::STATUS_IN_PROGRESS,
        ]);

        $this->actingAs($manager)
            ->post(route('deliveries.complete', $delivery), [
                ...$this->finalDeliveryEvidence(),
                'billable_quantity' => 10.01,
            ])
            ->assertSessionHasErrors('billable_quantity');

        $this->assertSame(Delivery::STATUS_IN_PROGRESS, $delivery->fresh()->status);
    }

    public function test_delivery_completion_cannot_exceed_the_remaining_order_quantity(): void
    {
        Storage::fake('local');
        $manager = User::factory()->create(['role' => 'operator']);
        $order = DeliveryOrder::factory()->create(['ordered_quantity' => 10]);
        Delivery::factory()->for($order, 'order')->create([
            'status' => Delivery::STATUS_APPROVED,
            'billable_quantity' => 8,
            'revenue_amount' => 1200000,
        ]);
        $delivery = Delivery::factory()->for($order, 'order')->create([
            'submitted_by' => $manager->id,
            'unloaded_quantity' => 3,
            'revenue_trigger' => DeliveryOrder::BILLING_ACCEPTED_UNLOAD,
            'status' => Delivery::STATUS_IN_PROGRESS,
        ]);

        $this->actingAs($manager)
            ->post(route('deliveries.complete', $delivery), $this->finalDeliveryEvidence())
            ->assertSessionHasErrors('delivery_order_id');

        $this->assertSame(Delivery::STATUS_IN_PROGRESS, $delivery->fresh()->status);
        $this->assertSame(0, $delivery->fresh()->revenue_amount);

        Vehicle::factory()->create();

        $this->get(route('deliveries.create'))
            ->assertOk()
            ->assertSeeText('sisa 2,00 ton');
    }

    public function test_finance_records_payments_but_cannot_manage_orders_or_submit_field_deliveries(): void
    {
        $finance = User::factory()->create(['role' => 'finance']);
        $manager = User::factory()->create(['role' => 'operator']);
        $order = DeliveryOrder::factory()->create([
            'ordered_quantity' => 10,
            'unit_price' => 100,
            'deposit_percentage' => 100,
        ]);

        $this->actingAs($finance)
            ->get(route('delivery-orders.index'))
            ->assertOk();

        $this->get(route('delivery-orders.create'))
            ->assertForbidden();

        $this->post(route('delivery-order-payments.store', $order), [
            'payment_date' => today()->toDateString(),
            'amount' => 1000,
            'payment_method' => DeliveryOrderPayment::METHOD_TRANSFER,
            'payment_evidence' => UploadedFile::fake()->image('deposit.png'),
        ])->assertRedirect(route('delivery-orders.show', $order));

        $this->get(route('deliveries.create'))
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

        $this->actingAs($manager)
            ->get(route('delivery-orders.create'))
            ->assertOk();

        $this->post(route('delivery-orders.store'), [
            'customer_name' => 'Pesanan Manager',
            'material_name' => 'Batu split',
            'order_date' => today()->toDateString(),
            'ordered_quantity' => 10,
            'quantity_unit' => DeliveryOrder::UNIT_TON,
            'unit_price' => 100,
            'deposit_percentage' => 100,
            'revenue_trigger' => DeliveryOrder::BILLING_ACCEPTED_UNLOAD,
        ])->assertRedirect();

        $this->post(route('delivery-order-payments.store', $order), [
            'payment_date' => today()->toDateString(),
            'amount' => 1,
            'payment_method' => DeliveryOrderPayment::METHOD_TRANSFER,
            'payment_evidence' => UploadedFile::fake()->image('manager-payment.png'),
        ])
            ->assertForbidden();

        $this->assertDatabaseHas('delivery_order_payments', [
            'delivery_order_id' => $order->id,
            'recorded_by' => $finance->id,
            'amount' => 1000,
        ]);
        $this->assertDatabaseCount('deliveries', 0);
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
            ->assertOk()
            ->assertDontSee('name="amount"', false)
            ->assertDontSee('name="payment_method"', false)
            ->assertDontSee('name="payment_reference"', false);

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
            ->assertNotFound();
        $this->actingAs($owner)
            ->get(route('delivery-order-payments.evidence', $paymentRecord))
            ->assertNotFound();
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

    public function test_manager_must_record_agreed_deposit_before_starting_a_delivery(): void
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
        $vehicle = Vehicle::factory()->create();
        $deliveryPayload = [
            'delivery_order_id' => $order->id,
            'vehicle_id' => $vehicle->id,
            'driver_name' => 'Sopir Lapangan',
            'loaded_quantity' => 10,
            'unloaded_quantity' => 10,
            ...$this->initialDeliveryEvidence(),
        ];

        $this->actingAs($manager)
            ->get(route('deliveries.create'))
            ->assertOk()
            ->assertSeeText('DP untuk 1 pesanan belum terpenuhi')
            ->assertDontSeeText($order->orderNumber());

        $this->post(route('deliveries.store'), $deliveryPayload)
            ->assertSessionHasErrors([
                'delivery_order_id' => 'DP pesanan belum terpenuhi. Catat penerimaan DP beserta foto bukti sebelum memulai perjalanan.',
            ]);

        $this->assertDatabaseCount('deliveries', 0);

        $this->post(route('delivery-order-payments.store', $order), [
            'payment_date' => today()->toDateString(),
            'amount' => 450000,
            'payment_method' => DeliveryOrderPayment::METHOD_TRANSFER,
            'payment_evidence' => UploadedFile::fake()->image('deposit.png'),
        ])->assertForbidden();

        $this->actingAs($finance)
            ->post(route('delivery-order-payments.store', $order), [
                'payment_date' => today()->toDateString(),
                'amount' => 450000,
                'payment_method' => DeliveryOrderPayment::METHOD_TRANSFER,
                'payment_evidence' => UploadedFile::fake()->image('deposit.png'),
            ])->assertRedirect(route('delivery-orders.show', $order));

        $this->actingAs($manager);
        $this->post(route('deliveries.store'), $deliveryPayload)
            ->assertRedirect(route('deliveries.index'));

        $this->assertDatabaseHas('deliveries', [
            'delivery_order_id' => $order->id,
            'status' => Delivery::STATUS_IN_PROGRESS,
        ]);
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

    public function test_full_upfront_payment_allows_dispatch_without_recognizing_sales_early(): void
    {
        $this->freezeTime();
        Storage::fake('local');
        $finance = User::factory()->create(['role' => 'finance']);
        $manager = User::factory()->create(['role' => 'operator']);
        $order = DeliveryOrder::factory()->create([
            'ordered_quantity' => 10,
            'unit_price' => 150000,
            'deposit_percentage' => 100,
        ]);
        $vehicle = Vehicle::factory()->create();

        $this->actingAs($finance)
            ->get(route('delivery-orders.show', $order))
            ->assertOk()
            ->assertViewHas('approvedRevenue', 0)
            ->assertViewHas('outstandingAmount', 1500000);

        $this->post(route('delivery-order-payments.store', $order), [
            'payment_date' => today()->toDateString(),
            'amount' => 1500000,
            'payment_method' => DeliveryOrderPayment::METHOD_TRANSFER,
            'payment_evidence' => UploadedFile::fake()->image('full-payment.png'),
        ])->assertRedirect(route('delivery-orders.show', $order));

        $this->get(route('delivery-orders.show', $order))
            ->assertOk()
            ->assertViewHas('approvedRevenue', 0)
            ->assertViewHas('receivedAmount', 1500000)
            ->assertViewHas('outstandingAmount', 0);

        $this->actingAs($manager)
            ->get(route('delivery-orders.show', $order))
            ->assertOk()
            ->assertViewHas('canStartDelivery', true)
            ->assertViewHas('receivedAmount', null)
            ->assertDontSeeText('Diterima Rp 1.500.000');

        $this->post(route('deliveries.store'), [
            'delivery_order_id' => $order->id,
            'vehicle_id' => $vehicle->id,
            'driver_name' => 'Sopir Lapangan',
            'loaded_quantity' => 10,
            'unloaded_quantity' => 10,
            ...$this->initialDeliveryEvidence(),
        ])->assertRedirect(route('deliveries.index'));

        $this->assertDatabaseHas('deliveries', [
            'delivery_order_id' => $order->id,
            'status' => Delivery::STATUS_IN_PROGRESS,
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
            ->assertSeeText('900.000')
            ->assertSeeText('500.000')
            ->assertDontSeeText('Unit aktif');

        $this->get(route('reports.index'))->assertOk();
    }

    public function test_manager_order_pages_hide_financials_and_keep_manual_completion_fields(): void
    {
        $this->freezeTime();
        $finance = User::factory()->create(['role' => 'finance']);
        $manager = User::factory()->create(['role' => 'operator']);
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
            'submitted_by' => $manager->id,
            'revenue_trigger' => DeliveryOrder::BILLING_MANUAL,
            'status' => Delivery::STATUS_IN_PROGRESS,
        ]);

        $this->actingAs($manager)
            ->get(route('delivery-orders.index'))
            ->assertOk()
            ->assertSeeText('Pelanggan Aktif')
            ->assertSeeText('Pelanggan Manual')
            ->assertSeeText('Tarif')
            ->assertSeeText('DP disepakati')
            ->assertSeeText('Status DP')
            ->assertDontSeeText('1.500.000');

        $this->get(route('delivery-orders.show', $approvedOrder))
            ->assertOk()
            ->assertDontSeeText('Penerimaan pembayaran')
            ->assertDontSeeText('500.000');

        $this->get(route('deliveries.show', $manualOrder->deliveries()->firstOrFail()))
            ->assertOk()
            ->assertSeeText('Lengkapi foto tiba dan serah-terima')
            ->assertSee('name="billable_quantity"', false);

        $this->actingAs($finance)
            ->get(route('delivery-orders.index'))
            ->assertOk()
            ->assertSeeText('1.500.000')
            ->assertSeeText('500.000');

        $this->get(route('deliveries.index'))
            ->assertOk()
            ->assertDontSee('Pelanggan Manual')
            ->assertDontSee('name="billable_quantity"', false);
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
        Storage::fake('local');
        $manager = User::factory()->create(['role' => 'operator']);
        $order = DeliveryOrder::factory()->create([
            'revenue_trigger' => $revenueTrigger,
            'unit_price' => 150000,
        ]);
        $delivery = Delivery::factory()->for($order, 'order')->create([
            'submitted_by' => $manager->id,
            'loaded_quantity' => 12,
            'unloaded_quantity' => 10,
            'revenue_trigger' => $revenueTrigger,
            'unit_price' => 150000,
            'status' => Delivery::STATUS_IN_PROGRESS,
        ]);

        $this->actingAs($manager)
            ->post(route('deliveries.complete', $delivery), [
                ...$this->finalDeliveryEvidence(),
                ...($manualQuantity === null ? [] : ['billable_quantity' => $manualQuantity]),
            ])
            ->assertRedirect(route('deliveries.index'));

        $this->assertSame(Delivery::STATUS_AWAITING_REVIEW, $delivery->fresh()->status);
        $this->assertSame($expectedQuantity, $delivery->fresh()->billable_quantity);
        $this->assertSame($expectedRevenue, $delivery->fresh()->revenue_amount);
    }

    private function completeDeliveryForReview(DeliveryOrder $order, User $manager): Delivery
    {
        $vehicle = Vehicle::factory()->create();

        $this->actingAs($manager)
            ->post(route('deliveries.store'), [
                'delivery_order_id' => $order->id,
                'vehicle_id' => $vehicle->id,
                'driver_name' => 'Sopir Lapangan',
                'loaded_quantity' => 12,
                'unloaded_quantity' => 10,
                ...$this->initialDeliveryEvidence(),
            ])
            ->assertRedirect(route('deliveries.index'));

        $delivery = Delivery::query()->latest('id')->firstOrFail();

        $this->post(route('deliveries.complete', $delivery), $this->finalDeliveryEvidence())
            ->assertRedirect(route('deliveries.index'));

        return $delivery->fresh();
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

    /**
     * @return array<string, UploadedFile>
     */
    private function finalDeliveryEvidence(): array
    {
        return [
            'arrival_evidence' => UploadedFile::fake()->image('saat-tiba.jpg'),
            'unloading_evidence' => UploadedFile::fake()->image('setelah-bongkar.jpg'),
        ];
    }
}
