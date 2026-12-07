<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Equipment;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\User;
use App\Models\WorkLog;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PendingSubmissionEditTest extends TestCase
{
    use RefreshDatabase;

    public function test_field_manager_can_edit_a_pending_expense_and_finance_is_notified(): void
    {
        Storage::fake('local');
        $this->freezeTime();
        $operator = User::factory()->create(['role' => 'operator']);
        $finance = User::factory()->create(['role' => 'finance']);
        $category = ExpenseCategory::factory()->create();
        $previousEvidencePath = UploadedFile::fake()->image('previous-note.png')->store('expenses', 'local');
        $expense = Expense::factory()->create([
            'user_id' => $operator->id,
            'expense_category_id' => $category->id,
            'amount' => 100000,
            'description' => 'Rincian sebelumnya',
            'expense_date' => today()->toDateString(),
            'status' => Expense::STATUS_PENDING,
            'evidence_path' => $previousEvidencePath,
            'evidence_missing_reason' => 'Bukti belum tersedia.',
        ]);

        $this->actingAs($operator)
            ->get(route('expenses.edit', $expense))
            ->assertOk()
            ->assertSee('Rincian sebelumnya')
            ->assertSee('Ubah pengajuan pengeluaran')
            ->assertSee('Foto pengganti opsional')
            ->assertSee('Lihat foto pengeluaran saat ini');

        $this->put(route('expenses.update', $expense), [
            'expense_category_id' => $category->id,
            'equipment_id' => '',
            'amount' => 250000,
            'description' => 'Rincian yang sudah diperbaiki',
            'evidence' => UploadedFile::fake()->image('nota.png'),
        ])->assertRedirect(route('expenses.index'));

        $expense->refresh();
        $this->assertSame(250000, $expense->amount);
        $this->assertSame('Rincian yang sudah diperbaiki', $expense->description);
        $this->assertSame(Expense::STATUS_PENDING, $expense->status);
        $this->assertNotSame($previousEvidencePath, $expense->evidence_path);
        $this->assertTrue(Storage::disk('local')->exists($expense->evidence_path));
        $this->assertTrue(Storage::disk('local')->exists($previousEvidencePath));

        $audit = AuditLog::query()->where('event', 'expense.updated')->sole();
        $this->assertSame('Rincian sebelumnya', $audit->changes['description']['old']);
        $this->assertSame('Rincian yang sudah diperbaiki', $audit->changes['description']['new']);
        $this->assertSame(100000, $audit->changes['amount']['old']);
        $this->assertSame(250000, $audit->changes['amount']['new']);

        $notification = $finance->notifications()->sole();
        $this->assertSame(Expense::STATUS_PENDING, $notification->data['status']);
        $this->assertSame('Pengeluaran diperbarui, perlu ditinjau', $notification->data['title']);

        $replacementEvidencePath = $expense->evidence_path;
        $this->put(route('expenses.update', $expense), [
            'expense_category_id' => $category->id,
            'equipment_id' => '',
            'amount' => 300000,
            'description' => 'Ubah rincian tanpa mengganti foto',
        ])->assertRedirect(route('expenses.index'));

        $this->assertSame($replacementEvidencePath, $expense->fresh()->evidence_path);
    }

    public function test_field_manager_can_edit_a_pending_work_log_and_finance_is_notified(): void
    {
        Storage::fake('local');
        $this->freezeTime();
        $operator = User::factory()->create(['role' => 'operator']);
        $finance = User::factory()->create(['role' => 'finance']);
        $equipment = Equipment::factory()->create();
        $previousEvidencePath = UploadedFile::fake()->image('previous-activity.png')->store('work-logs', 'local');
        $workLog = WorkLog::factory()->create([
            'user_id' => $operator->id,
            'equipment_id' => $equipment->id,
            'work_date' => today()->toDateString(),
            'start_time' => '07:00',
            'end_time' => '12:00',
            'description' => 'Keterangan awal',
            'status' => WorkLog::STATUS_PENDING,
            'evidence_path' => $previousEvidencePath,
        ]);

        $this->actingAs($operator)
            ->get(route('work-logs.edit', $workLog))
            ->assertOk()
            ->assertSee('Keterangan awal')
            ->assertSee('Ubah aktivitas alat')
            ->assertDontSee('name="start_time"', false)
            ->assertDontSee('name="end_time"', false)
            ->assertSee('Foto pengganti opsional')
            ->assertSee('Lihat foto aktivitas alat saat ini');

        $this->put(route('work-logs.update', $workLog), [
            'equipment_id' => $equipment->id,
            'start_time' => '08:00',
            'end_time' => '17:00',
            'description' => 'Perubahan tanpa foto baru',
        ])->assertSessionHasErrors(['start_time', 'end_time']);

        $this->put(route('work-logs.update', $workLog), [
            'equipment_id' => $equipment->id,
            'description' => 'Keterangan yang diperbarui',
            'evidence' => UploadedFile::fake()->image('aktivitas.png'),
        ])->assertRedirect(route('work-logs.index'));

        $workLog->refresh();
        $this->assertSame('07:00', $workLog->start_time);
        $this->assertSame('12:00', $workLog->end_time);
        $this->assertSame('Keterangan yang diperbarui', $workLog->description);
        $this->assertSame(WorkLog::STATUS_PENDING, $workLog->status);
        $this->assertNotSame($previousEvidencePath, $workLog->evidence_path);
        $this->assertTrue(Storage::disk('local')->exists($workLog->evidence_path));
        $this->assertTrue(Storage::disk('local')->exists($previousEvidencePath));

        $audit = AuditLog::query()->where('event', 'work_log.updated')->sole();
        $this->assertSame('07:00', $audit->changes['start_time']['old']);
        $this->assertSame('07:00', $audit->changes['start_time']['new']);
        $this->assertSame('12:00', $audit->changes['end_time']['old']);
        $this->assertSame('12:00', $audit->changes['end_time']['new']);
        $this->assertSame('Keterangan yang diperbarui', $audit->changes['description']['new']);

        $notification = $finance->notifications()->sole();
        $this->assertSame(WorkLog::STATUS_PENDING, $notification->data['status']);
        $this->assertSame('Aktivitas alat diperbarui, perlu ditinjau', $notification->data['title']);

        $replacementEvidencePath = $workLog->evidence_path;
        $this->put(route('work-logs.update', $workLog), [
            'equipment_id' => $equipment->id,
            'description' => 'Ubah keterangan tanpa mengganti foto',
        ])->assertRedirect(route('work-logs.index'));

        $this->assertSame($replacementEvidencePath, $workLog->fresh()->evidence_path);
    }

    public function test_users_cannot_edit_another_operators_submission_or_any_reviewed_submission(): void
    {
        Storage::fake('local');
        $this->freezeTime();
        $operator = User::factory()->create(['role' => 'operator']);
        $otherOperator = User::factory()->create(['role' => 'operator']);
        $category = ExpenseCategory::factory()->create();
        $otherExpense = Expense::factory()->create([
            'user_id' => $otherOperator->id,
            'expense_category_id' => $category->id,
            'status' => Expense::STATUS_PENDING,
        ]);
        $reviewedExpense = Expense::factory()->create([
            'user_id' => $operator->id,
            'expense_category_id' => $category->id,
            'status' => Expense::STATUS_APPROVED,
        ]);
        $equipment = Equipment::factory()->create();
        $reviewedWorkLog = WorkLog::factory()->create([
            'user_id' => $operator->id,
            'equipment_id' => $equipment->id,
            'status' => WorkLog::STATUS_APPROVED,
        ]);

        $this->actingAs($operator)
            ->get(route('expenses.edit', $otherExpense))
            ->assertNotFound();

        $this->put(route('expenses.update', $otherExpense), [
            'expense_category_id' => $category->id,
            'amount' => 300000,
            'description' => 'Tidak boleh diubah',
            'evidence_missing_reason' => 'Tidak ada bukti.',
        ])->assertNotFound();

        $this->get(route('expenses.edit', $reviewedExpense))->assertStatus(409);
        $this->put(route('expenses.update', $reviewedExpense), [
            'expense_category_id' => $category->id,
            'amount' => 300000,
            'description' => 'Tidak boleh diubah',
            'evidence_missing_reason' => 'Tidak ada bukti.',
            'evidence' => UploadedFile::fake()->image('tidak-tersimpan.png'),
        ])->assertStatus(409);
        $this->get(route('work-logs.edit', $reviewedWorkLog))->assertStatus(409);
        $this->put(route('work-logs.update', $reviewedWorkLog), [
            'equipment_id' => $equipment->id,
            'start_time' => '08:00',
            'end_time' => '17:00',
            'description' => 'Tidak boleh diubah',
            'evidence' => UploadedFile::fake()->image('tidak-tersimpan.png'),
        ])->assertStatus(409);

        $this->assertDatabaseCount('audit_logs', 0);
        Storage::disk('local')->assertEmpty();
    }

    public function test_field_manager_cannot_edit_or_resubmit_previous_day_records(): void
    {
        $this->freezeTime();
        $manager = User::factory()->create(['role' => 'operator']);
        $category = ExpenseCategory::factory()->create();
        $equipment = Equipment::factory()->create();
        $yesterday = today()->subDay()->toDateString();
        $pendingExpense = Expense::factory()->create([
            'user_id' => $manager->id,
            'expense_category_id' => $category->id,
            'expense_date' => $yesterday,
            'status' => Expense::STATUS_PENDING,
        ]);
        $rejectedExpense = Expense::factory()->create([
            'user_id' => $manager->id,
            'expense_category_id' => $category->id,
            'expense_date' => $yesterday,
            'status' => Expense::STATUS_REJECTED,
        ]);
        $pendingWorkLog = WorkLog::factory()->create([
            'user_id' => $manager->id,
            'equipment_id' => $equipment->id,
            'work_date' => $yesterday,
            'status' => WorkLog::STATUS_PENDING,
        ]);
        $rejectedWorkLog = WorkLog::factory()->create([
            'user_id' => $manager->id,
            'equipment_id' => $equipment->id,
            'work_date' => $yesterday,
            'status' => WorkLog::STATUS_REJECTED,
        ]);

        $this->actingAs($manager)
            ->get(route('expenses.edit', $pendingExpense))
            ->assertStatus(409);
        $this->get(route('expenses.resubmit', $rejectedExpense))->assertStatus(409);
        $this->get(route('work-logs.edit', $pendingWorkLog))->assertStatus(409);
        $this->get(route('work-logs.resubmit', $rejectedWorkLog))->assertStatus(409);

        $this->assertSame(Expense::STATUS_PENDING, $pendingExpense->fresh()->status);
        $this->assertSame(Expense::STATUS_REJECTED, $rejectedExpense->fresh()->status);
        $this->assertSame(WorkLog::STATUS_PENDING, $pendingWorkLog->fresh()->status);
        $this->assertSame(WorkLog::STATUS_REJECTED, $rejectedWorkLog->fresh()->status);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_expense_edit_does_not_leave_evidence_if_finance_reviews_during_validation(): void
    {
        Storage::fake('local');
        $this->freezeTime();
        $operator = User::factory()->create(['role' => 'operator']);
        $category = ExpenseCategory::factory()->create();
        $expense = Expense::factory()->create([
            'user_id' => $operator->id,
            'expense_category_id' => $category->id,
            'expense_date' => today()->toDateString(),
            'status' => Expense::STATUS_PENDING,
            'evidence_path' => null,
        ]);
        $reviewedDuringValidation = false;

        DB::listen(function (QueryExecuted $query) use ($expense, &$reviewedDuringValidation): void {
            if (! $reviewedDuringValidation && str_contains($query->sql, 'expense_categories')) {
                Expense::query()->whereKey($expense->id)->update(['status' => Expense::STATUS_APPROVED]);
                $reviewedDuringValidation = true;
            }
        });

        $this->actingAs($operator)
            ->put(route('expenses.update', $expense), [
                'expense_category_id' => $category->id,
                'amount' => 250000,
                'description' => 'Perbaikan yang tidak lagi diperlukan',
                'evidence' => UploadedFile::fake()->image('nota.png'),
            ])
            ->assertStatus(409);

        $this->assertTrue($reviewedDuringValidation);
        $this->assertSame(Expense::STATUS_APPROVED, $expense->fresh()->status);
        $this->assertDatabaseCount('audit_logs', 0);
        Storage::disk('local')->assertEmpty();
    }

    public function test_work_log_edit_does_not_leave_evidence_if_finance_reviews_during_validation(): void
    {
        Storage::fake('local');
        $this->freezeTime();
        $operator = User::factory()->create(['role' => 'operator']);
        $equipment = Equipment::factory()->create();
        $workLog = WorkLog::factory()->create([
            'user_id' => $operator->id,
            'equipment_id' => $equipment->id,
            'work_date' => today()->toDateString(),
            'status' => WorkLog::STATUS_PENDING,
            'evidence_path' => null,
        ]);
        $reviewedDuringValidation = false;

        DB::listen(function (QueryExecuted $query) use ($workLog, &$reviewedDuringValidation): void {
            if (! $reviewedDuringValidation && str_contains($query->sql, 'equipment')) {
                WorkLog::query()->whereKey($workLog->id)->update(['status' => WorkLog::STATUS_APPROVED]);
                $reviewedDuringValidation = true;
            }
        });

        $this->actingAs($operator)
            ->put(route('work-logs.update', $workLog), [
                'equipment_id' => $equipment->id,
                'description' => 'Perbaikan yang tidak lagi diperlukan',
                'evidence' => UploadedFile::fake()->image('aktivitas.png'),
            ])
            ->assertStatus(409);

        $this->assertTrue($reviewedDuringValidation);
        $this->assertSame(WorkLog::STATUS_APPROVED, $workLog->fresh()->status);
        $this->assertDatabaseCount('audit_logs', 0);
        Storage::disk('local')->assertEmpty();
    }
}
