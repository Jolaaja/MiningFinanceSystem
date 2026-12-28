<?php

namespace Tests\Feature;

use App\Models\Delivery;
use App\Models\DeliveryOrder;
use App\Models\DeliveryOrderPayment;
use App\Models\Expense;
use App\Models\FundRequest;
use App\Models\OtherIncome;
use App\Models\PhotoEvidence;
use App\Models\User;
use App\Models\WorkLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PhotoEvidenceWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_original_uploader_can_replace_photo_on_first_upload_day_and_status_updates(): void
    {
        $this->freezeTime();
        Storage::fake('local');
        $operator = User::factory()->create(['role' => 'finance']);
        $this->actingAs($operator);
        $expense = Expense::factory()->for($operator, 'submitter')->create([
            'expense_date' => today()->subDay(),
        ]);
        $previousPath = UploadedFile::fake()
            ->image('receipt-old.jpg')
            ->store('expenses/'.$expense->id, 'local');
        $expense->update(['evidence_path' => $previousPath]);
        $photoEvidence = $expense->photoEvidences()->sole();
        $firstUploadedAt = $photoEvidence->first_uploaded_at;
        $this->travel(2)->seconds();

        $this->from(route('expenses.index'))
            ->put(route('photo-evidences.update', $photoEvidence), [
                'evidence_'.$photoEvidence->id => UploadedFile::fake()->image('receipt-new.jpg'),
            ])
            ->assertRedirect(route('expenses.index'));

        $expense->refresh();
        $photoEvidence->refresh();
        $this->assertNotSame($previousPath, $expense->evidence_path);
        $this->assertSame($firstUploadedAt->toIso8601String(), $photoEvidence->first_uploaded_at->toIso8601String());
        $this->assertSame(now()->toIso8601String(), $photoEvidence->uploaded_at->toIso8601String());
        $this->assertSame($operator->id, $photoEvidence->uploaded_by);
        $this->assertSame($operator->id, $photoEvidence->last_uploaded_by);
        $this->assertSame(2, $photoEvidence->version);
        Storage::disk('local')->assertMissing($previousPath);
        Storage::disk('local')->assertExists($expense->evidence_path);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'photo_evidence.updated',
            'auditable_type' => Expense::class,
            'auditable_id' => $expense->id,
            'actor_id' => $operator->id,
        ]);

        $this->get(route('photo-evidences.status', $photoEvidence))
            ->assertOk()
            ->assertJsonPath('version', 2)
            ->assertJsonPath('uploaded_by', $operator->name)
            ->assertJsonPath('can_edit', true);
    }

    public function test_photo_replacement_is_rejected_after_first_upload_day(): void
    {
        $this->freezeTime();
        Storage::fake('local');
        $operator = User::factory()->create(['role' => 'finance']);
        $this->actingAs($operator);
        $expense = Expense::factory()->for($operator, 'submitter')->create();
        $previousPath = UploadedFile::fake()
            ->image('receipt-old.jpg')
            ->store('expenses/'.$expense->id, 'local');
        $expense->update(['evidence_path' => $previousPath]);
        $photoEvidence = $expense->photoEvidences()->sole();
        $this->travelTo(now()->addDay());

        $this->from(route('expenses.index'))
            ->put(route('photo-evidences.update', $photoEvidence), [
                'evidence_'.$photoEvidence->id => UploadedFile::fake()->image('receipt-late.jpg'),
            ])
            ->assertRedirect(route('expenses.index'))
            ->assertSessionHasErrors([
                'evidence_'.$photoEvidence->id => 'Foto hanya dapat diganti pada tanggal pertama foto tersebut diunggah.',
            ]);

        $this->assertSame($previousPath, $expense->fresh()->evidence_path);
        $this->assertSame(1, $photoEvidence->fresh()->version);
        Storage::disk('local')->assertExists($previousPath);
        $this->assertDatabaseMissing('audit_logs', ['event' => 'photo_evidence.updated']);
    }

    public function test_a_user_who_can_view_an_expense_cannot_replace_another_users_photo(): void
    {
        $this->freezeTime();
        Storage::fake('local');
        $operator = User::factory()->create(['role' => 'operator']);
        $finance = User::factory()->create(['role' => 'finance']);
        $this->actingAs($operator);
        $expense = Expense::factory()->for($operator, 'submitter')->create();
        $previousPath = UploadedFile::fake()
            ->image('receipt-old.jpg')
            ->store('expenses/'.$expense->id, 'local');
        $expense->update(['evidence_path' => $previousPath]);
        $photoEvidence = $expense->photoEvidences()->sole();

        $this->actingAs($finance)
            ->put(route('photo-evidences.update', $photoEvidence), [
                'evidence_'.$photoEvidence->id => UploadedFile::fake()->image('receipt-other-user.jpg'),
            ])
            ->assertNotFound();

        $this->assertSame($previousPath, $expense->fresh()->evidence_path);
        $this->assertSame(1, $photoEvidence->fresh()->version);
        Storage::disk('local')->assertExists($previousPath);
        $this->assertDatabaseMissing('audit_logs', ['event' => 'photo_evidence.updated']);
    }

    public function test_upload_metadata_is_registered_for_every_supported_photo_type(): void
    {
        $this->freezeTime();
        $operator = User::factory()->create(['role' => 'operator']);
        $finance = User::factory()->create(['role' => 'finance']);
        $this->actingAs($operator);

        $expense = Expense::factory()->for($operator, 'submitter')->create();
        $expense->update(['evidence_path' => 'expenses/'.$expense->id.'/receipt.jpg']);

        $workLog = WorkLog::factory()->create(['user_id' => $operator->id]);
        $workLog->update(['evidence_path' => 'work-logs/'.$workLog->id.'/activity.jpg']);

        $fundRequest = FundRequest::factory()->create(['user_id' => $operator->id]);
        $fundRequest->update(['evidence_path' => 'fund-requests/'.$fundRequest->id.'/settlement.jpg']);
        $this->actingAs($finance);
        $fundRequest->update([
            'disbursement_evidence_path' => 'fund-requests/'.$fundRequest->id.'/disbursement.jpg',
            'disbursed_by' => $finance->id,
            'return_evidence_path' => 'fund-requests/'.$fundRequest->id.'/return.jpg',
            'settlement_verified_by' => $finance->id,
        ]);
        $expense->update([
            'payment_evidence_path' => 'expenses/'.$expense->id.'/payment/transfer.jpg',
            'paid_by' => $finance->id,
        ]);

        $payment = DeliveryOrderPayment::factory()->create([
            'recorded_by' => $finance->id,
            'payment_evidence_path' => 'delivery-order-payments/1/customer-transfer.jpg',
        ]);
        $this->assertNotNull($payment->payment_evidence_path);
        $this->actingAs($operator);
        $delivery = Delivery::factory()->for(DeliveryOrder::factory(), 'order')->create([
            'submitted_by' => $operator->id,
        ]);
        $delivery->update([
            'ticket_evidence_path' => 'deliveries/'.$delivery->id.'/ticket.jpg',
            'departure_evidence_path' => 'deliveries/'.$delivery->id.'/departure.jpg',
            'arrival_evidence_path' => 'deliveries/'.$delivery->id.'/arrival.jpg',
            'unloading_evidence_path' => 'deliveries/'.$delivery->id.'/unloading.jpg',
            'ticket_evidence_captured_at' => now(),
            'departure_evidence_captured_at' => now(),
            'arrival_evidence_captured_at' => now(),
            'unloading_evidence_captured_at' => now(),
        ]);

        $this->assertSame(
            11,
            PhotoEvidence::query()->count(),
            PhotoEvidence::query()->orderBy('id')->pluck('evidence_type')->implode(', '),
        );
        $this->assertSame($operator->id, $expense->photoEvidences()->where('evidence_type', 'expense')->sole()->uploaded_by);
        $this->assertSame($finance->id, $expense->photoEvidences()->where('evidence_type', 'expense_payment')->sole()->uploaded_by);
        $this->assertSame($operator->id, $workLog->photoEvidences()->where('evidence_type', 'work_log')->sole()->uploaded_by);
        $this->assertSame($operator->id, $fundRequest->photoEvidences()->where('evidence_type', 'fund_request')->sole()->uploaded_by);
        $this->assertSame($finance->id, $fundRequest->photoEvidences()->where('evidence_type', 'fund_disbursement')->sole()->uploaded_by);
        $this->assertSame($finance->id, $fundRequest->photoEvidences()->where('evidence_type', 'fund_return')->sole()->uploaded_by);
        $this->assertSame($finance->id, $payment->photoEvidences()->sole()->uploaded_by);
        $this->assertSame(4, $delivery->photoEvidences()->count());
    }

    public function test_operator_can_view_own_other_income_photo_status_but_not_another_operators(): void
    {
        Storage::fake('local');
        $operator = User::factory()->create(['role' => 'operator']);
        $otherOperator = User::factory()->create(['role' => 'operator']);

        $this->actingAs($operator);
        $ownIncome = OtherIncome::factory()->create([
            'submitted_by' => $operator->id,
            'evidence_path' => UploadedFile::fake()->image('own-income.jpg')->store('other-incomes', 'local'),
        ]);
        $ownPhotoEvidence = $ownIncome->photoEvidences()->sole();

        $this->actingAs($otherOperator);
        $otherIncome = OtherIncome::factory()->create([
            'submitted_by' => $otherOperator->id,
            'evidence_path' => UploadedFile::fake()->image('other-income.jpg')->store('other-incomes', 'local'),
        ]);
        $otherPhotoEvidence = $otherIncome->photoEvidences()->sole();

        $this->actingAs($operator)
            ->get(route('photo-evidences.status', $ownPhotoEvidence))
            ->assertOk()
            ->assertJsonPath('can_edit', true);

        $this->get(route('photo-evidences.status', $otherPhotoEvidence))
            ->assertNotFound();
    }
}
