<?php

namespace Tests\Feature;

use App\Models\OtherIncome;
use App\Models\PhotoEvidence;
use App\Models\User;
use App\Notifications\SubmissionNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class OtherIncomeWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_other_income_index_guides_and_filters_by_status_shortcut(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);
        OtherIncome::factory()->create([
            'submitted_by' => $operator->id,
            'status' => OtherIncome::STATUS_PENDING,
        ]);
        OtherIncome::factory()->create([
            'submitted_by' => $operator->id,
            'status' => OtherIncome::STATUS_APPROVED,
        ]);
        OtherIncome::factory()->create([
            'submitted_by' => $operator->id,
            'status' => OtherIncome::STATUS_REJECTED,
        ]);

        $this->actingAs($operator)
            ->get(route('other-incomes.index'))
            ->assertOk()
            ->assertSeeText('Cara memakai Pemasukan lainnya')
            ->assertSeeText('Shortcut pemasukan lainnya')
            ->assertViewHas('statusCounts', [
                'all' => 3,
                'pending' => 1,
                'approved' => 1,
                'rejected' => 1,
            ]);

        $this->get(route('other-incomes.index', ['status' => OtherIncome::STATUS_APPROVED]))
            ->assertOk()
            ->assertViewHas('incomes', fn ($incomes): bool => $incomes->total() === 1);

        $this->get(route('other-incomes.index', ['status' => 'invalid']))
            ->assertSessionHasErrors('status');
    }

    public function test_other_income_create_guides_and_links_to_statuses(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);

        $this->actingAs($operator)
            ->get(route('other-incomes.create'))
            ->assertOk()
            ->assertSeeText('Cara mencatat pemasukan lain')
            ->assertSeeText('Shortcut pemasukan lainnya')
            ->assertSeeText('Menunggu tinjauan')
            ->assertSeeText('Yang ditolak')
            ->assertSee(route('other-incomes.index'));
    }

    public function test_manager_submits_other_income_with_photo_and_notifies_active_finance(): void
    {
        $this->freezeTime();
        Storage::fake('local');
        Notification::fake();
        $operator = User::factory()->create(['name' => 'Manager Lapangan', 'role' => 'operator']);
        $finance = User::factory()->create(['role' => 'finance']);
        $inactiveFinance = User::factory()->create(['role' => 'finance', 'is_active' => false]);
        $payload = [
            'income_type' => OtherIncome::TYPE_SERVICE,
            'source' => 'Jasa pengangkutan',
            'received_from' => 'PT Tambang Sentosa',
            'income_date' => today()->toDateString(),
            'amount' => 275000,
            'description' => 'Pembayaran jasa di luar pesanan.',
        ];

        $this->actingAs($operator)
            ->post(route('other-incomes.store'), $payload)
            ->assertRedirectBackWithErrors([
                'evidence' => 'Foto bukti pemasukan wajib diunggah.',
            ]);

        $this->assertDatabaseCount('other_incomes', 0);

        $this->post(route('other-incomes.store'), [
            ...$payload,
            'evidence' => UploadedFile::fake()->image('jasa.png'),
        ])->assertRedirect(route('other-incomes.index'));

        $income = OtherIncome::query()->sole();
        $photoEvidence = PhotoEvidence::query()->sole();

        $this->assertDatabaseHas('other_incomes', [
            'id' => $income->id,
            'status' => OtherIncome::STATUS_PENDING,
            'submitted_by' => $operator->id,
            'amount' => 275000,
        ]);
        $this->assertSame('other_income', $photoEvidence->evidence_type);
        $this->assertSame($income->evidence_path, $photoEvidence->file_path);
        Storage::disk('local')->assertExists($income->evidence_path);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'other_income.submitted',
            'auditable_type' => OtherIncome::class,
            'auditable_id' => $income->id,
            'actor_id' => $operator->id,
        ]);
        Notification::assertSentTo(
            [$finance],
            SubmissionNotification::class,
            fn (SubmissionNotification $notification): bool => $notification->subject === 'other_income'
                && $notification->subjectId === $income->id
                && $notification->status === OtherIncome::STATUS_PENDING,
        );
        Notification::assertNotSentTo([$inactiveFinance], SubmissionNotification::class);

        $previousPath = $income->evidence_path;
        $this->from(route('other-incomes.index'))
            ->put(route('photo-evidences.update', $photoEvidence), [
                'evidence_'.$photoEvidence->id => UploadedFile::fake()->image('jasa-replacement.png'),
            ])
            ->assertRedirect(route('other-incomes.index'));

        $income->refresh();
        $photoEvidence->refresh();
        $this->assertNotSame($previousPath, $income->evidence_path);
        $this->assertSame(2, $photoEvidence->version);
        Storage::disk('local')->assertMissing($previousPath);
        Storage::disk('local')->assertExists($income->evidence_path);
    }

    public function test_only_finance_can_review_other_income_and_submitter_receives_the_decision(): void
    {
        Notification::fake();
        $operator = User::factory()->create(['role' => 'operator']);
        $otherOperator = User::factory()->create(['role' => 'operator']);
        $finance = User::factory()->create(['role' => 'finance']);
        $owner = User::factory()->create(['role' => 'owner']);
        $income = OtherIncome::factory()->create([
            'submitted_by' => $operator->id,
            'status' => OtherIncome::STATUS_PENDING,
        ]);
        $otherIncome = OtherIncome::factory()->create([
            'submitted_by' => $otherOperator->id,
            'source' => 'Data milik manager lain',
        ]);

        $this->actingAs($owner)
            ->get(route('other-incomes.index'))
            ->assertForbidden();

        $this->actingAs($otherOperator)
            ->get(route('other-incomes.index'))
            ->assertOk()
            ->assertDontSeeText($income->source)
            ->assertSeeText($otherIncome->source);

        $this->post(route('other-incomes.review', $income), [
            'status' => OtherIncome::STATUS_REJECTED,
        ])->assertForbidden();

        $this->actingAs($finance)
            ->from(route('other-incomes.index'))
            ->post(route('other-incomes.review', $income), [
                'status' => OtherIncome::STATUS_REJECTED,
            ])
            ->assertRedirectBackWithErrors(['review_note']);

        $this->post(route('other-incomes.review', $income), [
            'status' => OtherIncome::STATUS_APPROVED,
        ])->assertRedirect(route('other-incomes.index'));

        $this->assertDatabaseHas('other_incomes', [
            'id' => $income->id,
            'status' => OtherIncome::STATUS_APPROVED,
            'reviewed_by' => $finance->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'other_income.reviewed',
            'auditable_type' => OtherIncome::class,
            'auditable_id' => $income->id,
            'actor_id' => $finance->id,
        ]);
        Notification::assertSentTo(
            [$operator],
            SubmissionNotification::class,
            fn (SubmissionNotification $notification): bool => $notification->subject === 'other_income'
                && $notification->subjectId === $income->id
                && $notification->status === OtherIncome::STATUS_APPROVED,
        );

        $this->post(route('other-incomes.review', $income), [
            'status' => OtherIncome::STATUS_REJECTED,
            'review_note' => 'Catatan lama',
        ])->assertConflict();
    }

    public function test_finance_can_search_other_income_by_number_details_type_and_submitter(): void
    {
        $finance = User::factory()->create(['role' => 'finance']);
        $submitter = User::factory()->create(['name' => 'Manager Sari', 'role' => 'operator']);
        $matchingIncome = OtherIncome::factory()->create([
            'income_type' => OtherIncome::TYPE_SERVICE,
            'source' => 'Sewa alat berat',
            'received_from' => 'PT Rimba Energy',
            'description' => 'Pendapatan jasa angkut',
            'submitted_by' => $submitter->id,
            'status' => OtherIncome::STATUS_APPROVED,
        ]);
        $otherIncome = OtherIncome::factory()->create([
            'source' => 'Penjualan batu',
            'received_from' => 'PT Batu Sentosa',
            'status' => OtherIncome::STATUS_APPROVED,
        ]);

        $this->actingAs($finance)
            ->get(route('other-incomes.index', [
                'q' => 'PT Rimba',
                'status' => OtherIncome::STATUS_APPROVED,
            ]))
            ->assertOk()
            ->assertSeeText($matchingIncome->incomeNumber())
            ->assertDontSeeText($otherIncome->incomeNumber())
            ->assertSee('name="q"', false)
            ->assertSee('value="PT Rimba"', false);

        $this->get(route('other-incomes.index', ['q' => 'Jasa']))
            ->assertOk()
            ->assertSeeText($matchingIncome->incomeNumber())
            ->assertDontSeeText($otherIncome->incomeNumber());

        $this->get(route('other-incomes.index', ['q' => 'Manager Sari']))
            ->assertOk()
            ->assertSeeText($matchingIncome->incomeNumber())
            ->assertDontSeeText($otherIncome->incomeNumber());

        $this->get(route('other-incomes.index', ['q' => $matchingIncome->incomeNumber()]))
            ->assertOk()
            ->assertSeeText($matchingIncome->incomeNumber())
            ->assertDontSeeText($otherIncome->incomeNumber());
    }

    public function test_operator_search_does_not_escape_their_income_scope(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);
        $otherOperator = User::factory()->create(['role' => 'operator']);
        $ownIncome = OtherIncome::factory()->create([
            'submitted_by' => $operator->id,
            'source' => 'Pemasukan milik sendiri',
        ]);
        $otherIncome = OtherIncome::factory()->create([
            'submitted_by' => $otherOperator->id,
            'source' => 'KODE-PEMASUKAN-RAHASIA',
        ]);

        $this->actingAs($operator)
            ->get(route('other-incomes.index', ['q' => 'KODE-PEMASUKAN-RAHASIA']))
            ->assertOk()
            ->assertDontSeeText($ownIncome->incomeNumber())
            ->assertDontSeeText($otherIncome->incomeNumber())
            ->assertSeeText('Tidak ada pemasukan yang cocok');
    }

    public function test_only_approved_other_income_is_in_cash_reports_and_income_export(): void
    {
        $this->freezeTime();
        $finance = User::factory()->create(['role' => 'finance']);
        $operator = User::factory()->create(['role' => 'operator']);
        $approvedIncome = OtherIncome::factory()->create([
            'submitted_by' => $operator->id,
            'status' => OtherIncome::STATUS_APPROVED,
            'amount' => 123000,
            'source' => '=HYPERLINK("https://example.invalid","refund")',
            'received_from' => 'PT Tambang Sentosa',
        ]);
        OtherIncome::factory()->create([
            'submitted_by' => $operator->id,
            'status' => OtherIncome::STATUS_PENDING,
            'amount' => 999000,
            'source' => 'Belum disetujui',
        ]);

        $this->actingAs($finance)
            ->get(route('reports.index', ['month' => today()->format('Y-m')]))
            ->assertOk()
            ->assertSeeText('Pemasukan lain disetujui')
            ->assertSeeText($approvedIncome->incomeNumber())
            ->assertViewHas('otherIncomeTotal', 123000)
            ->assertViewHas('cashReceivedTotal', 123000)
            ->assertViewHas('approvedRevenueTotal', 0);

        $response = $this->get(route('reports.income.export', ['month' => today()->format('Y-m')]))
            ->assertDownload();

        $this->assertStringContainsString('Pemasukan lain disetujui', $response->streamedContent());
        $this->assertStringContainsString($approvedIncome->incomeNumber(), $response->streamedContent());
        $this->assertStringContainsString("'=HYPERLINK", $response->streamedContent());
        $this->assertStringNotContainsString('Belum disetujui', $response->streamedContent());
    }

    public function test_other_income_text_is_escaped_when_rendered(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);
        $script = '<script>alert(1)</script>';
        OtherIncome::factory()->create([
            'submitted_by' => $operator->id,
            'source' => $script,
            'received_from' => $script,
            'description' => $script,
            'review_note' => $script,
            'status' => OtherIncome::STATUS_REJECTED,
        ]);

        $this->actingAs($operator)
            ->get(route('other-incomes.index'))
            ->assertOk()
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)
            ->assertDontSee($script, false);
    }

    public function test_other_income_evidence_is_private_to_its_submitter_and_finance(): void
    {
        Storage::fake('local');
        $operator = User::factory()->create(['role' => 'operator']);
        $otherOperator = User::factory()->create(['role' => 'operator']);
        $finance = User::factory()->create(['role' => 'finance']);
        $income = OtherIncome::factory()->create(['submitted_by' => $operator->id]);
        Storage::disk('local')->put($income->evidence_path, 'test image');

        $this->actingAs($otherOperator)
            ->get(route('other-incomes.evidence', $income))
            ->assertNotFound();

        $this->actingAs($finance)
            ->get(route('other-incomes.evidence', $income))
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');
    }
}
