<?php

namespace Tests\Feature;

use App\Models\Equipment;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\User;
use App\Models\WorkLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SubmissionResubmissionTest extends TestCase
{
    use RefreshDatabase;

    public function test_operator_can_correct_and_resubmit_a_rejected_expense_without_replacing_its_history(): void
    {
        $this->freezeTime();
        $operator = User::factory()->create(['role' => 'operator']);
        $finance = User::factory()->create(['role' => 'finance']);
        $category = ExpenseCategory::factory()->create();
        $equipment = Equipment::factory()->create();
        $expense = Expense::factory()->create([
            'user_id' => $operator->id,
            'expense_category_id' => $category->id,
            'equipment_id' => $equipment->id,
            'expense_date' => today()->toDateString(),
            'status' => Expense::STATUS_REJECTED,
            'review_note' => 'Mohon jelaskan rincian pembelian.',
        ]);

        $this->actingAs($operator)
            ->get(route('expenses.resubmit', $expense))
            ->assertOk()
            ->assertSee('Mohon jelaskan rincian pembelian.')
            ->assertSee('Kirim pengajuan ulang');

        $this->post(route('expenses.resubmit.store', $expense), [
            'expense_category_id' => $category->id,
            'equipment_id' => $equipment->id,
            'amount' => 275000,
            'expense_date' => today()->toDateString(),
            'description' => 'Pembelian dengan rincian lengkap',
            'evidence_missing_reason' => 'Nota tidak tersedia di lokasi.',
        ])->assertRedirect(route('expenses.index'));

        $newExpense = Expense::query()->where('resubmitted_from_id', $expense->id)->sole();
        $this->assertSame(Expense::STATUS_REJECTED, $expense->fresh()->status);
        $this->assertSame('Mohon jelaskan rincian pembelian.', $expense->fresh()->review_note);
        $this->assertSame(Expense::STATUS_PENDING, $newExpense->status);
        $this->assertSame('Pembelian dengan rincian lengkap', $newExpense->description);
        $this->assertNull($newExpense->reviewed_by);
        $this->assertSame(1, $finance->notifications()->count());

        $this->get(route('expenses.resubmit', $expense))->assertStatus(409);
        $this->assertDatabaseCount('expenses', 2);
    }

    public function test_operator_cannot_resubmit_another_users_expense(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);
        $owner = User::factory()->create(['role' => 'operator']);
        $expense = Expense::factory()->create([
            'user_id' => $owner->id,
            'status' => Expense::STATUS_REJECTED,
        ]);

        $this->actingAs($operator)
            ->get(route('expenses.resubmit', $expense))
            ->assertNotFound();
    }

    public function test_resubmission_reuses_existing_evidence_without_a_missing_evidence_reason(): void
    {
        Storage::fake('local');
        $this->freezeTime();
        $operator = User::factory()->create(['role' => 'operator']);
        $category = ExpenseCategory::factory()->create();
        $evidencePath = UploadedFile::fake()->create('receipt.jpg', 10, 'image/jpeg')->store('expenses', 'local');
        $expense = Expense::factory()->create([
            'user_id' => $operator->id,
            'expense_category_id' => $category->id,
            'expense_date' => today()->toDateString(),
            'evidence_path' => $evidencePath,
            'status' => Expense::STATUS_REJECTED,
        ]);

        $this->actingAs($operator)
            ->post(route('expenses.resubmit.store', $expense), [
                'expense_category_id' => $category->id,
                'amount' => 275000,
                'expense_date' => today()->toDateString(),
                'description' => 'Pengajuan dengan bukti sebelumnya',
                'evidence_missing_reason' => 'Nota tidak tersedia.',
            ])
            ->assertRedirect(route('expenses.index'));

        $newExpense = Expense::query()->where('resubmitted_from_id', $expense->id)->sole();
        $this->assertSame($evidencePath, $newExpense->evidence_path);
        $this->assertNull($newExpense->evidence_missing_reason);
        Storage::disk('local')->assertExists($evidencePath);
    }

    public function test_operator_can_resubmit_a_rejected_work_log_as_a_new_pending_record(): void
    {
        $this->freezeTime();
        $operator = User::factory()->create(['role' => 'operator']);
        $finance = User::factory()->create(['role' => 'finance']);
        $equipment = Equipment::factory()->create();
        $workLog = WorkLog::factory()->create([
            'user_id' => $operator->id,
            'equipment_id' => $equipment->id,
            'work_date' => today()->toDateString(),
            'status' => WorkLog::STATUS_REJECTED,
            'review_note' => 'Pilih unit yang sesuai.',
        ]);

        $this->actingAs($operator)
            ->post(route('work-logs.resubmit.store', $workLog), [
                'equipment_id' => $equipment->id,
                'work_date' => today()->toDateString(),
                'start_time' => '20:00',
                'end_time' => '06:00',
                'description' => 'Shift malam dengan unit yang benar',
            ])
            ->assertRedirect(route('work-logs.index'));

        $newWorkLog = WorkLog::query()->where('resubmitted_from_id', $workLog->id)->sole();
        $this->assertSame(WorkLog::STATUS_REJECTED, $workLog->fresh()->status);
        $this->assertSame('Pilih unit yang sesuai.', $workLog->fresh()->review_note);
        $this->assertSame(WorkLog::STATUS_PENDING, $newWorkLog->status);
        $this->assertTrue($newWorkLog->endsNextDay());
        $this->assertSame(600, $newWorkLog->durationMinutes());
        $this->assertSame(1, $finance->notifications()->count());

        $this->get(route('work-logs.resubmit', $workLog))->assertStatus(409);
        $this->assertDatabaseCount('work_logs', 2);
    }
}
