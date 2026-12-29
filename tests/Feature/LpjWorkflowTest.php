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
            'evidence_path' => 'expenses/nota.png',
            'payment_evidence_path' => 'expenses/bukti-transfer.png',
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
        ])->assertRedirect(route('lpjs.show', Lpj::query()->sole()));

        $lpj = Lpj::query()->sole();
        $this->assertSame(Lpj::STATUS_DRAFT, $lpj->status);
        $this->assertSame(1500000, $lpj->total_expense);
        $this->assertSame(1, $lpj->expenses()->count());
        $this->assertSame($expense->id, $lpj->expenses()->sole()->id);
        $this->assertStringStartsWith('LPJ/NKM/', $lpj->lpj_number);
        $this->assertNull($lpj->submitted_at);
        $this->assertSame(0, $owner->notifications()->count());
        $this->assertDatabaseHas('audit_logs', [
            'auditable_type' => Lpj::class,
            'auditable_id' => $lpj->id,
            'event' => 'lpj.drafted',
        ]);

        $this->actingAs($finance)
            ->get(route('lpjs.show', $lpj))
            ->assertOk()
            ->assertSeeText($lpj->lpj_number)
            ->assertSeeText($expense->description)
            ->assertSeeText('Draft siap diajukan');

        $draftPdfResponse = $this->get(route('lpjs.pdf', $lpj))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', $draftPdfResponse->getContent());

        $this->actingAs($owner)
            ->post(route('lpjs.submit', $lpj))
            ->assertForbidden();

        $this->actingAs($finance)
            ->post(route('lpjs.submit', $lpj))
            ->assertRedirect(route('lpjs.show', $lpj));

        $this->post(route('lpjs.submit', $lpj))->assertStatus(409);

        $lpj->refresh();
        $this->assertSame(Lpj::STATUS_PENDING, $lpj->status);
        $this->assertNotNull($lpj->submitted_at);
        $this->assertSame(1, $owner->notifications()->count());
        $this->assertDatabaseHas('audit_logs', [
            'auditable_type' => Lpj::class,
            'auditable_id' => $lpj->id,
            'event' => 'lpj.submitted',
        ]);

        $this->from(route('lpjs.create', [
            'lpj_type' => Lpj::TYPE_DAILY,
            'date' => today()->toDateString(),
        ]))
            ->post(route('lpjs.store'), [
                'lpj_type' => Lpj::TYPE_DAILY,
                'date' => today()->toDateString(),
            ])
            ->assertSessionHasErrors('lpj_type');
        $this->assertDatabaseCount('lpjs', 1);

        $this->actingAs($owner)
            ->get(route('lpjs.show', $lpj))
            ->assertOk()
            ->assertSeeText($lpj->lpj_number)
            ->assertSeeText('2 lampiran')
            ->assertSee(route('expenses.evidence', $expense), false)
            ->assertSee(route('expenses.payment-evidence', $expense), false)
            ->assertSee('data-evidence-preview', false)
            ->assertDontSee('target="_blank"', false)
            ->assertSeeText('Persetujuan Direktur');

        $pdfResponse = $this->actingAs($finance)
            ->get(route('lpjs.pdf', $lpj))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', $pdfResponse->getContent());
        $this->assertStringContainsString('.pdf', $pdfResponse->headers->get('content-disposition'));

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

    public function test_future_lpj_periods_are_rejected_on_preview_and_submission(): void
    {
        $finance = User::factory()->create(['role' => 'finance']);
        $tomorrow = today()->addDay()->toDateString();
        $nextMonth = now()->addMonth()->format('Y-m');

        $this->actingAs($finance)
            ->get(route('lpjs.create', [
                'lpj_type' => Lpj::TYPE_DAILY,
                'date' => $tomorrow,
            ]))
            ->assertSessionHasErrors('date');

        $this->get(route('lpjs.create', [
            'lpj_type' => Lpj::TYPE_MONTHLY,
            'month' => $nextMonth,
        ]))->assertSessionHasErrors('month');

        $this->post(route('lpjs.store'), [
            'lpj_type' => Lpj::TYPE_MONTHLY,
            'month' => $nextMonth,
        ])->assertSessionHasErrors('month');

        $this->assertDatabaseCount('lpjs', 0);
    }

    public function test_monthly_lpj_includes_only_approved_expenses_from_the_selected_month(): void
    {
        $finance = User::factory()->create(['role' => 'finance']);
        $owner = User::factory()->create(['role' => 'owner']);
        $operator = User::factory()->create(['role' => 'operator']);
        $category = ExpenseCategory::factory()->create();
        $monthStart = now()->startOfMonth()->toDateString();
        $monthEnd = today()->toDateString();

        Expense::factory()->count(2)->create([
            'expense_category_id' => $category->id,
            'status' => Expense::STATUS_APPROVED,
            'expense_date' => $monthStart,
            'amount' => 100000,
        ]);
        Expense::factory()->create([
            'expense_category_id' => $category->id,
            'status' => Expense::STATUS_APPROVED,
            'expense_date' => now()->subMonth()->startOfMonth()->toDateString(),
            'amount' => 500000,
        ]);
        Expense::factory()->create([
            'expense_category_id' => $category->id,
            'status' => Expense::STATUS_PENDING,
            'expense_date' => $monthEnd,
            'amount' => 900000,
        ]);

        $this->actingAs($operator)
            ->get(route('lpjs.index'))
            ->assertForbidden();
        $this->actingAs($owner)
            ->get(route('lpjs.index'))
            ->assertOk();
        $this->get(route('lpjs.create'))->assertForbidden();

        $this->actingAs($finance)
            ->get(route('lpjs.create', [
                'lpj_type' => Lpj::TYPE_MONTHLY,
                'month' => now()->format('Y-m'),
            ]))
            ->assertOk()
            ->assertViewHas('expenses', fn ($expenses): bool => $expenses->count() === 2)
            ->assertSeeText('Rp 200.000');

        $this->post(route('lpjs.store'), [
            'lpj_type' => Lpj::TYPE_MONTHLY,
            'month' => now()->format('Y-m'),
        ])->assertRedirect();

        $lpj = Lpj::query()->sole();
        $this->assertSame(Lpj::STATUS_DRAFT, $lpj->status);
        $this->post(route('lpjs.submit', $lpj))->assertRedirect(route('lpjs.show', $lpj));
        $this->assertSame(Lpj::TYPE_MONTHLY, $lpj->lpj_type);
        $this->assertSame(Lpj::STATUS_PENDING, $lpj->fresh()->status);
        $this->assertSame(200000, $lpj->total_expense);
        $this->assertSame(2, $lpj->expenses()->count());
        $this->assertSame(now()->startOfMonth()->toDateString(), $lpj->period_start->toDateString());
        $this->assertSame(now()->endOfMonth()->toDateString(), $lpj->period_end->toDateString());
    }

    public function test_owner_can_request_corrections_and_finance_can_resubmit_the_lpj(): void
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
        $this->post(route('lpjs.submit', $lpj))->assertRedirect(route('lpjs.show', $lpj));

        $this->actingAs($owner)
            ->from(route('lpjs.show', $lpj))
            ->post(route('lpjs.review', $lpj), [
                'status' => Lpj::STATUS_REJECTED,
            ])
            ->assertSessionHasErrors([
                'review_note' => 'Catatan Direktur wajib diisi saat menolak atau meminta perbaikan LPJ.',
            ]);

        $this->assertSame(Lpj::STATUS_PENDING, $lpj->fresh()->status);

        $this->actingAs($owner)
            ->post(route('lpjs.review', $lpj), [
                'status' => Lpj::STATUS_CORRECTION_REQUIRED,
                'review_note' => 'Lampiran bukti tidak lengkap.',
            ])
            ->assertRedirect(route('lpjs.show', $lpj));

        $this->assertSame(Lpj::STATUS_CORRECTION_REQUIRED, $lpj->fresh()->status);
        $this->assertSame('Lampiran bukti tidak lengkap.', $lpj->fresh()->review_note);

        $this->actingAs($finance)
            ->from(route('lpjs.create', [
                'lpj_type' => Lpj::TYPE_DAILY,
                'date' => today()->toDateString(),
            ]))
            ->post(route('lpjs.store'), [
                'lpj_type' => Lpj::TYPE_DAILY,
                'date' => today()->toDateString(),
            ])
            ->assertSessionHasErrors('lpj_type');
        $this->assertDatabaseCount('lpjs', 1);

        $this->actingAs($finance)
            ->post(route('lpjs.review', $lpj), [
                'status' => Lpj::STATUS_APPROVED,
            ])
            ->assertForbidden();

        $this->actingAs($owner)
            ->post(route('lpjs.review', $lpj), [
                'status' => Lpj::STATUS_APPROVED,
            ])
            ->assertStatus(409);

        $this->actingAs($finance)
            ->get(route('lpjs.show', $lpj))
            ->assertOk()
            ->assertSeeText('Ajukan ulang setelah perbaikan');

        $this->post(route('lpjs.resubmit', $lpj))
            ->assertSessionHasErrors([
                'correction_response' => 'Tanggapan perbaikan wajib diisi.',
            ]);

        $this->post(route('lpjs.resubmit', $lpj), [
            'correction_response' => 'Sudah.',
        ])->assertSessionHasErrors([
            'correction_response' => 'Tanggapan perbaikan harus berisi minimal 10 karakter.',
        ]);

        $this->assertSame(Lpj::STATUS_CORRECTION_REQUIRED, $lpj->fresh()->status);

        $this->post(route('lpjs.resubmit', $lpj), [
            'correction_response' => 'Bukti transaksi sudah dilengkapi.',
        ])
            ->assertRedirect(route('lpjs.show', $lpj));

        $lpj->refresh();
        $this->assertSame(Lpj::STATUS_PENDING, $lpj->status);
        $this->assertSame('Lampiran bukti tidak lengkap.', $lpj->review_note);
        $this->assertSame('Bukti transaksi sudah dilengkapi.', $lpj->correction_response);
        $this->assertNull($lpj->director_reviewer_id);
        $this->assertNotNull($lpj->submitted_at);
        $this->assertSame(2, $owner->notifications()->count());
        $this->assertDatabaseHas('audit_logs', [
            'auditable_type' => Lpj::class,
            'auditable_id' => $lpj->id,
            'event' => 'lpj.resubmitted',
        ]);
        $this->actingAs($owner)
            ->get(route('lpjs.show', $lpj))
            ->assertOk()
            ->assertSeeText('Tanggapan Keuangan')
            ->assertSeeText('Bukti transaksi sudah dilengkapi.');

        $this->post(route('lpjs.review', $lpj), [
            'status' => Lpj::STATUS_APPROVED,
        ])
            ->assertRedirect(route('lpjs.show', $lpj));

        $this->assertSame(Lpj::STATUS_APPROVED, $lpj->fresh()->status);
    }
}
