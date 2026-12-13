<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\Payroll;
use App\Models\PayrollItem;
use App\Models\PhotoEvidence;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PayrollWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_employee_index_guides_and_filters_by_status_and_search(): void
    {
        $finance = User::factory()->create(['role' => 'finance']);
        Employee::factory()->create(['name' => 'Sari Aktif', 'is_active' => true]);
        Employee::factory()->create(['name' => 'Budi Nonaktif', 'is_active' => false]);

        $this->actingAs($finance)
            ->get(route('employees.index'))
            ->assertOk()
            ->assertSeeText('Cara memakai Data Karyawan')
            ->assertSeeText('Shortcut karyawan')
            ->assertViewHas('statusCounts', [
                'all' => 2,
                'active' => 1,
                'inactive' => 1,
            ]);

        $this->get(route('employees.index', ['status' => 'inactive']))
            ->assertOk()
            ->assertViewHas('employees', fn ($employees): bool => $employees->total() === 1);

        $this->get(route('employees.index', ['q' => 'Sari']))
            ->assertOk()
            ->assertViewHas('employees', fn ($employees): bool => $employees->total() === 1);

        $this->get(route('employees.index', ['status' => 'invalid']))
            ->assertSessionHasErrors('status');
    }

    public function test_payroll_form_and_detail_guide_finance_through_the_workflow(): void
    {
        $finance = User::factory()->create(['role' => 'finance']);
        Employee::factory()->create([
            'name' => 'Sari Payroll',
            'monthly_salary_amount' => 5000000,
            'is_active' => true,
        ]);
        $payroll = Payroll::factory()->create([
            'payroll_month' => today()->startOfMonth()->toDateString(),
            'employee_name' => 'Sari Payroll',
            'base_salary_amount' => 5000000,
            'status' => Payroll::STATUS_UNPAID,
        ]);

        $this->actingAs($finance)
            ->get(route('payrolls.create', ['month' => today()->format('Y-m')]))
            ->assertOk()
            ->assertSeeText('Cara menyusun penggajian')
            ->assertSeeText('Shortcut penggajian');

        $this->get(route('payrolls.show', $payroll))
            ->assertOk()
            ->assertSeeText('Cara membaca rincian penggajian')
            ->assertSeeText('Shortcut rincian payroll')
            ->assertSeeText('Catat pembayaran gaji');
    }

    public function test_finance_payroll_index_guides_and_filters_by_payment_status(): void
    {
        $finance = User::factory()->create(['role' => 'finance']);
        Payroll::factory()->create([
            'payroll_month' => today()->startOfMonth()->toDateString(),
            'status' => Payroll::STATUS_UNPAID,
        ]);
        Payroll::factory()->create([
            'payroll_month' => today()->startOfMonth()->toDateString(),
            'status' => Payroll::STATUS_PAID,
            'paid_date' => today()->toDateString(),
        ]);

        $this->actingAs($finance)
            ->get(route('payrolls.index', ['month' => today()->format('Y-m')]))
            ->assertOk()
            ->assertSeeText('Cara memakai Penggajian')
            ->assertSeeText('Shortcut penggajian')
            ->assertViewHas('statusCounts', [
                'all' => 2,
                'unpaid' => 1,
                'paid' => 1,
            ]);

        $this->get(route('payrolls.index', [
            'month' => today()->format('Y-m'),
            'status' => Payroll::STATUS_UNPAID,
        ]))
            ->assertOk()
            ->assertViewHas('payrolls', fn ($payrolls): bool => $payrolls->total() === 1);

        $this->get(route('payrolls.index', [
            'month' => today()->format('Y-m'),
            'status' => 'invalid',
        ]))
            ->assertSessionHasErrors('status');
    }

    public function test_finance_can_create_employee_and_monthly_payroll_with_snapshot_and_manual_items(): void
    {
        $this->freezeTime();
        $finance = User::factory()->create(['role' => 'finance']);

        $this->actingAs($finance)
            ->post(route('employees.store'), [
                'name' => 'Sari Karyawan',
                'position' => 'Operator',
                'monthly_salary_amount' => 5000000,
            ])
            ->assertRedirect(route('employees.index'));

        $employee = Employee::query()->sole();
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'employee.created',
            'auditable_type' => $employee->getMorphClass(),
            'auditable_id' => $employee->id,
        ]);

        $this->actingAs($finance)
            ->post(route('payrolls.store'), [
                'employee_id' => $employee->id,
                'payroll_month' => '2026-12',
                'items' => [
                    ['item_type' => PayrollItem::TYPE_EARNING, 'description' => 'Tunjangan makan', 'amount' => 300000],
                    ['item_type' => PayrollItem::TYPE_EARNING, 'description' => 'Lembur', 'amount' => 200000],
                    ['item_type' => PayrollItem::TYPE_DEDUCTION, 'description' => 'Potongan manual', 'amount' => 100000],
                    ['item_type' => '', 'description' => '', 'amount' => ''],
                ],
            ])
            ->assertRedirect(route('payrolls.index', ['month' => '2026-12']));

        $payroll = Payroll::query()->with('items')->sole();
        $this->assertSame(5000000, $payroll->base_salary_amount);
        $this->assertSame(500000, $payroll->items()->where('item_type', PayrollItem::TYPE_EARNING)->sum('amount'));
        $this->assertSame(100000, $payroll->items()->where('item_type', PayrollItem::TYPE_DEDUCTION)->sum('amount'));
        $this->assertSame(5400000, $payroll->netAmount());

        $this->actingAs($finance)
            ->patch(route('employees.update', $employee), [
                'name' => 'Sari Karyawan Baru',
                'position' => 'Operator Senior',
                'monthly_salary_amount' => 6000000,
                'is_active' => true,
            ])
            ->assertRedirect(route('employees.index'));

        $this->assertSame(6000000, $employee->fresh()->monthly_salary_amount);
        $this->assertSame('Sari Karyawan', $payroll->fresh()->employee_name);
        $this->assertSame(5000000, $payroll->fresh()->base_salary_amount);

        $this->actingAs($finance)
            ->post(route('payrolls.store'), [
                'employee_id' => $employee->id,
                'payroll_month' => '2026-12',
                'items' => [],
            ])
            ->assertSessionHasErrors([
                'employee_id' => 'Penggajian untuk karyawan dan bulan tersebut sudah tersedia.',
            ]);

        $this->assertDatabaseCount('payrolls', 1);
        $this->assertDatabaseHas('payrolls', [
            'id' => $payroll->id,
            'employee_name' => 'Sari Karyawan',
            'base_salary_amount' => 5000000,
            'status' => Payroll::STATUS_UNPAID,
        ]);
    }

    public function test_finance_cannot_create_payroll_with_deductions_over_gross_amount(): void
    {
        $finance = User::factory()->create(['role' => 'finance']);
        $employee = Employee::factory()->create(['monthly_salary_amount' => 5000000]);

        $this->actingAs($finance)
            ->post(route('payrolls.store'), [
                'employee_id' => $employee->id,
                'payroll_month' => '2026-12',
                'items' => [
                    ['item_type' => PayrollItem::TYPE_DEDUCTION, 'description' => 'Potongan berlebih', 'amount' => 5000001],
                ],
            ])
            ->assertSessionHasErrors('items');

        $this->assertDatabaseCount('payrolls', 0);
        $this->assertDatabaseCount('payroll_items', 0);
    }

    public function test_finance_can_update_unpaid_payroll_components_and_audit_the_total_change(): void
    {
        $finance = User::factory()->create(['role' => 'finance']);
        $payroll = Payroll::factory()->create(['base_salary_amount' => 5000000]);
        PayrollItem::factory()->create([
            'payroll_id' => $payroll->id,
            'item_type' => PayrollItem::TYPE_EARNING,
            'description' => 'Tunjangan lama',
            'amount' => 250000,
        ]);

        $this->actingAs($finance)
            ->put(route('payrolls.update', $payroll), [
                'items' => [
                    ['item_type' => PayrollItem::TYPE_EARNING, 'description' => 'Bonus', 'amount' => 500000],
                    ['item_type' => PayrollItem::TYPE_DEDUCTION, 'description' => 'Potongan', 'amount' => 100000],
                    ['item_type' => '', 'description' => '', 'amount' => ''],
                ],
            ])
            ->assertRedirect(route('payrolls.show', $payroll));

        $this->assertDatabaseCount('payroll_items', 2);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'payroll.updated',
            'auditable_type' => $payroll->getMorphClass(),
            'auditable_id' => $payroll->id,
        ]);
        $auditChanges = AuditLog::query()->where('event', 'payroll.updated')->sole()->changes;
        $this->assertSame(5250000, $auditChanges['net_amount']['old']);
        $this->assertSame(5400000, $auditChanges['net_amount']['new']);
        $this->assertSame('Tunjangan lama', $auditChanges['items']['old'][0]['description']);
        $this->assertSame('Bonus', $auditChanges['items']['new'][0]['description']);
        $this->assertSame(5400000, $payroll->fresh()->load('items')->netAmount());
    }

    public function test_only_finance_can_manage_employee_or_payroll_details(): void
    {
        $finance = User::factory()->create(['role' => 'finance']);
        $operator = User::factory()->create(['role' => 'operator']);
        $owner = User::factory()->create(['role' => 'owner']);
        $payroll = Payroll::factory()->create();

        $this->get(route('payrolls.index'))->assertRedirect(route('login'));
        $this->actingAs($operator)
            ->get(route('payrolls.index'))
            ->assertForbidden();
        $this->actingAs($operator)
            ->get(route('employees.index'))
            ->assertForbidden();
        $this->actingAs($owner)
            ->get(route('payrolls.show', $payroll))
            ->assertForbidden();
        $this->actingAs($owner)
            ->get(route('payrolls.index'))
            ->assertForbidden();
        $this->actingAs($operator)
            ->get(route('payrolls.summary'))
            ->assertForbidden();
        $this->actingAs($finance)
            ->get(route('payrolls.show', $payroll))
            ->assertOk()
            ->assertSeeText($payroll->employee_name);
        $this->actingAs($finance)
            ->get(route('payrolls.summary'))
            ->assertForbidden();
    }

    public function test_user_referenced_by_a_payroll_record_cannot_be_deleted(): void
    {
        $finance = User::factory()->create(['role' => 'finance']);
        $payrollCreator = User::factory()->create(['role' => 'finance']);
        $employee = Employee::factory()->create();
        Payroll::factory()->create([
            'employee_id' => $employee->id,
            'created_by' => $payrollCreator->id,
        ]);

        $this->actingAs($finance)
            ->delete(route('users.destroy', $payrollCreator))
            ->assertSessionHasErrors([
                'user' => 'Akun dengan riwayat keuangan atau operasional tidak dapat dihapus. Nonaktifkan akun agar riwayat tetap tersimpan.',
            ]);

        $this->assertModelExists($payrollCreator);
    }

    public function test_director_sees_monthly_payroll_totals_without_employee_details(): void
    {
        $this->freezeTime();
        $owner = User::factory()->create(['role' => 'owner']);
        $payroll = Payroll::factory()->create([
            'employee_name' => 'Nama Rahasia Karyawan',
            'payroll_month' => '2026-12-01',
            'base_salary_amount' => 5000000,
            'status' => Payroll::STATUS_PAID,
        ]);
        PayrollItem::factory()->create([
            'payroll_id' => $payroll->id,
            'item_type' => PayrollItem::TYPE_EARNING,
            'amount' => 300000,
        ]);
        PayrollItem::factory()->create([
            'payroll_id' => $payroll->id,
            'item_type' => PayrollItem::TYPE_DEDUCTION,
            'amount' => 100000,
        ]);
        Payroll::factory()->create([
            'employee_name' => 'Nama Karyawan Lain',
            'payroll_month' => '2026-12-01',
            'base_salary_amount' => 4000000,
            'status' => Payroll::STATUS_UNPAID,
        ]);

        $this->actingAs($owner)
            ->get(route('payrolls.summary', ['month' => '2026-12']))
            ->assertOk()
            ->assertSeeText('Rp 9.000.000')
            ->assertSeeText('Rp 300.000')
            ->assertSeeText('Rp 100.000')
            ->assertSeeText('Rp 9.200.000')
            ->assertSeeText('Rp 5.200.000')
            ->assertSeeText('Rp 4.000.000')
            ->assertDontSee('Nama Rahasia Karyawan')
            ->assertDontSee('Nama Karyawan Lain');
    }

    public function test_director_payroll_summary_guides_and_provides_shortcuts(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        Payroll::factory()->create([
            'payroll_month' => today()->startOfMonth()->toDateString(),
            'employee_name' => 'Nama Rahasia',
            'base_salary_amount' => 5000000,
            'status' => Payroll::STATUS_PAID,
        ]);

        $this->actingAs($owner)
            ->get(route('payrolls.summary', ['month' => today()->format('Y-m')]))
            ->assertOk()
            ->assertSeeText('Cara memakai Ringkasan Penggajian')
            ->assertSeeText('Shortcut ringkasan')
            ->assertSeeText('Bulan terpilih')
            ->assertSeeText('Laporan usaha')
            ->assertDontSeeText('Nama Rahasia');
    }

    public function test_monthly_report_subtracts_gross_payroll_and_weekly_report_excludes_it(): void
    {
        $this->freezeTime();
        $finance = User::factory()->create(['role' => 'finance']);
        $owner = User::factory()->create(['role' => 'owner']);
        $payroll = Payroll::factory()->create([
            'employee_name' => 'Nama Rahasia Payroll',
            'payroll_month' => today()->startOfMonth()->toDateString(),
            'base_salary_amount' => 5000000,
            'status' => Payroll::STATUS_UNPAID,
        ]);
        PayrollItem::factory()->create([
            'payroll_id' => $payroll->id,
            'item_type' => PayrollItem::TYPE_EARNING,
            'amount' => 300000,
        ]);
        PayrollItem::factory()->create([
            'payroll_id' => $payroll->id,
            'item_type' => PayrollItem::TYPE_DEDUCTION,
            'amount' => 100000,
        ]);

        $this->actingAs($finance)
            ->get(route('reports.index', ['month' => today()->format('Y-m')]))
            ->assertOk()
            ->assertViewHas('payrollCount', 1)
            ->assertViewHas('payrollBaseSalaryTotal', 5000000)
            ->assertViewHas('payrollEarningTotal', 300000)
            ->assertViewHas('payrollCostTotal', 5300000)
            ->assertViewHas('netOperatingResult', -5300000)
            ->assertSeeText('Beban gaji bruto')
            ->assertSeeText('Rp 5.300.000');

        $this->actingAs($owner)
            ->get(route('reports.index', ['month' => today()->format('Y-m')]))
            ->assertOk()
            ->assertSeeText('Rp 5.300.000')
            ->assertSee(route('payrolls.summary', ['month' => today()->format('Y-m')]))
            ->assertDontSee('Nama Rahasia Payroll');

        $this->actingAs($finance)
            ->get(route('reports.index', [
                'period' => 'week',
                'week_start' => today()->startOfMonth()->toDateString(),
            ]))
            ->assertOk()
            ->assertViewHas('payrollCostTotal', 0)
            ->assertViewHas('netOperatingResult', 0)
            ->assertSeeText('Payroll bulanan tidak dimasukkan ke laporan mingguan');
    }

    public function test_finance_must_attach_payment_evidence_and_paid_payroll_is_locked(): void
    {
        Storage::fake('local');
        $this->freezeTime();
        $finance = User::factory()->create(['role' => 'finance']);
        $owner = User::factory()->create(['role' => 'owner']);
        $payroll = Payroll::factory()->create(['status' => Payroll::STATUS_UNPAID]);

        $this->actingAs($finance)
            ->post(route('payrolls.payment.store', $payroll), [
                'paid_date' => today()->toDateString(),
                'payment_method' => Payroll::METHOD_TRANSFER,
            ])
            ->assertSessionHasErrors([
                'payment_evidence' => 'Foto bukti pembayaran wajib diunggah.',
            ]);

        $this->assertDatabaseHas('payrolls', [
            'id' => $payroll->id,
            'status' => Payroll::STATUS_UNPAID,
            'paid_date' => null,
        ]);

        $this->actingAs($finance)
            ->post(route('payrolls.payment.store', $payroll), [
                'paid_date' => today()->toDateString(),
                'payment_method' => Payroll::METHOD_TRANSFER,
                'payment_evidence' => UploadedFile::fake()->image('bukti-gaji.png'),
            ])
            ->assertRedirect(route('payrolls.show', $payroll));

        $payroll->refresh();
        $this->assertDatabaseHas('payrolls', [
            'id' => $payroll->id,
            'status' => Payroll::STATUS_PAID,
            'payment_method' => Payroll::METHOD_TRANSFER,
            'paid_by' => $finance->id,
        ]);
        $this->assertSame(today()->toDateString(), $payroll->paid_date->toDateString());
        $this->assertTrue(Storage::disk('local')->exists($payroll->payment_evidence_path));
        $photoEvidence = PhotoEvidence::query()
            ->where('evidenceable_type', $payroll->getMorphClass())
            ->where('evidenceable_id', $payroll->id)
            ->where('evidence_type', 'payroll_payment')
            ->sole();
        $this->assertSame(now()->toDateTimeString(), $photoEvidence->first_uploaded_at?->toDateTimeString());
        $this->actingAs($finance)
            ->get(route('payrolls.show', $payroll))
            ->assertOk()
            ->assertSeeText('Bukti dikunci setelah pembayaran penggajian dicatat.');
        $this->actingAs($finance)
            ->get(route('photo-evidences.status', $photoEvidence))
            ->assertOk()
            ->assertJsonPath('can_edit', false);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'payroll.paid',
            'auditable_type' => $payroll->getMorphClass(),
            'auditable_id' => $payroll->id,
        ]);

        $this->actingAs($finance)
            ->get(route('payrolls.payment-evidence', $payroll))
            ->assertOk();
        $this->actingAs($owner)
            ->get(route('payrolls.payment-evidence', $payroll))
            ->assertForbidden();
        $this->actingAs($finance)
            ->put(route('payrolls.update', $payroll), ['items' => []])
            ->assertStatus(409);
        $this->actingAs($finance)
            ->put(route('photo-evidences.update', $photoEvidence), [
                'evidence_'.$photoEvidence->id => UploadedFile::fake()->image('pengganti.png'),
            ])
            ->assertNotFound();
        $this->actingAs($finance)
            ->post(route('payrolls.payment.store', $payroll), [
                'paid_date' => today()->toDateString(),
                'payment_method' => Payroll::METHOD_CASH,
                'payment_evidence' => UploadedFile::fake()->image('bukti-kedua.png'),
            ])
            ->assertStatus(409);

        $this->assertDatabaseCount('photo_evidences', 1);
    }
}
