<?php

namespace Tests\Feature;

use App\Models\CustomerInvoice;
use App\Models\CustomerInvoicePayment;
use App\Models\CustomerInvoicePaymentAllocation;
use App\Models\Delivery;
use App\Models\DeliveryOrder;
use App\Models\DeliveryOrderPayment;
use App\Models\User;
use App\Models\VehicleRate;
use App\Models\VehicleVisit;
use App\Services\LedgerEntryService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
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

        $this->get(route('customer-invoices.index', [
            'customer' => 'PT Belum Dibayar',
            'date_from' => today()->subDays(7)->toDateString(),
            'date_to' => today()->toDateString(),
            'status' => 'unpaid',
            'sort' => 'oldest',
        ]))
            ->assertOk()
            ->assertSeeText('PT Belum Dibayar')
            ->assertSeeText('Belum lunas');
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
            ->assertSeeText('Download PDF / Cetak');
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
            ->assertSee('data-delivery-amount="1000000"', false)
            ->assertSee('name="paper_size"', false)
            ->assertSee('name="recipient_label"', false)
            ->assertSee('data-invoice-preview-recipient-label', false);

        $this->post(route('customer-invoices.store'), [
            'delivery_order_id' => $order->id,
            'invoice_date' => today()->toDateString(),
            'paper_size' => 'letter',
            'recipient_label' => 'bill_to',
            'delivery_ids' => [$firstDelivery->id, $secondDelivery->id],
        ])->assertRedirect();

        $invoice = CustomerInvoice::query()->sole();
        $this->assertDatabaseHas('customer_invoices', [
            'id' => $invoice->id,
            'delivery_order_id' => $order->id,
            'paper_size' => 'letter',
            'recipient_label' => 'bill_to',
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
            ->assertSeeText('Bill To')
            ->assertSeeText('Ukuran cetak: Letter')
            ->assertSee('size: Letter portrait', false)
            ->assertSee('data-paper-size="letter"', false)
            ->assertSee('data-invoice-print', false);
    }

    public function test_finance_can_create_a_manual_invoice_without_a_delivery_order(): void
    {
        $this->freezeTime();
        $finance = User::factory()->create(['role' => 'finance']);

        $response = $this->actingAs($finance)
            ->get(route('customer-invoices.create', ['source' => 'manual']))
            ->assertOk();

        $response
            ->assertSeeText('Manual / lainnya')
            ->assertSee('data-manual-invoice-form', false)
            ->assertSee('data-manual-invoice-row-template', false)
            ->assertSee('manual-invoice-editor-layout', false)
            ->assertSeeText('LIVE PREVIEW')
            ->assertSee('data-manual-preview-lines', false)
            ->assertSee('data-manual-invoice-paper', false)
            ->assertSee('data-invoice-print', false)
            ->assertSeeText('Cetak / Simpan PDF')
            ->assertSee('A5 · 148', false)
            ->assertSee('name="recipient_label"', false)
            ->assertSee('data-manual-preview-recipient-label', false)
            ->assertSee('value="tagihan_untuk" selected', false)
            ->assertSee('name="customer_email"', false)
            ->assertSee('name="customer_phone"', false)
            ->assertSee('name="customer_reference"', false)
            ->assertSee('name="payment_terms"', false)
            ->assertSee('name="notes"', false);

        $document = new \DOMDocument;
        $previousLibxmlErrorSetting = libxml_use_internal_errors(true);
        $document->loadHTML($response->getContent());
        libxml_clear_errors();
        libxml_use_internal_errors($previousLibxmlErrorSetting);
        $xpath = new \DOMXPath($document);

        $this->assertSame(1, $xpath->query(
            '//*[@data-manual-invoice-form]//*[contains(concat(" ", normalize-space(@class), " "), " manual-invoice-editor-fields ") and .//*[contains(concat(" ", normalize-space(@class), " "), " manual-invoice-items ")] and .//*[contains(concat(" ", normalize-space(@class), " "), " manual-invoice-notes ")]]'
        )->length);

        $this->post(route('customer-invoices.store'), [
            'source' => 'manual',
            'invoice_date' => today()->toDateString(),
            'due_date' => today()->addDays(14)->toDateString(),
            'paper_size' => 'a5',
            'recipient_label' => 'kepada_yth',
            'customer_name' => 'PT Jasa Tambang',
            'customer_address' => 'Jalan Tambang 12',
            'customer_email' => 'tagihan@jasatambang.test',
            'customer_phone' => '+62 812 3456 7890',
            'customer_reference' => 'PO-INV-2026-01',
            'payment_terms' => 'Pembayaran 14 hari setelah invoice diterbitkan.',
            'notes' => 'Mohon cantumkan nomor invoice saat transfer.',
            'items' => [
                [
                    'description' => 'Sewa excavator',
                    'quantity' => '2.50',
                    'unit' => 'jam',
                    'unit_price' => 1500000,
                ],
                [
                    'description' => 'Mobilisasi alat',
                    'quantity' => '1',
                    'unit' => 'kali',
                    'unit_price' => 2500000,
                ],
            ],
        ])->assertRedirect();

        $invoice = CustomerInvoice::query()->sole();
        $this->assertDatabaseHas('customer_invoices', [
            'id' => $invoice->id,
            'delivery_order_id' => null,
            'customer_name' => 'PT Jasa Tambang',
            'customer_address' => 'Jalan Tambang 12',
            'customer_email' => 'tagihan@jasatambang.test',
            'customer_phone' => '+62 812 3456 7890',
            'customer_reference' => 'PO-INV-2026-01',
            'payment_terms' => 'Pembayaran 14 hari setelah invoice diterbitkan.',
            'notes' => 'Mohon cantumkan nomor invoice saat transfer.',
            'paper_size' => 'a5',
            'recipient_label' => 'kepada_yth',
            'created_by' => $finance->id,
        ]);
        $this->assertSame(today()->addDays(14)->toDateString(), $invoice->fresh()->due_date->toDateString());
        $this->get(route('customer-invoices.show', $invoice))
            ->assertOk()
            ->assertSeeText('Kepada Yth.');
        $this->assertDatabaseHas('customer_invoice_lines', [
            'customer_invoice_id' => $invoice->id,
            'delivery_id' => null,
            'description' => 'Sewa excavator',
            'billable_quantity' => '2.50',
            'quantity_unit' => 'jam',
            'unit_price' => 1500000,
            'amount' => 3750000,
        ]);
        $this->assertDatabaseHas('customer_invoice_lines', [
            'customer_invoice_id' => $invoice->id,
            'description' => 'Mobilisasi alat',
            'amount' => 2500000,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'customer_invoice.created',
            'auditable_type' => CustomerInvoice::class,
            'auditable_id' => $invoice->id,
        ]);

        $this->get(route('customer-invoices.show', $invoice))
            ->assertOk()
            ->assertSeeText('PT Jasa Tambang')
            ->assertSeeText('Manual / lainnya')
            ->assertSeeText('Sewa excavator')
            ->assertSeeText('Mobilisasi alat')
            ->assertSeeText('Rp 6.250.000')
            ->assertSeeText('Jatuh tempo')
            ->assertSeeText('tagihan@jasatambang.test')
            ->assertSeeText('+62 812 3456 7890')
            ->assertSeeText('PO-INV-2026-01')
            ->assertSeeText('Pembayaran 14 hari setelah invoice diterbitkan.')
            ->assertSeeText('Mohon cantumkan nomor invoice saat transfer.')
            ->assertSeeText('Ukuran cetak: A5')
            ->assertSee('size: A5 portrait', false)
            ->assertSee('data-paper-size="a5"', false);

        $this->get(route('customer-invoices.index', ['q' => 'PT Jasa Tambang']))
            ->assertOk()
            ->assertSeeText('PT Jasa Tambang')
            ->assertSeeText('Invoice manual')
            ->assertSeeText('Rp 6.250.000');
    }

    public function test_finance_can_create_vehicle_invoice_from_completed_dt_and_cd_visits(): void
    {
        $this->freezeTime();
        $finance = User::factory()->create(['role' => 'finance']);
        $operator = User::factory()->create(['role' => 'operator']);

        VehicleRate::query()->create([
            'customer_name' => '*',
            'vehicle_type' => VehicleVisit::VEHICLE_DUMP_TRUCK,
            'effective_from' => today()->subDay(),
            'rate' => 1200000,
            'updated_by' => $finance->id,
        ]);
        VehicleRate::query()->create([
            'customer_name' => '*',
            'vehicle_type' => VehicleVisit::VEHICLE_COLT_DIESEL,
            'effective_from' => today()->subDay(),
            'rate' => 300000,
            'updated_by' => $finance->id,
        ]);

        for ($index = 1; $index <= 4; $index++) {
            VehicleVisit::query()->create([
                'visit_number' => 'PU-'.today()->format('Ymd').'-'.str_pad((string) $index, 6, '0', STR_PAD_LEFT),
                'customer_name' => 'Adi',
                'vehicle_type' => VehicleVisit::VEHICLE_DUMP_TRUCK,
                'plate_number' => 'DT-'.$index,
                'arrived_at' => today()->setTime(8, $index),
                'arrival_photo_path' => "vehicle-visits/arrival/dt-{$index}.jpg",
                'departed_at' => today()->setTime(10, $index),
                'departure_photo_path' => "vehicle-visits/departure/dt-{$index}.jpg",
                'recorded_by' => $operator->id,
            ]);
        }
        for ($index = 1; $index <= 2; $index++) {
            VehicleVisit::query()->create([
                'visit_number' => 'PU-'.today()->format('Ymd').'-'.str_pad((string) ($index + 4), 6, '0', STR_PAD_LEFT),
                'customer_name' => 'Adi',
                'vehicle_type' => VehicleVisit::VEHICLE_COLT_DIESEL,
                'plate_number' => 'CD-'.$index,
                'arrived_at' => today()->setTime(9, $index),
                'arrival_photo_path' => "vehicle-visits/arrival/cd-{$index}.jpg",
                'departed_at' => today()->setTime(11, $index),
                'departure_photo_path' => "vehicle-visits/departure/cd-{$index}.jpg",
                'recorded_by' => $operator->id,
            ]);
        }

        $this->actingAs($finance)
            ->get(route('customer-invoices.create', [
                'source' => 'vehicle',
                'vehicle_customer' => 'Adi',
                'vehicle_transaction_date' => today()->toDateString(),
            ]))
            ->assertOk()
            ->assertSeeText('Rp 5.400.000');

        $this->post(route('customer-invoices.store'), [
            'source' => 'vehicle',
            'vehicle_customer' => 'Adi',
            'vehicle_transaction_date' => today()->toDateString(),
        ])->assertRedirect();

        $invoice = CustomerInvoice::query()->sole();
        $this->assertSame('Adi', $invoice->customer_name);
        $this->assertSame(today()->addDays(14)->toDateString(), $invoice->due_date->toDateString());
        $this->assertSame(5400000, $invoice->totalAmount());
        $this->assertDatabaseCount('customer_invoice_lines', 6);
        $this->assertSame(6, $invoice->lines()->whereNotNull('vehicle_visit_id')->count());

        $this->get(route('customer-invoices.show', $invoice))
            ->assertOk()
            ->assertSeeText('4 unit')
            ->assertSeeText('2 unit')
            ->assertSeeText('Rp 5.400.000');
    }

    public function test_customer_specific_vehicle_rate_overrides_global_rate_in_preview_and_invoice(): void
    {
        $this->freezeTime();
        $finance = User::factory()->create(['role' => 'finance']);
        $operator = User::factory()->create(['role' => 'operator']);

        VehicleRate::query()->create([
            'customer_name' => '*',
            'vehicle_type' => VehicleVisit::VEHICLE_DUMP_TRUCK,
            'effective_from' => today()->subDay(),
            'rate' => 1200000,
            'updated_by' => $finance->id,
        ]);
        VehicleRate::query()->create([
            'customer_name' => 'Adi',
            'vehicle_type' => VehicleVisit::VEHICLE_DUMP_TRUCK,
            'effective_from' => today()->subDay(),
            'rate' => 1500000,
            'updated_by' => $finance->id,
        ]);
        VehicleVisit::query()->create([
            'visit_number' => 'PU-'.today()->format('Ymd').'-000001',
            'customer_name' => 'Adi',
            'vehicle_type' => VehicleVisit::VEHICLE_DUMP_TRUCK,
            'plate_number' => 'DT-1',
            'arrived_at' => today()->setTime(8, 0),
            'arrival_photo_path' => 'vehicle-visits/arrival/dt-1.jpg',
            'departed_at' => today()->setTime(10, 0),
            'departure_photo_path' => 'vehicle-visits/departure/dt-1.jpg',
            'recorded_by' => $operator->id,
        ]);

        $this->actingAs($finance)
            ->get(route('customer-invoices.create', [
                'source' => 'vehicle',
                'vehicle_customer' => 'Adi',
                'vehicle_transaction_date' => today()->toDateString(),
            ]))
            ->assertOk()
            ->assertSeeText('Rp 1.500.000');

        $this->post(route('customer-invoices.store'), [
            'source' => 'vehicle',
            'vehicle_customer' => 'Adi',
            'vehicle_transaction_date' => today()->toDateString(),
        ])->assertRedirect();

        $invoice = CustomerInvoice::query()->sole();
        $line = $invoice->lines()->sole();
        $this->assertSame(1500000, $line->unit_price);
        $this->assertSame(1500000, $invoice->totalAmount());
    }

    public function test_customer_payment_history_includes_order_receipts_and_manual_form_excludes_order_invoices(): void
    {
        $this->freezeTime();
        $finance = User::factory()->create(['role' => 'finance']);
        $order = DeliveryOrder::factory()->create(['customer_name' => 'PT Pesanan Dibayar']);
        $delivery = $this->completedDelivery($order, []);
        $orderInvoice = $this->createInvoiceForDelivery($order, $delivery, $finance);
        $manualInvoice = $this->createManualInvoice($finance, [
            'customer_name' => 'PT Invoice Manual Terpisah',
        ]);
        $payment = DeliveryOrderPayment::factory()
            ->for($order, 'order')
            ->create([
                'payment_date' => today()->toDateString(),
                'amount' => 400000,
                'payment_method' => DeliveryOrderPayment::METHOD_TRANSFER,
            ]);
        CustomerInvoicePaymentAllocation::factory()
            ->forInvoiceAndPayment($orderInvoice, $payment)
            ->create(['amount' => 400000]);

        $this->actingAs($finance)
            ->get(route('customer-payments.create'))
            ->assertOk()
            ->assertSeeText($manualInvoice->invoiceNumber())
            ->assertDontSeeText($orderInvoice->invoiceNumber());

        $this->get(route('customer-payments.index', ['q' => $orderInvoice->invoiceNumber()]))
            ->assertOk()
            ->assertSeeText($order->orderNumber())
            ->assertSeeText($orderInvoice->invoiceNumber())
            ->assertSeeText('Rp 400.000')
            ->assertViewHas('paymentSummary', fn (array $summary): bool => $summary['count'] === 1
                && $summary['total'] === 400000
                && $summary['transfer'] === 400000
                && $summary['cash'] === 0)
            ->assertViewHas('orderPayments', fn ($orderPayments): bool => $orderPayments->total() === 1
                && $orderPayments->getCollection()->contains(fn ($row): bool => $row->id === $payment->id));
    }

    public function test_manual_invoice_requires_a_customer_and_at_least_one_line_item(): void
    {
        $finance = User::factory()->create(['role' => 'finance']);

        $this->actingAs($finance)
            ->from(route('customer-invoices.create', ['source' => 'manual']))
            ->post(route('customer-invoices.store'), [
                'source' => 'manual',
                'invoice_date' => today()->toDateString(),
                'items' => [],
            ])
            ->assertRedirect(route('customer-invoices.create', ['source' => 'manual']))
            ->assertSessionHasErrors([
                'customer_name' => 'Nama pelanggan wajib diisi.',
                'items' => 'Tambahkan setidaknya satu rincian barang atau jasa.',
            ]);

        $this->assertDatabaseCount('customer_invoices', 0);
    }

    public function test_manual_invoice_rejects_an_unsupported_paper_size(): void
    {
        $finance = User::factory()->create(['role' => 'finance']);

        $this->actingAs($finance)
            ->from(route('customer-invoices.create', ['source' => 'manual']))
            ->post(route('customer-invoices.store'), [
                'source' => 'manual',
                'invoice_date' => today()->toDateString(),
                'paper_size' => 'thermal',
                'customer_name' => 'PT Ukuran Salah',
                'items' => [
                    [
                        'description' => 'Sewa alat',
                        'quantity' => '1',
                        'unit_price' => 100000,
                    ],
                ],
            ])
            ->assertRedirect(route('customer-invoices.create', ['source' => 'manual']))
            ->assertSessionHasErrors('paper_size');

        $this->assertDatabaseCount('customer_invoices', 0);
    }

    public function test_manual_invoice_rejects_an_unsupported_recipient_label(): void
    {
        $finance = User::factory()->create(['role' => 'finance']);

        $this->actingAs($finance)
            ->post(route('customer-invoices.store'), [
                'source' => 'manual',
                'invoice_date' => today()->toDateString(),
                'recipient_label' => 'arbitrary text',
                'customer_name' => 'PT Label Tidak Valid',
                'items' => [
                    [
                        'description' => 'Jasa angkut',
                        'quantity' => '1',
                        'unit_price' => 100000,
                    ],
                ],
            ])
            ->assertSessionHasErrors('recipient_label');

        $this->assertDatabaseCount('customer_invoices', 0);
    }

    public function test_finance_can_record_manual_invoice_payment_and_it_is_counted_in_the_ledger(): void
    {
        Storage::fake('local');
        $this->freezeTime();
        $finance = User::factory()->create(['role' => 'finance']);
        $invoice = $this->createManualInvoice($finance, [
            'customer_name' => 'PT Pembayar Manual',
        ]);

        $this->actingAs($finance)
            ->post(route('customer-invoices.payments.store', $invoice), [
                'payment_date' => today()->toDateString(),
                'amount' => 500000,
                'payment_method' => 'transfer',
                'payment_reference' => 'TRF-INV-01',
                'payment_evidence' => UploadedFile::fake()->image('bukti-invoice.jpg'),
            ])
            ->assertRedirect(route('customer-invoices.show', $invoice))
            ->assertSessionHas('success', 'Pembayaran invoice berhasil dicatat.');

        $payment = CustomerInvoicePayment::query()->sole();
        $this->assertDatabaseHas('customer_invoice_payments', [
            'id' => $payment->id,
            'customer_invoice_id' => $invoice->id,
            'amount' => 500000,
            'payment_method' => 'transfer',
            'payment_reference' => 'TRF-INV-01',
            'recorded_by' => $finance->id,
        ]);
        $this->assertTrue(Storage::disk('local')->exists($payment->payment_evidence_path));
        $this->assertSame(500000, $invoice->fresh()->amountPaid());
        $this->assertSame('Dibayar sebagian', $invoice->fresh()->paymentStatus());

        $ledgerEntry = app(LedgerEntryService::class)
            ->entriesForPeriod(
                CarbonImmutable::parse(today()->toDateString()),
                CarbonImmutable::parse(today()->toDateString()),
            )
            ->sole();
        $this->assertSame(LedgerEntryService::TYPE_MANUAL_INVOICE_PAYMENT, $ledgerEntry['transaction_type']);
        $this->assertSame(500000, $ledgerEntry['amount']);
        $this->assertSame('PT Pembayar Manual', $ledgerEntry['party']);

        $this->post(route('reports.ledger.reconcile'), [
            'transaction_type' => LedgerEntryService::TYPE_MANUAL_INVOICE_PAYMENT,
            'transaction_id' => $payment->id,
            'note' => 'Cocok dengan rekening koran',
        ])->assertRedirect();
        $this->assertDatabaseHas('ledger_reconciliations', [
            'transaction_type' => LedgerEntryService::TYPE_MANUAL_INVOICE_PAYMENT,
            'transaction_id' => $payment->id,
            'note' => 'Cocok dengan rekening koran',
            'reconciled_by' => $finance->id,
        ]);

        $this->get(route('customer-invoices.show', $invoice))
            ->assertOk()
            ->assertSeeText('Catat pembayaran invoice')
            ->assertSeeText('PT Pembayar Manual')
            ->assertSeeText('Rp 500.000')
            ->assertSeeText('TRF-INV-01')
            ->assertSee(route('customer-invoices.payments.evidence', [$invoice, $payment]))
            ->assertSee('data-evidence-preview', false)
            ->assertDontSee('target="_blank"', false);

        $this->get(route('customer-invoices.payments.evidence', [$invoice, $payment]))
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $otherInvoice = $this->createManualInvoice($finance);
        $this->get(route('customer-invoices.payments.evidence', [$otherInvoice, $payment]))
            ->assertNotFound();

        $this->get(route('customer-invoices.index', ['status' => 'partial']))
            ->assertOk()
            ->assertSeeText('PT Pembayar Manual');
    }

    public function test_finance_can_list_record_and_open_customer_payment_history(): void
    {
        Storage::fake('local');
        $this->freezeTime();
        $finance = User::factory()->create(['role' => 'finance']);
        $invoice = $this->createManualInvoice($finance, [
            'customer_name' => 'PT Riwayat Bayar',
        ]);

        $this->actingAs($finance)
            ->post(route('customer-payments.store'), [
                'customer_invoice_id' => $invoice->id,
                'payment_date' => today()->toDateString(),
                'amount' => 750000,
                'payment_method' => 'cash',
                'payment_reference' => 'TUNAI-001',
                'payment_evidence' => UploadedFile::fake()->image('bukti-tunai.jpg'),
            ])
            ->assertRedirect(route('customer-invoices.show', $invoice));

        $payment = CustomerInvoicePayment::query()->sole();

        $this->get(route('customer-payments.index', ['customer' => 'PT Riwayat Bayar']))
            ->assertOk()
            ->assertSeeText('PT Riwayat Bayar')
            ->assertSeeText('Tunai')
            ->assertSeeText('Rp 750.000');

        $this->get(route('customer-payments.index', ['q' => $invoice->invoiceNumber()]))
            ->assertOk()
            ->assertSeeText($invoice->invoiceNumber())
            ->assertSeeText('Rp 750.000');

        $this->get(route('customer-payments.show', $payment))
            ->assertOk()
            ->assertSeeText('PMT-'.str_pad((string) $payment->id, 6, '0', STR_PAD_LEFT))
            ->assertSeeText('PT Riwayat Bayar')
            ->assertSeeText('TUNAI-001')
            ->assertSeeText('Rp 750.000')
            ->assertSee('data-evidence-preview', false)
            ->assertDontSee('target="_blank"', false);

        $this->assertSame(750000, $invoice->fresh()->amountPaid());
    }

    public function test_manual_invoice_payment_cannot_exceed_the_outstanding_balance(): void
    {
        Storage::fake('local');
        $finance = User::factory()->create(['role' => 'finance']);
        $invoice = $this->createManualInvoice($finance);

        $this->actingAs($finance)
            ->from(route('customer-invoices.show', $invoice))
            ->post(route('customer-invoices.payments.store', $invoice), [
                'payment_date' => today()->toDateString(),
                'amount' => 1500001,
                'payment_method' => 'cash',
                'payment_evidence' => UploadedFile::fake()->image('bukti-lebih.jpg'),
            ])
            ->assertRedirect(route('customer-invoices.show', $invoice))
            ->assertSessionHasErrors([
                'amount' => 'Pembayaran melebihi sisa piutang invoice.',
            ]);

        $this->assertDatabaseCount('customer_invoice_payments', 0);
        $this->assertSame([], Storage::disk('local')->allFiles('customer-invoice-payments/'.$invoice->id));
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
        $invoice = CustomerInvoice::factory()->create();

        foreach ([$manager, $director] as $user) {
            $this->actingAs($user)
                ->get(route('customer-invoices.index'))
                ->assertForbidden();

            $this->get(route('customer-invoices.create'))
                ->assertForbidden();

            $this->post(route('customer-invoices.payments.store', $invoice))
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

    private function createManualInvoice(User $creator, array $attributes = []): CustomerInvoice
    {
        $invoice = CustomerInvoice::factory()->create([
            'delivery_order_id' => null,
            'invoice_date' => today()->toDateString(),
            'customer_name' => 'PT Invoice Manual',
            'created_by' => $creator->id,
            ...$attributes,
        ]);

        $invoice->lines()->create([
            'delivery_id' => null,
            'description' => 'Jasa perbaikan unit',
            'delivery_date' => null,
            'vehicle_plate' => null,
            'driver_name' => null,
            'billable_quantity' => '1.00',
            'quantity_unit' => 'paket',
            'unit_price' => 1500000,
            'amount' => 1500000,
            'ticket_reference' => null,
        ]);

        return $invoice;
    }
}
