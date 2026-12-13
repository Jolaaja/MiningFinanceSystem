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
        Storage::fake('local');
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
            ->assertSee('Kirim pengajuan ulang')
            ->assertSeeText('Cara mengisi pengeluaran')
            ->assertSeeText('Shortcut pengeluaran');

        $this->post(route('expenses.resubmit.store', $expense), [
            'expense_category_id' => $category->id,
            'equipment_id' => $equipment->id,
            'amount' => 275000,
            'description' => 'Pembelian dengan rincian lengkap',
            'evidence_missing_reason' => 'Nota tidak tersedia di lokasi.',
        ])->assertSessionHasErrors('evidence');

        $this->post(route('expenses.resubmit.store', $expense), [
            'expense_category_id' => $category->id,
            'equipment_id' => $equipment->id,
            'amount' => 275000,
            'description' => 'Pembelian dengan rincian lengkap',
            'evidence' => UploadedFile::fake()->image('nota-baru.png'),
        ])->assertRedirect(route('expenses.index'));

        $newExpense = Expense::query()->where('resubmitted_from_id', $expense->id)->sole();
        $this->assertSame(Expense::STATUS_REJECTED, $expense->fresh()->status);
        $this->assertSame('Mohon jelaskan rincian pembelian.', $expense->fresh()->review_note);
        $this->assertSame(Expense::STATUS_PENDING, $newExpense->status);
        $this->assertSame('Pembelian dengan rincian lengkap', $newExpense->description);
        $this->assertTrue(Storage::disk('local')->exists($newExpense->evidence_path));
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

    public function test_expense_resubmission_requires_a_new_photo_even_when_previous_evidence_exists(): void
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
                'description' => 'Pengajuan dengan bukti sebelumnya',
                'evidence_missing_reason' => 'Bukti sebelumnya sudah ada.',
            ])->assertSessionHasErrors('evidence');

        $this->post(route('expenses.resubmit.store', $expense), [
            'expense_category_id' => $category->id,
            'amount' => 275000,
            'description' => 'Pengajuan dengan foto bukti baru',
            'evidence' => UploadedFile::fake()->image('receipt-updated.jpg'),
        ])
            ->assertRedirect(route('expenses.index'));

        $newExpense = Expense::query()->where('resubmitted_from_id', $expense->id)->sole();
        $this->assertNotSame($evidencePath, $newExpense->evidence_path);
        $this->assertNull($newExpense->evidence_missing_reason);
        Storage::disk('local')->assertExists($evidencePath);
        Storage::disk('local')->assertExists($newExpense->evidence_path);
    }

    public function test_operator_can_resubmit_and_confirm_a_rejected_work_log(): void
    {
        Storage::fake('local');
        $this->freezeTime();
        $operator = User::factory()->create(['role' => 'operator']);
        $finance = User::factory()->create(['role' => 'finance']);
        $equipment = Equipment::factory()->create();
        $workLog = WorkLog::factory()->create([
            'user_id' => $operator->id,
            'equipment_id' => $equipment->id,
            'work_date' => today()->toDateString(),
            'start_time' => '20:00',
            'end_time' => '06:00',
            'status' => WorkLog::STATUS_REJECTED,
            'review_note' => 'Pilih unit yang sesuai.',
        ]);

        $this->actingAs($operator)
            ->post(route('work-logs.resubmit.store', $workLog), [
                'equipment_id' => $equipment->id,
                'description' => 'Shift malam dengan unit yang benar',
            ])
            ->assertSessionHasErrors('evidence');

        $this->post(route('work-logs.resubmit.store', $workLog), [
            'equipment_id' => $equipment->id,
            'description' => 'Shift malam dengan unit yang benar',
            'evidence' => UploadedFile::fake()->image('shift-malam.png'),
        ])
            ->assertRedirect(route('work-logs.index'));

        $newWorkLog = WorkLog::query()->where('resubmitted_from_id', $workLog->id)->sole();
        $this->assertSame(WorkLog::STATUS_REJECTED, $workLog->fresh()->status);
        $this->assertSame('Pilih unit yang sesuai.', $workLog->fresh()->review_note);
        $this->assertSame(WorkLog::STATUS_PENDING, $newWorkLog->status);
        $this->assertSame('20:00', $newWorkLog->start_time);
        $this->assertSame('06:00', $newWorkLog->end_time);
        $this->assertTrue($newWorkLog->endsNextDay());
        $this->assertTrue(Storage::disk('local')->exists($newWorkLog->evidence_path));
        $this->assertSame(600, $newWorkLog->durationMinutes());
        $this->assertSame(0, $finance->notifications()->count());

        $this->post(route('work-logs.review', $newWorkLog), [
            'status' => WorkLog::STATUS_APPROVED,
        ])->assertRedirect(route('work-logs.index'));

        $this->assertSame(WorkLog::STATUS_APPROVED, $newWorkLog->fresh()->status);
        $this->assertSame(WorkLog::STATUS_APPROVED, $finance->notifications()->sole()->data['status']);

        $this->get(route('work-logs.resubmit', $workLog))->assertStatus(409);
        $this->assertDatabaseCount('work_logs', 2);
    }
}
