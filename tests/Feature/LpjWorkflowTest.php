<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Lpj;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LpjWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_finance_can_preview_and_submit_daily_lpj_for_director_approval(): void
    {
        $this->freezeTime();
        $finance = User::factory()->create(['role' => 'finance']);
        $owner = User::factory()->create(['role' => 'owner']);
        $category = ExpenseCategory::factory()->create(['name' => 'BBM / Solar']);
        $expense = Expense::factory()->create([
            'expense_category_id' => $category->id,
            'status' => Expense::STATUS_APPROVED,
            'expense_date' => today()->toDateString(),
            'amount' => 1500000,
        ]);
        $this->assertSame(1, Expense::query()->where('status', Expense::STATUS_APPROVED)
            ->whereDate('expense_date', today())
            ->count());

        $this->actingAs($finance)
            ->get(route('lpjs.create', [
                'lpj_type' => Lpj::TYPE_DAILY,
                'date' => today()->toDateString(),
            ]))
            ->assertOk()
            ->assertViewHas('expenses', fn ($expenses): bool => $expenses->count() === 1)
            ->assertSeeText('BUAT LPJ NKM')
            ->assertSeeText('Rp 1.500.000');

        $this->post(route('lpjs.store'), [
            'lpj_type' => Lpj::TYPE_DAILY,
            'date' => today()->toDateString(),
        ])->assertRedirect();

        $lpj = Lpj::query()->sole();
        $this->assertSame(Lpj::STATUS_PENDING, $lpj->status);
        $this->assertSame(1500000, $lpj->total_expense);
        $this->assertSame(1, $lpj->expenses()->count());
        $this->assertSame($expense->id, $lpj->expenses()->sole()->id);
        $this->assertStringStartsWith('LPJ/NKM/', $lpj->lpj_number);
        $this->assertSame(1, $owner->notifications()->count());

        $this->actingAs($owner)
            ->get(route('lpjs.show', $lpj))
            ->assertOk()
            ->assertSeeText($lpj->lpj_number)
            ->assertSeeText('Persetujuan Direktur');

        $this->actingAs($finance)
            ->get(route('lpjs.pdf', $lpj))
            ->assertOk()
            ->assertSeeText('LAPORAN PERTANGGUNGJAWABAN')
            ->assertSeeText('Unduh / Simpan PDF');

        $this->actingAs($owner)
            ->post(route('lpjs.review', $lpj), [
                'status' => Lpj::STATUS_APPROVED,
            ])->assertRedirect(route('lpjs.show', $lpj));

        $this->assertSame(Lpj::STATUS_APPROVED, $lpj->fresh()->status);
    }

    public function test_monthly_lpj_rejects_period_without_approved_expenses(): void
    {
        $finance = User::factory()->create(['role' => 'finance']);

        $this->actingAs($finance)
            ->post(route('lpjs.store'), [
                'lpj_type' => Lpj::TYPE_MONTHLY,
                'month' => today()->format('Y-m'),
            ])
            ->assertSessionHasErrors('lpj_type');

        $this->assertDatabaseCount('lpjs', 0);
    }

    public function test_owner_can_reject_lpj_and_non_owner_cannot_review(): void
    {
        $finance = User::factory()->create(['role' => 'finance']);
        $owner = User::factory()->create(['role' => 'owner']);
        $category = ExpenseCategory::factory()->create();
        Expense::factory()->create([
            'expense_category_id' => $category->id,
            'status' => Expense::STATUS_APPROVED,
            'expense_date' => today()->toDateString(),
        ]);

        $this->actingAs($finance)
            ->post(route('lpjs.store'), [
                'lpj_type' => Lpj::TYPE_DAILY,
                'date' => today()->toDateString(),
            ])
            ->assertRedirect();
        $lpj = Lpj::query()->sole();

        $this->actingAs($owner)
            ->post(route('lpjs.review', $lpj), [
                'status' => Lpj::STATUS_CORRECTION_REQUIRED,
                'review_note' => 'Lampiran bukti tidak lengkap.',
            ])
            ->assertRedirect(route('lpjs.show', $lpj));

        $this->assertSame(Lpj::STATUS_CORRECTION_REQUIRED, $lpj->fresh()->status);
        $this->assertSame('Lampiran bukti tidak lengkap.', $lpj->fresh()->review_note);

        $this->actingAs($finance)
            ->post(route('lpjs.review', $lpj), [
                'status' => Lpj::STATUS_APPROVED,
            ])
            ->assertForbidden();
    }
}
