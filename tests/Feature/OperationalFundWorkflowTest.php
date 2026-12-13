<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Delivery;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\FundRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class OperationalFundWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_finance_fund_index_guides_and_filters_by_shortcut(): void
    {
        $finance = User::factory()->create(['role' => 'finance']);
        FundRequest::factory()->create(['status' => FundRequest::STATUS_PENDING]);
        FundRequest::factory()->create(['status' => FundRequest::STATUS_APPROVED]);
        FundRequest::factory()->create(['status' => FundRequest::STATUS_DISBURSED]);
        FundRequest::factory()->create(['status' => FundRequest::STATUS_SETTLEMENT_SUBMITTED]);
        FundRequest::factory()->create(['status' => FundRequest::STATUS_SETTLED]);

        $this->actingAs($finance)
            ->get(route('fund-requests.index'))
            ->assertOk()
            ->assertSeeText('Cara memakai Pengajuan Dana & LPJ')
            ->assertSeeText('Shortcut pengajuan dana')
            ->assertViewHas('shortcutCounts', [
                'all' => 5,
                'pending' => 1,
                'approved' => 1,
                'disbursed' => 1,
                'settlement_submitted' => 1,
                'settled' => 1,
            ]);

        $this->get(route('fund-requests.index', ['shortcut' => 'settlement_submitted']))
            ->assertOk()
            ->assertViewHas('fundRequests', fn ($requests): bool => $requests->total() === 1);

        $this->get(route('fund-requests.index', ['shortcut' => 'invalid']))
            ->assertSessionHasErrors('shortcut');
    }

    public function test_manager_submits_a_fund_request_and_finance_can_view_reporter_details(): void
    {
        $this->freezeTime();
        $operator = User::factory()->create(['name' => 'Azka', 'role' => 'operator']);
        $finance = User::factory()->create(['role' => 'finance']);
        $inactiveFinance = User::factory()->create(['role' => 'finance', 'is_active' => false]);
        $director = User::factory()->create(['role' => 'owner']);
        $category = ExpenseCategory::query()->where('slug', 'operasional-lapangan')->firstOrFail();

        $this->actingAs($operator)
            ->get(route('fund-requests.create'))
            ->assertOk()
            ->assertSee('Ajukan dana operasional')
            ->assertSee('bukan pencatatan pengeluaran yang sudah terjadi')
            ->assertSeeText('Ringkasan pengajuan');

        $this->actingAs($operator)
            ->post(route('fund-requests.store'), [
                'expense_category_id' => $category->id,
                'needed_by' => today()->toDateString(),
                'requested_amount' => 450000,
                'driver_name' => 'Budi Santoso',
                'vehicle_type' => Delivery::VEHICLE_DUMP_TRUCK,
                'vehicle_plate' => 'b 1234 xyz',
                'purpose' => 'Solar untuk unit DT-01',
            ])
            ->assertRedirect(route('fund-requests.index'));

        $fundRequest = FundRequest::query()->sole();
        $this->assertSame('PG-001', $fundRequest->requestNumber());
        $this->assertDatabaseHas('fund_requests', [
            'id' => $fundRequest->id,
            'user_id' => $operator->id,
            'status' => FundRequest::STATUS_PENDING,
            'requested_amount' => 450000,
            'driver_name' => 'Budi Santoso',
            'vehicle_type' => Delivery::VEHICLE_DUMP_TRUCK,
            'vehicle_plate' => 'B 1234 XYZ',
        ]);
        $financeNotification = $finance->notifications()->sole();
        $this->assertSame('fund_request', $financeNotification->data['subject']);
        $this->assertSame($fundRequest->id, $financeNotification->data['subject_id']);
        $this->assertStringContainsString('Budi Santoso', $financeNotification->data['message']);
        $this->assertStringContainsString('Dump Truck (DT)', $financeNotification->data['message']);
        $this->assertStringContainsString('PG-001', $financeNotification->data['message']);
        $this->assertSame(0, $inactiveFinance->notifications()->count());
        $this->assertSame(0, $director->notifications()->count());

        $this->actingAs($finance)
            ->get(route('fund-requests.index'))
            ->assertOk()
            ->assertSee('Dana operasional & LPJ')
            ->assertSee('Ajukan dana sebelum digunakan')
            ->assertSee('PG-001')
            ->assertSee('Azka')
            ->assertSee('Solar untuk unit DT-01')
            ->assertSee('Tanggal pengajuan')
            ->assertSee('Jumlah diminta')
            ->assertSee('Budi Santoso')
            ->assertSee('Dump Truck (DT)')
            ->assertSee('B 1234 XYZ')
            ->assertSee('Dari tanggal')
            ->assertSee('Sampai tanggal')
            ->assertSee('Tinjau');

        $this->get(route('fund-requests.index', ['q' => 'Budi Santoso']))
            ->assertOk()
            ->assertSee('Budi Santoso')
            ->assertSee('B 1234 XYZ');
        $this->get(route('fund-requests.index', ['q' => 'PG-001']))
            ->assertOk()
            ->assertSee('PG-001');

        $this->actingAs($operator)
            ->post(route('fund-requests.review', $fundRequest), [
                'status' => FundRequest::STATUS_APPROVED,
                'approved_amount' => 450000,
            ])->assertForbidden();

        $this->assertSame(FundRequest::STATUS_PENDING, $fundRequest->fresh()->status);

        $this->actingAs($operator)
            ->post(route('notifications.open', $finance->notifications()->sole()->id))
            ->assertNotFound();

        $this->actingAs($finance)
            ->post(route('notifications.open', $finance->notifications()->sole()->id))
            ->assertRedirect(route('fund-requests.index', ['status' => FundRequest::STATUS_PENDING]).'#fund-request-'.$fundRequest->id);

        $this->get(route('fund-requests.index', ['q' => 'Budi Santoso']))
            ->assertOk()
            ->assertSee('Pengaju')
            ->assertSee('Budi Santoso')
            ->assertSee('Dump Truck (DT)')
            ->assertSee('B 1234 XYZ');
    }

    public function test_vehicle_related_fund_requests_require_a_reporter_and_valid_vehicle_details(): void
    {
        $manager = User::factory()->create(['role' => 'operator']);
        $category = ExpenseCategory::query()->where('slug', 'operasional-lapangan')->firstOrFail();
        $payload = [
            'expense_category_id' => $category->id,
            'needed_by' => today()->toDateString(),
            'requested_amount' => 100000,
            'purpose' => 'Ban kendaraan bocor',
            'driver_name' => 'Budi Santoso',
            'vehicle_type' => Delivery::VEHICLE_DUMP_TRUCK,
        ];

        $this->actingAs($manager)
            ->from(route('fund-requests.create'))
            ->post(route('fund-requests.store'), $payload)
            ->assertSessionHasErrors('vehicle_plate');

        $this->assertDatabaseCount('fund_requests', 0);

        $this->post(route('fund-requests.store'), [
            ...$payload,
            'driver_name' => null,
            'vehicle_plate' => 'B 1234 XYZ',
        ])->assertSessionHasErrors('driver_name');

        $this->assertDatabaseCount('fund_requests', 0);

        $this->post(route('fund-requests.store'), [
            ...$payload,
            'vehicle_type' => 'motorcycle',
            'vehicle_plate' => 'B 1234 XYZ',
        ])->assertSessionHasErrors('vehicle_type');

        $this->assertDatabaseCount('fund_requests', 0);
    }

    public function test_fund_request_create_guides_and_links_to_rekening_and_lpj(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);

        $this->actingAs($operator)
            ->get(route('fund-requests.create'))
            ->assertOk()
            ->assertSeeText('Cara mengajukan dana operasional')
            ->assertSeeText('Shortcut dana')
            ->assertSeeText('Rekening pencairan')
            ->assertSeeText('Daftar pengajuan')
            ->assertSeeText('Monitoring LPJ')
            ->assertSee(route('payout-account.edit'))
            ->assertSee(route('fund-requests.index'));
    }

    public function test_fund_request_create_explains_when_no_allowed_category_is_active(): void
    {
        ExpenseCategory::query()
            ->whereIn('slug', FundRequest::REQUEST_CATEGORY_SLUGS)
            ->update(['is_active' => false]);
        $operator = User::factory()->create(['role' => 'operator']);

        $this->actingAs($operator)
            ->get(route('fund-requests.create'))
            ->assertOk()
            ->assertSeeText('Kategori pengajuan dana belum tersedia')
            ->assertSeeText('Hubungi Keuangan')
            ->assertDontSee('data-fund-request-form', false);
    }

    public function test_fund_requests_only_accept_the_two_configured_categories_and_require_details(): void
    {
        $manager = User::factory()->create(['role' => 'operator']);
        $otherCategory = ExpenseCategory::factory()->create(['name' => 'BBM']);
        $otherExpenseCategory = ExpenseCategory::query()->where('slug', 'pengeluaran-lainnya')->firstOrFail();
        $payload = [
            'needed_by' => today()->toDateString(),
            'requested_amount' => 100000,
            'purpose' => 'Kebutuhan lapangan',
        ];

        $this->actingAs($manager)
            ->post(route('fund-requests.store'), [
                ...$payload,
                'expense_category_id' => $otherCategory->id,
            ])
            ->assertSessionHasErrors('expense_category_id');

        $this->post(route('fund-requests.store'), [
            ...$payload,
            'expense_category_id' => $otherExpenseCategory->id,
            'purpose' => '',
        ])->assertSessionHasErrors('purpose');

        $this->assertDatabaseCount('fund_requests', 0);
    }

    public function test_director_can_submit_a_numbered_request_and_only_sees_their_own_requests(): void
    {
        Storage::fake('local');
        $director = User::factory()->create(['role' => 'owner']);
        $manager = User::factory()->create(['role' => 'operator']);
        $category = ExpenseCategory::query()->where('slug', 'pengeluaran-lainnya')->firstOrFail();
        FundRequest::factory()->create([
            'user_id' => $manager->id,
            'expense_category_id' => $category->id,
            'purpose' => 'Pengajuan milik Manager',
        ]);

        $this->actingAs($director)
            ->get(route('fund-requests.create'))
            ->assertOk()
            ->assertSee('Operasional Lapangan')
            ->assertSee('Pengeluaran Lainnya');

        $this->post(route('fund-requests.store'), [
            'expense_category_id' => $category->id,
            'needed_by' => today()->toDateString(),
            'requested_amount' => 250000,
            'purpose' => 'Biaya operasional mendadak',
        ])->assertRedirect(route('fund-requests.index'));

        $directorRequest = FundRequest::query()->where('user_id', $director->id)->sole();
        $this->assertSame('PG-002', $directorRequest->requestNumber());

        $this->get(route('fund-requests.index'))
            ->assertOk()
            ->assertSee('PG-002')
            ->assertSee('Biaya operasional mendadak')
            ->assertDontSee('Pengajuan milik Manager');

        $this->post(route('fund-requests.review', $directorRequest), [
            'status' => FundRequest::STATUS_APPROVED,
            'approved_amount' => 250000,
        ])->assertForbidden();

        $directorRequest->update([
            'status' => FundRequest::STATUS_DISBURSED,
            'disbursed_amount' => 250000,
            'disbursed_at' => now(),
        ]);

        $this->post(route('fund-requests.settlement.store', $directorRequest), [
            'spent_amount' => 200000,
            'evidence' => UploadedFile::fake()->image('nota-direktur.jpg'),
        ])->assertRedirect(route('fund-requests.index'));

        $this->assertDatabaseHas('fund_requests', [
            'id' => $directorRequest->id,
            'status' => FundRequest::STATUS_SETTLEMENT_SUBMITTED,
            'spent_amount' => 200000,
        ]);
        $this->assertTrue(Storage::disk('local')->exists($directorRequest->fresh()->evidence_path));
    }

    public function test_finance_monthly_lpj_monitor_shows_active_obligations_and_settlements_from_that_month(): void
    {
        $finance = User::factory()->create(['role' => 'finance']);
        $manager = User::factory()->create(['role' => 'operator']);
        $category = ExpenseCategory::factory()->create();

        FundRequest::factory()->create([
            'user_id' => $manager->id,
            'expense_category_id' => $category->id,
            'purpose' => 'LPJ April selesai',
            'status' => FundRequest::STATUS_SETTLED,
            'settlement_submitted_at' => '2026-04-10 10:00:00',
            'settlement_verified_at' => '2026-04-12 10:00:00',
        ]);
        FundRequest::factory()->create([
            'user_id' => $manager->id,
            'expense_category_id' => $category->id,
            'purpose' => 'LPJ Maret selesai',
            'status' => FundRequest::STATUS_SETTLED,
            'settlement_submitted_at' => '2026-03-10 10:00:00',
            'settlement_verified_at' => '2026-03-12 10:00:00',
        ]);
        FundRequest::factory()->create([
            'user_id' => $manager->id,
            'expense_category_id' => $category->id,
            'purpose' => 'LPJ belum dikirim',
            'status' => FundRequest::STATUS_DISBURSED,
            'disbursed_amount' => 100000,
        ]);

        $this->actingAs($finance)
            ->get(route('fund-requests.index', ['lpj_month' => '2026-04']))
            ->assertOk()
            ->assertSee('LPJ April selesai')
            ->assertSee('LPJ belum dikirim')
            ->assertDontSee('LPJ Maret selesai');
    }

    public function test_fund_requests_can_be_filtered_by_submission_date_range(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);
        $category = ExpenseCategory::query()->where('slug', 'operasional-lapangan')->firstOrFail();
        $finance = User::factory()->create(['role' => 'finance']);

        FundRequest::factory()->create([
            'user_id' => $operator->id,
            'expense_category_id' => $category->id,
            'purpose' => 'Sebelum rentang',
            'created_at' => '2026-03-31 23:59:59',
        ]);
        FundRequest::factory()->create([
            'user_id' => $operator->id,
            'expense_category_id' => $category->id,
            'purpose' => 'Awal rentang',
            'created_at' => '2026-04-01 00:00:00',
        ]);
        FundRequest::factory()->create([
            'user_id' => $operator->id,
            'expense_category_id' => $category->id,
            'purpose' => 'Akhir rentang',
            'created_at' => '2026-04-30 23:59:59',
        ]);
        FundRequest::factory()->create([
            'user_id' => $operator->id,
            'expense_category_id' => $category->id,
            'purpose' => 'Sesudah rentang',
            'created_at' => '2026-05-01 00:00:00',
        ]);

        $this->actingAs($finance)
            ->get(route('fund-requests.index', [
                'date_from' => '2026-04-01',
                'date_to' => '2026-04-30',
            ]))
            ->assertOk()
            ->assertSeeText('Awal rentang')
            ->assertSeeText('Akhir rentang')
            ->assertDontSeeText('Sebelum rentang')
            ->assertDontSeeText('Sesudah rentang');
    }

    public function test_fund_request_date_filter_rejects_an_end_date_before_start_date(): void
    {
        $finance = User::factory()->create(['role' => 'finance']);

        $this->actingAs($finance)
            ->get(route('fund-requests.index', [
                'date_from' => '2026-04-30',
                'date_to' => '2026-04-01',
            ]))
            ->assertSessionHasErrors('date_to');
    }

    public function test_finance_can_complete_fund_request_and_reconcile_the_disbursed_amount(): void
    {
        Storage::fake('local');
        $this->freezeTime();
        $operator = User::factory()->create(['role' => 'operator']);
        $finance = User::factory()->create(['role' => 'finance']);
        $category = ExpenseCategory::query()->where('slug', 'operasional-lapangan')->firstOrFail();

        $this->actingAs($operator)
            ->put(route('payout-account.update'), [
                'bank_name' => 'Bank Contoh',
                'bank_account_name' => 'Azka Operator',
                'bank_account_number' => '1234567890',
            ])
            ->assertRedirect(route('payout-account.edit'));

        $rawAccountNumber = DB::table('users')->where('id', $operator->id)->value('bank_account_number');
        $this->assertNotSame('1234567890', $rawAccountNumber);
        $this->assertArrayNotHasKey('bank_account_number', $operator->fresh()->toArray());

        $this->post(route('fund-requests.store'), [
            'expense_category_id' => $category->id,
            'needed_by' => today()->toDateString(),
            'requested_amount' => 500000,
            'purpose' => 'Perbaikan selang hidrolik',
        ])->assertRedirect(route('fund-requests.index'));
        $fundRequest = FundRequest::query()->sole();

        $this->actingAs($finance)
            ->post(route('fund-requests.review', $fundRequest), [
                'status' => FundRequest::STATUS_APPROVED,
                'approved_amount' => 400000,
            ])
            ->assertRedirect(route('fund-requests.index'));

        $this->get(route('fund-requests.index'))
            ->assertOk()
            ->assertDontSee('name="disbursement_reference"', false);

        $this->post(route('fund-requests.disburse', $fundRequest), [
            'disbursed_amount' => 400000,
            'disbursement_method' => FundRequest::DISBURSEMENT_CASH,
            'disbursed_date' => today()->toDateString(),
        ])->assertSessionHasErrors('disbursement_evidence');

        $this->from(route('fund-requests.index'))
            ->post(route('fund-requests.disburse', $fundRequest), [
                'disbursed_amount' => 400000,
                'disbursement_method' => FundRequest::DISBURSEMENT_TRANSFER,
                'disbursed_date' => today()->toDateString(),
                'disbursement_evidence' => UploadedFile::fake()->image('ss-transfer.png'),
            ])
            ->assertRedirect(route('fund-requests.index'));

        $fundRequest->refresh();
        $otherOperator = User::factory()->create(['role' => 'operator']);
        $this->assertDatabaseHas('fund_requests', [
            'id' => $fundRequest->id,
            'status' => FundRequest::STATUS_DISBURSED,
            'disbursed_amount' => 400000,
            'disbursement_reference' => null,
        ]);
        $this->assertTrue(Storage::disk('local')->exists($fundRequest->disbursement_evidence_path));
        $this->actingAs($otherOperator)
            ->get(route('fund-requests.disbursement-evidence', $fundRequest))
            ->assertNotFound();

        $this->actingAs($finance)
            ->get(route('fund-requests.disbursement-evidence', $fundRequest))
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->actingAs($operator)
            ->post(route('fund-requests.settlement.store', $fundRequest), [
                'spent_amount' => 350000,
                'evidence' => UploadedFile::fake()->image('nota.png'),
            ])
            ->assertRedirect(route('fund-requests.index'));

        $fundRequest->refresh();
        $this->assertSame(FundRequest::STATUS_SETTLEMENT_SUBMITTED, $fundRequest->status);
        $this->assertTrue(Storage::disk('local')->exists($fundRequest->evidence_path));
        $this->assertNull($fundRequest->evidence_missing_reason);

        $this->actingAs($otherOperator)
            ->get(route('fund-requests.evidence', $fundRequest))
            ->assertNotFound();

        $this->actingAs($finance)
            ->get(route('fund-requests.evidence', $fundRequest))
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->get(route('fund-requests.index'))
            ->assertOk()
            ->assertDontSee('name="return_reference"', false);

        $this->actingAs($finance)
            ->post(route('fund-requests.settlement.verify', $fundRequest), [
                'returned_amount' => 40000,
                'return_evidence' => UploadedFile::fake()->image('wrong-return.png'),
            ])
            ->assertSessionHasErrors('returned_amount');

        $this->assertSame(FundRequest::STATUS_SETTLEMENT_SUBMITTED, $fundRequest->fresh()->status);

        $this->post(route('fund-requests.settlement.verify', $fundRequest), [
            'returned_amount' => 50000,
            'settlement_note' => 'Bukti diperiksa, sisa diterima.',
        ])->assertSessionHasErrors('return_evidence');

        $this->post(route('fund-requests.settlement.verify', $fundRequest), [
            'returned_amount' => 50000,
            'return_evidence' => UploadedFile::fake()->image('return.png'),
            'settlement_note' => 'Bukti diperiksa, sisa diterima.',
        ])->assertRedirect(route('fund-requests.index'));

        $fundRequest->refresh();
        $this->assertDatabaseHas('fund_requests', [
            'id' => $fundRequest->id,
            'status' => FundRequest::STATUS_SETTLED,
            'spent_amount' => 350000,
            'returned_amount' => 50000,
            'return_reference' => null,
        ]);
        $this->assertTrue(Storage::disk('local')->exists($fundRequest->return_evidence_path));
        $this->actingAs($finance)
            ->get(route('fund-requests.index'))
            ->assertOk()
            ->assertSee('data-evidence-dialog', false)
            ->assertSee('data-evidence-preview', false)
            ->assertDontSee('target="_blank"', false);

        $this->actingAs($finance)
            ->get(route('fund-requests.return-evidence', $fundRequest))
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->actingAs($otherOperator)
            ->get(route('fund-requests.return-evidence', $fundRequest))
            ->assertNotFound();
        $this->assertSame(5, AuditLog::query()->where('auditable_type', $fundRequest->getMorphClass())->count());
        $settledNotification = $operator->notifications()->get()->first(
            fn ($notification): bool => $notification->data['subject'] === 'fund_request'
                && $notification->data['status'] === FundRequest::STATUS_SETTLED,
        );
        $this->assertNotNull($settledNotification);

        $this->actingAs($finance)
            ->get(route('fund-requests.index'))
            ->assertOk()
            ->assertSee('Lihat foto pencairan dana')
            ->assertSee('Lihat foto pengembalian dana')
            ->assertSee('Lihat foto nota LPJ');
        $this->actingAs($finance)
            ->get(route('operator-history.show', $operator))
            ->assertOk()
            ->assertSee('Lihat foto pencairan dana')
            ->assertSee('Lihat foto pengembalian dana');
    }

    public function test_zero_fund_return_does_not_require_a_photo(): void
    {
        Storage::fake('local');
        $finance = User::factory()->create(['role' => 'finance']);
        $operator = User::factory()->create(['role' => 'operator']);
        $fundRequest = FundRequest::factory()->create([
            'user_id' => $operator->id,
            'status' => FundRequest::STATUS_SETTLEMENT_SUBMITTED,
            'disbursed_amount' => 100000,
            'spent_amount' => 100000,
        ]);

        $this->actingAs($finance)
            ->post(route('fund-requests.settlement.verify', $fundRequest), [
                'returned_amount' => 0,
            ])
            ->assertRedirect(route('fund-requests.index'));

        $this->assertSame(FundRequest::STATUS_SETTLED, $fundRequest->fresh()->status);
        $this->assertNull($fundRequest->fresh()->return_evidence_path);
    }

    public function test_payout_account_guides_and_provides_shortcuts(): void
    {
        $operator = User::factory()->create([
            'role' => 'operator',
            'bank_name' => 'Bank Contoh',
            'bank_account_name' => 'Nama Rekening',
            'bank_account_number' => '1234567890',
        ]);

        $this->actingAs($operator)
            ->get(route('payout-account.edit'))
            ->assertOk()
            ->assertSeeText('Cara memakai Rekening Pencairan')
            ->assertSeeText('Shortcut pencairan')
            ->assertSeeText('Ajukan dana')
            ->assertSeeText('Pengajuan & LPJ')
            ->assertSee('value="Bank Contoh"', false)
            ->assertSee('value="Nama Rekening"', false);
    }

    public function test_settlement_requires_a_photo_and_rejects_spending_above_the_disbursement(): void
    {
        Storage::fake('local');
        $operator = User::factory()->create(['role' => 'operator']);
        $fundRequest = FundRequest::factory()->create([
            'user_id' => $operator->id,
            'status' => FundRequest::STATUS_DISBURSED,
            'disbursed_amount' => 100000,
        ]);

        $response = $this->actingAs($operator)
            ->from(route('fund-requests.index'))
            ->post(route('fund-requests.settlement.store', $fundRequest), [
                'spent_amount' => 50000,
                'evidence_missing_reason' => 'Bukti transaksi tidak ada.',
            ]);
        $response->assertSessionHasErrors('evidence');
        $this->assertSame(
            'Foto bukti wajib diunggah untuk mengirim pertanggungjawaban.',
            session('errors')->first('evidence'),
        );

        $this->post(route('fund-requests.settlement.store', $fundRequest), [
            'spent_amount' => 120000,
            'evidence' => UploadedFile::fake()->image('nota.png'),
        ])->assertSessionHasErrors('spent_amount');

        $this->assertSame(FundRequest::STATUS_DISBURSED, $fundRequest->fresh()->status);
        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_operator_history_guides_and_filters_expenses_or_funds(): void
    {
        $finance = User::factory()->create(['role' => 'finance']);
        $operator = User::factory()->create(['role' => 'operator']);
        Expense::factory()->create(['user_id' => $operator->id]);
        FundRequest::factory()->create(['user_id' => $operator->id]);

        $this->actingAs($finance)
            ->get(route('operator-history.show', $operator))
            ->assertOk()
            ->assertSeeText('Cara memakai Riwayat Manager Lapangan')
            ->assertSeeText('Shortcut riwayat')
            ->assertSeeText('Permintaan dana operasional')
            ->assertSeeText('Pengeluaran dan penggantian biaya');

        $this->get(route('operator-history.show', ['user' => $operator, 'section' => 'expenses']))
            ->assertOk()
            ->assertSeeText('Pengeluaran dan penggantian biaya')
            ->assertDontSeeText('Permintaan dana operasional');

        $this->get(route('operator-history.show', ['user' => $operator, 'section' => 'funds']))
            ->assertOk()
            ->assertSeeText('Permintaan dana operasional')
            ->assertDontSeeText('Pengeluaran dan penggantian biaya');
    }

    public function test_operator_history_is_scoped_and_only_finance_can_see_payout_account_details(): void
    {
        $operator = User::factory()->create(['name' => 'Nail', 'role' => 'operator']);
        $otherOperator = User::factory()->create(['role' => 'operator']);
        $finance = User::factory()->create(['role' => 'finance']);
        $category = ExpenseCategory::factory()->create();
        Expense::factory()->create([
            'user_id' => $operator->id,
            'expense_category_id' => $category->id,
            'description' => 'Servis unit Nail',
            'evidence_missing_reason' => 'Nota tertinggal di lokasi servis.',
        ]);
        FundRequest::factory()->create([
            'user_id' => $operator->id,
            'expense_category_id' => $category->id,
            'purpose' => 'BBM untuk unit Nail',
            'evidence_missing_reason' => 'Struk tidak tersedia.',
        ]);
        Expense::factory()->create([
            'user_id' => $otherOperator->id,
            'description' => 'Catatan rahasia operator lain',
        ]);

        $this->actingAs($operator)
            ->put(route('payout-account.update'), [
                'bank_name' => 'Bank Rahasia',
                'bank_account_name' => 'Nail Operator',
                'bank_account_number' => '9876543210',
            ])
            ->assertRedirect(route('payout-account.edit'));

        $this->actingAs($finance)
            ->get(route('operator-history.show', $operator))
            ->assertOk()
            ->assertSee('Servis unit Nail')
            ->assertSee('BBM untuk unit Nail')
            ->assertSee('Nota tertinggal di lokasi servis.')
            ->assertSee('9876543210')
            ->assertDontSee('Catatan rahasia operator lain');

        $this->actingAs($otherOperator)
            ->get(route('operator-history.show', $operator))
            ->assertForbidden();

        $this->get(route('fund-requests.index', ['q' => 'BBM untuk unit Nail']))
            ->assertOk()
            ->assertSeeText('0 permintaan ditemukan');
    }

    public function test_director_can_view_only_their_own_fund_requests_and_cannot_review_others(): void
    {
        Storage::fake('local');
        $owner = User::factory()->create(['role' => 'owner']);
        $operator = User::factory()->create(['role' => 'operator']);
        $anotherOperator = User::factory()->create(['role' => 'operator']);
        $category = ExpenseCategory::factory()->create();
        $finance = User::factory()->create(['role' => 'finance']);
        $fundRequest = FundRequest::factory()->create([
            'user_id' => $operator->id,
            'expense_category_id' => $category->id,
            'requested_amount' => 50000,
            'approved_amount' => 50000,
            'disbursed_amount' => 50000,
            'disbursement_method' => FundRequest::DISBURSEMENT_TRANSFER,
            'disbursed_by' => $finance->id,
            'status' => FundRequest::STATUS_DISBURSED,
            'purpose' => 'Transfer untuk operator pertama',
        ]);
        FundRequest::factory()->create([
            'user_id' => $anotherOperator->id,
            'expense_category_id' => $category->id,
            'purpose' => 'Permintaan operator kedua',
        ]);
        $directorRequest = FundRequest::factory()->create([
            'user_id' => $owner->id,
            'expense_category_id' => $category->id,
            'purpose' => 'Pengajuan khusus Direktur',
        ]);
        $evidencePath = UploadedFile::fake()
            ->image('ss-transfer.png')
            ->store('fund-requests/'.$fundRequest->id.'/disbursement', 'local');
        $fundRequest->update(['disbursement_evidence_path' => $evidencePath]);

        $this->actingAs($operator)
            ->put(route('payout-account.update'), [
                'bank_name' => 'Bank Rahasia',
                'bank_account_name' => 'Operator Pertama',
                'bank_account_number' => '9876543210',
            ])
            ->assertRedirect(route('payout-account.edit'));

        $this->actingAs($owner)
            ->get(route('fund-requests.index'))
            ->assertOk()
            ->assertSee($directorRequest->requestNumber())
            ->assertSee('Pengajuan khusus Direktur')
            ->assertDontSee('Transfer untuk operator pertama')
            ->assertDontSee('Permintaan operator kedua');

        $this->get(route('fund-requests.disbursement-evidence', $fundRequest))
            ->assertNotFound();

        $this->post(route('fund-requests.review', $fundRequest), [
            'status' => FundRequest::STATUS_APPROVED,
            'approved_amount' => 50000,
        ])->assertForbidden();

        $this->post(route('fund-requests.disburse', $fundRequest), [
            'disbursed_amount' => 50000,
            'disbursement_method' => FundRequest::DISBURSEMENT_TRANSFER,
            'disbursed_date' => today()->toDateString(),
        ])->assertForbidden();

        $this->get(route('operator-history.show', $operator))
            ->assertForbidden();
    }
}
