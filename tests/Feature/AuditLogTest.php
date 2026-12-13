<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Delivery;
use App\Models\DeliveryOrder;
use App\Models\DeliveryOrderPayment;
use App\Models\Equipment;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\FundRequest;
use App\Models\User;
use App\Models\WorkLog;
use App\Services\AuditTrail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use LogicException;
use Tests\TestCase;

class AuditLogTest extends TestCase
{
    use RefreshDatabase;

    public function test_finance_audit_index_guides_and_filters_by_category_and_search(): void
    {
        $finance = User::factory()->create(['role' => 'finance']);
        AuditLog::query()->create([
            'actor_id' => $finance->id,
            'event' => 'expense.submitted',
            'auditable_type' => Expense::class,
            'auditable_id' => 1,
            'summary' => 'Pengeluaran khusus dicatat',
            'changes' => [],
        ]);
        AuditLog::query()->create([
            'actor_id' => $finance->id,
            'event' => 'user.updated',
            'auditable_type' => User::class,
            'auditable_id' => 2,
            'summary' => 'Akun pengguna diperbarui',
            'changes' => [],
        ]);

        $this->actingAs($finance)
            ->get(route('audit-logs.index'))
            ->assertOk()
            ->assertSeeText('Cara memakai Riwayat Aktivitas')
            ->assertSeeText('Shortcut riwayat')
            ->assertViewHas('categoryCounts', fn (array $counts): bool => $counts['all'] === 2
                && $counts['finance'] === 1
                && $counts['account'] === 1);

        $this->get(route('audit-logs.index', ['category' => 'finance']))
            ->assertOk()
            ->assertViewHas('logs', fn ($logs): bool => $logs->total() === 1);

        $this->get(route('audit-logs.index', ['q' => 'Akun pengguna']))
            ->assertOk()
            ->assertViewHas('logs', fn ($logs): bool => $logs->total() === 1);

        $this->get(route('audit-logs.index', ['category' => 'invalid']))
            ->assertSessionHasErrors('category');
    }

    public function test_finance_audit_history_renders_nested_change_values_as_json(): void
    {
        $finance = User::factory()->create(['role' => 'finance']);
        AuditLog::query()->create([
            'actor_id' => $finance->id,
            'event' => 'expense.updated',
            'auditable_type' => Expense::class,
            'auditable_id' => 1,
            'summary' => 'Rincian pengeluaran diperbarui',
            'changes' => [
                'details' => [
                    'old' => ['liters' => 10, 'unit' => 'L'],
                    'new' => ['liters' => 15, 'unit' => 'L'],
                ],
            ],
        ]);

        $this->actingAs($finance)
            ->get(route('audit-logs.index', ['category' => 'finance']))
            ->assertOk()
            ->assertSee('{"liters":10,"unit":"L"}')
            ->assertSee('{"liters":15,"unit":"L"}');
    }

    public function test_finance_can_view_audit_history_but_operators_cannot(): void
    {
        $finance = User::factory()->create(['role' => 'finance']);
        $operator = User::factory()->create(['role' => 'operator']);
        AuditLog::query()->create([
            'actor_id' => $finance->id,
            'event' => 'expense.submitted',
            'auditable_type' => Expense::class,
            'auditable_id' => 42,
            'summary' => 'Pengeluaran diajukan',
            'changes' => ['status' => ['old' => null, 'new' => Expense::STATUS_PENDING]],
        ]);
        AuditLog::query()->create([
            'actor_id' => $finance->id,
            'event' => 'fund_request.disbursed',
            'auditable_type' => FundRequest::class,
            'auditable_id' => 73,
            'summary' => 'Dana operasional dicairkan',
            'changes' => ['status' => ['old' => 'approved', 'new' => 'disbursed']],
        ]);

        $this->actingAs($finance)
            ->get(route('audit-logs.index'))
            ->assertOk()
            ->assertSee('Riwayat aktivitas')
            ->assertSee('Pengeluaran diajukan')
            ->assertSee('Dana operasional dicairkan')
            ->assertDontSee('fund_request.disbursed')
            ->assertDontSee('expense.submitted');

        $this->actingAs($operator)
            ->get(route('audit-logs.index'))
            ->assertForbidden();

        auth()->logout();
        $this->get(route('audit-logs.index'))->assertRedirect(route('login'));
    }

    public function test_finance_audit_history_includes_order_delivery_and_payment_changes(): void
    {
        $finance = User::factory()->create(['role' => 'finance']);
        AuditLog::query()->create([
            'actor_id' => $finance->id,
            'event' => 'delivery_order.created',
            'auditable_type' => DeliveryOrder::class,
            'auditable_id' => 12,
            'summary' => 'Pesanan Pelanggan Rahasia dibuat',
            'changes' => ['customer_name' => ['old' => null, 'new' => 'Pelanggan Rahasia']],
        ]);
        AuditLog::query()->create([
            'actor_id' => $finance->id,
            'event' => 'delivery.completed',
            'auditable_type' => Delivery::class,
            'auditable_id' => 34,
            'summary' => 'Perjalanan kendaraan B 1234 XYZ diselesaikan',
            'changes' => ['vehicle_plate' => ['old' => null, 'new' => 'B 1234 XYZ']],
        ]);
        AuditLog::query()->create([
            'actor_id' => $finance->id,
            'event' => 'delivery_order.payment_recorded',
            'auditable_type' => DeliveryOrderPayment::class,
            'auditable_id' => 56,
            'summary' => 'Pembayaran TRF-SECRET dicatat',
            'changes' => ['payment_reference' => ['old' => null, 'new' => 'TRF-SECRET']],
        ]);

        $this->actingAs($finance)
            ->get(route('audit-logs.index'))
            ->assertOk()
            ->assertSee('Pelanggan Rahasia')
            ->assertSee('B 1234 XYZ')
            ->assertSee('TRF-SECRET')
            ->assertViewHas('categoryCounts', fn (array $counts): bool => $counts['finance'] === 3);

        $this->get(route('audit-logs.index', ['category' => 'finance']))
            ->assertOk()
            ->assertSee('Pelanggan Rahasia')
            ->assertSee('B 1234 XYZ')
            ->assertSee('TRF-SECRET');
    }

    public function test_expense_submission_and_review_are_audited_and_rendered_safely(): void
    {
        Storage::fake('local');
        $operator = User::factory()->create(['name' => 'Operator Lapangan', 'role' => 'operator']);
        $finance = User::factory()->create(['name' => 'Tim Keuangan', 'role' => 'finance']);
        $category = ExpenseCategory::factory()->create();

        $this->actingAs($operator)
            ->post(route('expenses.store'), [
                'expense_category_id' => $category->id,
                'amount' => 275000,
                'description' => 'Pembelian solar',
                'evidence' => UploadedFile::fake()->image('nota.png'),
            ])
            ->assertRedirect(route('expenses.index'));

        $expense = Expense::query()->sole();

        $this->actingAs($finance)
            ->post(route('expenses.review', $expense), [
                'status' => Expense::STATUS_REJECTED,
                'review_note' => '<script>alert("x")</script> Mohon lampirkan nota.',
            ])
            ->assertRedirect(route('expenses.index'));

        $this->assertDatabaseCount('audit_logs', 2);
        $this->assertDatabaseHas('audit_logs', [
            'actor_id' => $operator->id,
            'event' => 'expense.submitted',
            'auditable_type' => Expense::class,
            'auditable_id' => $expense->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'actor_id' => $finance->id,
            'event' => 'expense.reviewed',
            'auditable_type' => Expense::class,
            'auditable_id' => $expense->id,
        ]);

        $this->actingAs($finance)
            ->get(route('audit-logs.index'))
            ->assertOk()
            ->assertSee('&lt;script&gt;', false)
            ->assertDontSee('<script>alert("x")</script>', false);
    }

    public function test_work_log_completion_and_automatic_approval_are_audited(): void
    {
        Storage::fake('local');
        $this->travelTo('2026-12-05 07:00:00');
        $operator = User::factory()->create(['role' => 'operator']);
        $equipment = Equipment::factory()->create();

        $this->actingAs($operator)
            ->post(route('work-logs.store'), [
                'equipment_id' => $equipment->id,
                'description' => 'Mengangkut material',
            ])
            ->assertRedirect(route('work-logs.index'));

        $workLog = WorkLog::query()->sole();

        $this->travelTo('2026-12-05 17:00:00');
        $this->post(route('work-logs.finish.store', $workLog), [
            'evidence' => UploadedFile::fake()->image('aktivitas.png'),
        ])->assertRedirect(route('work-logs.index'));

        $this->assertDatabaseCount('audit_logs', 2);
        $this->assertDatabaseHas('audit_logs', [
            'actor_id' => $operator->id,
            'event' => 'work_log.started',
            'auditable_type' => WorkLog::class,
            'auditable_id' => $workLog->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'actor_id' => $operator->id,
            'event' => 'work_log.auto_approved',
            'auditable_type' => WorkLog::class,
            'auditable_id' => $workLog->id,
        ]);
    }

    public function test_user_changes_are_audited_without_storing_passwords(): void
    {
        $finance = User::factory()->create(['role' => 'finance']);
        $operator = User::factory()->create([
            'name' => 'Operator Lama',
            'email' => 'operator-lama@example.com',
            'role' => 'operator',
        ]);

        $this->actingAs($finance)
            ->post(route('users.store'), [
                'name' => 'Operator Baru',
                'email' => 'operator-baru@example.com',
                'role' => 'operator',
                'password' => 'strong-password-123',
                'password_confirmation' => 'strong-password-123',
            ])
            ->assertRedirect(route('users.index'));

        $createdUser = User::query()->where('email', 'operator-baru@example.com')->sole();

        $this->patch(route('users.update', $operator), [
            'name' => 'Operator Diperbarui',
            'email' => 'operator-diperbarui@example.com',
            'role' => 'finance',
            'is_active' => '1',
            'password' => 'replacement-password-123',
            'password_confirmation' => 'replacement-password-123',
        ])->assertRedirect(route('users.index'));

        $logs = AuditLog::query()->where('auditable_type', User::class)->orderBy('id')->get();

        $this->assertSame(2, $logs->count());
        $this->assertSame('user.created', $logs[0]->event);
        $this->assertSame('user.updated', $logs[1]->event);
        $this->assertSame($createdUser->id, $logs[0]->auditable_id);
        $this->assertTrue($logs[1]->changes['password_changed']);
        $this->assertSame('Operator Lama', $logs[1]->changes['name']['old']);
        $this->assertSame('Operator Diperbarui', $logs[1]->changes['name']['new']);
        $this->assertSame('operator-lama@example.com', $logs[1]->changes['email']['old']);
        $this->assertSame('operator-diperbarui@example.com', $logs[1]->changes['email']['new']);
        $this->assertSame('operator', $logs[1]->changes['role']['old']);
        $this->assertSame('finance', $logs[1]->changes['role']['new']);

        $serializedLogs = json_encode($logs->toArray(), JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString('strong-password-123', $serializedLogs);
        $this->assertStringNotContainsString('replacement-password-123', $serializedLogs);
        $this->assertStringNotContainsString('"password"', strtolower($serializedLogs));
        $this->assertTrue(Hash::check('replacement-password-123', $operator->fresh()->password));
    }

    public function test_equipment_creation_is_audited(): void
    {
        $manager = User::factory()->create(['role' => 'operator']);

        $this->actingAs($manager)
            ->post(route('equipment.store'), [
                'code' => 'DT-14',
                'name' => 'Dump Truck 14',
                'type' => 'dump_truck',
            ])
            ->assertRedirect(route('equipment.index'));

        $equipment = Equipment::query()->sole();

        $this->assertDatabaseHas('audit_logs', [
            'actor_id' => $manager->id,
            'event' => 'equipment.created',
            'auditable_type' => Equipment::class,
            'auditable_id' => $equipment->id,
        ]);
    }

    public function test_sensitive_values_are_removed_from_audit_changes(): void
    {
        $actor = User::factory()->create(['role' => 'finance']);
        $subject = User::factory()->create(['role' => 'operator']);

        $log = app(AuditTrail::class)->record(
            $actor,
            'user.updated',
            $subject,
            'Pengaturan akun diperbarui',
            [
                'password' => 'private-password',
                'details' => [
                    'access_token' => 'private-token',
                    'role' => ['old' => 'operator', 'new' => 'finance'],
                ],
            ],
        );

        $this->assertSame([
            'details' => [
                'role' => ['old' => 'operator', 'new' => 'finance'],
            ],
        ], $log->changes);
        $this->assertStringNotContainsString('private-password', json_encode($log->changes, JSON_THROW_ON_ERROR));
        $this->assertStringNotContainsString('private-token', json_encode($log->changes, JSON_THROW_ON_ERROR));
    }

    public function test_audit_records_cannot_be_updated_or_deleted(): void
    {
        $actor = User::factory()->create(['role' => 'finance']);
        $log = AuditLog::query()->create([
            'actor_id' => $actor->id,
            'event' => 'user.created',
            'auditable_type' => User::class,
            'auditable_id' => $actor->id,
            'summary' => 'Akun dibuat',
        ]);

        try {
            $log->update(['summary' => 'Diubah']);
            $this->fail('Audit record updates should be rejected.');
        } catch (LogicException $exception) {
            $this->assertSame('Audit records are immutable.', $exception->getMessage());
        }

        try {
            $log->delete();
            $this->fail('Audit record deletion should be rejected.');
        } catch (LogicException $exception) {
            $this->assertSame('Audit records are immutable.', $exception->getMessage());
        }

        $this->assertDatabaseHas('audit_logs', [
            'id' => $log->id,
            'summary' => 'Akun dibuat',
        ]);
    }
}
