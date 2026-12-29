<?php

namespace Tests\Feature;

use App\Models\Delivery;
use App\Models\Equipment;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\FundRequest;
use App\Models\Lpj;
use App\Models\OtherIncome;
use App\Models\User;
use App\Models\WorkLog;
use App\Notifications\SubmissionNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class NotificationWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_notification_link_is_rendered_in_the_topbar_and_removed_from_primary_navigation(): void
    {
        $finance = User::factory()->create(['role' => 'finance']);

        $this->actingAs($finance)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSeeInOrder([
                '<header class="topbar">',
                '<a class="topbar-notification',
                'data-unread-notification-count',
                '</header>',
            ], false)
            ->assertSee('data-notification-sound-toggle aria-pressed="true"', false)
            ->assertSeeText('Notif ON')
            ->assertSee('data-theme-toggle', false)
            ->assertDontSee('class="notification-link ', false);
    }

    public function test_header_preferences_are_only_rendered_on_the_dashboard(): void
    {
        $finance = User::factory()->create(['role' => 'finance']);

        foreach ([route('work-logs.index'), route('deliveries.index')] as $url) {
            $this->actingAs($finance)
                ->get($url)
                ->assertOk()
                ->assertSee('class="topbar-notification', false)
                ->assertDontSee('data-notification-sound-toggle', false)
                ->assertDontSee('data-theme-toggle', false);
        }
    }

    public function test_new_expenses_notify_active_finance_users_only(): void
    {
        Storage::fake('local');
        $this->freezeTime();
        $operator = User::factory()->create(['name' => 'Operator Lapangan', 'role' => 'operator']);
        $finance = User::factory()->create(['role' => 'finance']);
        $director = User::factory()->create(['role' => 'owner']);
        $inactiveFinance = User::factory()->create(['role' => 'finance', 'is_active' => false]);
        $category = ExpenseCategory::factory()->create();

        $this->actingAs($finance)
            ->post(route('expenses.store'), [
                'expense_category_id' => $category->id,
                'amount' => 275000,
                'planned_payment_method' => Expense::PAYMENT_METHOD_TRANSFER,
                'expense_date' => today()->toDateString(),
                'description' => 'Pembelian solar untuk unit',
                'evidence' => UploadedFile::fake()->image('nota.png'),
            ])
            ->assertRedirect(route('expenses.index'));

        $expense = Expense::query()->sole();
        $financeNotification = $finance->notifications()->sole();

        $this->assertSame(0, $director->notifications()->count());
        $this->assertSame(0, $inactiveFinance->notifications()->count());
        $this->assertSame(0, $operator->notifications()->count());
        $this->assertSame('expense', $financeNotification->data['subject']);
        $this->assertSame($expense->id, $financeNotification->data['subject_id']);
        $this->assertSame(Expense::STATUS_PENDING, $financeNotification->data['status']);
        $this->assertStringContainsString('275.000', $financeNotification->data['message']);
        $this->assertDatabaseCount('notifications', 1);

        $this->actingAs($finance)
            ->get(route('notifications.unread-count'))
            ->assertExactJson([
                'count' => 1,
                'pending_review_count' => 1,
            ]);
    }

    public function test_new_work_logs_notify_finance_with_the_equipment_code(): void
    {
        Storage::fake('local');
        $this->travelTo('2026-12-05 07:00:00');
        $operator = User::factory()->create(['name' => 'Operator Lapangan', 'role' => 'operator']);
        $finance = User::factory()->create(['role' => 'finance']);
        $director = User::factory()->create(['role' => 'owner']);
        $equipment = Equipment::factory()->create(['code' => 'DT-14']);

        $this->actingAs($operator)
            ->post(route('work-logs.store'), [
                'equipment_id' => $equipment->id,
                'description' => 'Mengangkut material',
            ])
            ->assertForbidden();

        $this->assertDatabaseCount('work_logs', 0);
        $this->assertSame(0, $finance->notifications()->count());
        $this->assertSame(0, $director->notifications()->count());
        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_expense_decisions_notify_submitters_and_legacy_work_log_review_is_blocked(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);
        $finance = User::factory()->create(['role' => 'finance']);
        $expense = Expense::factory()->create([
            'user_id' => $operator->id,
            'status' => Expense::STATUS_PENDING,
        ]);
        $workLog = WorkLog::factory()->create([
            'user_id' => $operator->id,
            'status' => WorkLog::STATUS_PENDING,
        ]);

        $this->actingAs($finance)
            ->post(route('expenses.review', $expense), [
                'status' => Expense::STATUS_REJECTED,
                'review_note' => 'Mohon lampirkan bukti pembelian.',
            ])
            ->assertRedirect(route('expenses.index'));

        $this->actingAs($finance)
            ->post(route('work-logs.review', $workLog), [
                'status' => WorkLog::STATUS_APPROVED,
            ])->assertForbidden();

        $notifications = $operator->notifications()->get();
        $expenseNotification = $notifications->first(
            fn ($notification): bool => $notification->data['subject'] === 'expense'
                && $notification->data['subject_id'] === $expense->id,
        );
        $workLogNotification = $notifications->first(
            fn ($notification): bool => $notification->data['subject'] === 'work_log'
                && $notification->data['subject_id'] === $workLog->id,
        );

        $this->assertNotNull($expenseNotification);
        $this->assertSame(Expense::STATUS_REJECTED, $expenseNotification->data['status']);
        $this->assertStringContainsString('Mohon lampirkan bukti pembelian.', $expenseNotification->data['message']);
        $this->assertNull($workLogNotification);
        $this->assertDatabaseCount('notifications', 1);
    }

    public function test_notification_center_scopes_users_marks_items_read_and_updates_the_unread_count(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);
        $otherOperator = User::factory()->create(['role' => 'operator']);
        $operator->notify(new SubmissionNotification(
            'expense',
            123,
            Expense::STATUS_PENDING,
            'Pengajuan milik operator',
            'Rincian <script>alert("x")</script> notifikasi pribadi.',
        ));
        $otherOperator->notify(new SubmissionNotification(
            'expense',
            456,
            Expense::STATUS_REJECTED,
            'Notifikasi rahasia pengguna lain',
            'Tidak boleh terlihat.',
        ));
        $notification = $operator->notifications()->sole();
        $otherNotification = $otherOperator->notifications()->sole();

        $this->actingAs($operator)
            ->get(route('notifications.index'))
            ->assertOk()
            ->assertSee('Pengajuan milik operator')
            ->assertSee('Belum dibaca')
            ->assertSee('Tandai semua dibaca')
            ->assertSee('Buka pengeluaran')
            ->assertSee('&lt;script&gt;', false)
            ->assertDontSee('<script>alert("x")</script>', false)
            ->assertDontSee('Notifikasi rahasia pengguna lain');

        $unreadCountResponse = $this->get(route('notifications.unread-count'))
            ->assertOk()
            ->assertExactJson([
                'count' => 1,
                'pending_review_count' => 0,
            ]);
        $this->assertStringContainsString('no-store', $unreadCountResponse->headers->get('Cache-Control'));

        $this->post(route('notifications.open', $notification->id))
            ->assertRedirect(route('expenses.index', ['status' => Expense::STATUS_PENDING]).'#expense-123');

        $this->assertNotNull($notification->fresh()->read_at);

        $this->post(route('notifications.open', $otherNotification->id))
            ->assertNotFound();

        $this->assertNull($otherNotification->fresh()->read_at);

        $operator->notify(new SubmissionNotification(
            'work_log',
            789,
            WorkLog::STATUS_APPROVED,
            'Aktivitas disetujui',
            'Pengajuan aktivitas Anda disetujui.',
        ));

        $workLogNotification = $operator->notifications()->get()->first(
            fn ($item): bool => $item->data['subject'] === 'work_log'
                && $item->data['subject_id'] === 789,
        );
        $this->assertNotNull($workLogNotification);

        $this->post(route('notifications.open', $workLogNotification->id))
            ->assertRedirect(route('work-logs.index', ['status' => WorkLog::STATUS_APPROVED]).'#work-log-789');

        $this->assertNotNull($workLogNotification->fresh()->read_at);

        $operator->notify(new SubmissionNotification(
            'expense',
            999,
            Expense::STATUS_REJECTED,
            'Pengeluaran ditolak',
            'Catatan untuk pengajuan.',
        ));

        $this->post(route('notifications.read-all'))
            ->assertRedirect(route('notifications.index'));

        $this->assertSame(0, $operator->unreadNotifications()->count());
        $this->get(route('notifications.unread-count'))->assertExactJson([
            'count' => 0,
            'pending_review_count' => 0,
        ]);
    }

    public function test_notification_center_guides_and_filters_unread_review_and_decision_items(): void
    {
        $finance = User::factory()->create(['role' => 'finance']);
        $finance->notify(new SubmissionNotification(
            'expense',
            101,
            Expense::STATUS_PENDING,
            'Pengeluaran menunggu',
            'Perlu ditinjau.',
        ));
        $finance->notify(new SubmissionNotification(
            'expense',
            102,
            Expense::STATUS_APPROVED,
            'Pengeluaran disetujui',
            'Keputusan tersedia.',
        ));

        $this->actingAs($finance)
            ->get(route('notifications.index'))
            ->assertOk()
            ->assertSeeText('Cara memakai Notifikasi')
            ->assertSeeText('Shortcut notifikasi')
            ->assertViewHas('notificationCounts', [
                'all' => 2,
                'unread' => 2,
                'review' => 1,
                'decision' => 1,
            ]);

        $this->get(route('notifications.index', ['filter' => 'review']))
            ->assertOk()
            ->assertViewHas('notifications', fn ($notifications): bool => $notifications->total() === 1
                && $notifications->getCollection()->first()->data['status'] === Expense::STATUS_PENDING);

        $this->get(route('notifications.index', ['filter' => 'decision']))
            ->assertOk()
            ->assertViewHas('notifications', fn ($notifications): bool => $notifications->total() === 1
                && $notifications->getCollection()->first()->data['status'] === Expense::STATUS_APPROVED);

        $this->get(route('notifications.index', ['filter' => 'invalid']))
            ->assertSessionHasErrors('filter');
    }

    public function test_director_can_see_and_open_pending_lpj_notifications(): void
    {
        $director = User::factory()->create(['role' => 'owner']);
        $director->notify(new SubmissionNotification(
            'lpj',
            501,
            Lpj::STATUS_PENDING,
            'Pengajuan LPJ menunggu persetujuan Direktur',
            'LPJ/NKM/501/XII/2026 menunggu pemeriksaan.',
        ));
        $notification = $director->notifications()->sole();

        $this->actingAs($director)
            ->get(route('notifications.index'))
            ->assertOk()
            ->assertSeeText('Pengajuan LPJ menunggu persetujuan Direktur')
            ->assertViewHas('notificationCounts', [
                'all' => 1,
                'unread' => 1,
                'review' => 1,
                'decision' => 0,
            ]);

        $this->get(route('notifications.unread-count'))
            ->assertExactJson([
                'count' => 1,
                'pending_review_count' => 1,
            ]);

        $this->post(route('notifications.open', $notification->id))
            ->assertRedirect(route('lpjs.show', 501));

        $this->assertNotNull($notification->fresh()->read_at);
    }

    public function test_director_can_see_decisions_for_their_own_fund_requests(): void
    {
        $director = User::factory()->create(['role' => 'owner']);
        $otherDirector = User::factory()->create(['role' => 'owner']);
        $ownRequest = FundRequest::factory()->create([
            'user_id' => $director->id,
            'status' => FundRequest::STATUS_APPROVED,
        ]);
        $otherRequest = FundRequest::factory()->create([
            'user_id' => $otherDirector->id,
            'status' => FundRequest::STATUS_APPROVED,
        ]);
        $director->notify(new SubmissionNotification(
            'fund_request',
            $ownRequest->id,
            FundRequest::STATUS_APPROVED,
            'Permintaan dana disetujui',
            'Permintaan dana milik Direktur disetujui.',
        ));
        $director->notify(new SubmissionNotification(
            'fund_request',
            $otherRequest->id,
            FundRequest::STATUS_APPROVED,
            'Permintaan lain',
            'Permintaan dana lain.',
        ));

        $this->actingAs($director)
            ->get(route('notifications.index', ['filter' => 'decision']))
            ->assertOk()
            ->assertSeeText('Permintaan dana disetujui')
            ->assertDontSeeText('Permintaan lain')
            ->assertViewHas('notificationCounts', [
                'all' => 1,
                'unread' => 1,
                'review' => 0,
                'decision' => 1,
            ]);

        $notification = $director->notifications()->firstOrFail();
        $this->post(route('notifications.open', $notification->id))
            ->assertRedirect(route('fund-requests.index', ['status' => FundRequest::STATUS_APPROVED]).'#fund-request-'.$ownRequest->id);
    }

    public function test_pending_equipment_activity_notifications_appear_in_review_filter_and_count(): void
    {
        $finance = User::factory()->create(['role' => 'finance']);
        $finance->notify(new SubmissionNotification(
            'work_log',
            502,
            WorkLog::STATUS_PENDING,
            'Aktivitas alat menunggu pemeriksaan',
            'Aktivitas DT-14 perlu ditinjau.',
        ));

        $this->actingAs($finance)
            ->get(route('notifications.index', ['filter' => 'review']))
            ->assertOk()
            ->assertViewHas('notifications', fn ($notifications): bool => $notifications->total() === 1
                && $notifications->getCollection()->first()->data['subject'] === 'work_log');

        $this->get(route('notifications.unread-count'))
            ->assertExactJson([
                'count' => 1,
                'pending_review_count' => 1,
            ]);
    }

    public function test_notification_action_labels_match_the_subject_type(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);
        $notifications = [
            ['expense', Expense::STATUS_PENDING, 'Buka pengeluaran'],
            ['fund_request', FundRequest::STATUS_PENDING, 'Buka permintaan dana'],
            ['work_log', WorkLog::STATUS_PENDING, 'Buka aktivitas alat'],
            ['delivery', Delivery::STATUS_APPROVED, 'Buka perjalanan'],
        ];

        foreach ($notifications as $index => [$subject, $status]) {
            $operator->notify(new SubmissionNotification(
                $subject,
                $index + 1,
                $status,
                'Notifikasi '.$subject,
                'Rincian notifikasi.',
            ));
        }

        $response = $this->actingAs($operator)
            ->get(route('notifications.index'))
            ->assertOk();

        foreach ($notifications as [, , $actionLabel]) {
            $response->assertSee($actionLabel);
        }

        $response->assertDontSee('Buka pengajuan');
    }

    public function test_finance_delivery_review_notifications_count_and_open_the_review_queue(): void
    {
        $finance = User::factory()->create(['role' => 'finance']);
        $delivery = Delivery::factory()->create([
            'status' => Delivery::STATUS_AWAITING_REVIEW,
        ]);
        $finance->notify(SubmissionNotification::deliveryCompleted($delivery));
        $notification = $finance->notifications()->sole();

        $this->actingAs($finance)
            ->get(route('notifications.unread-count'))
            ->assertExactJson([
                'count' => 1,
                'pending_review_count' => 1,
            ]);

        $this->post(route('notifications.open', $notification->id))
            ->assertRedirect(
                route('deliveries.index', ['status' => Delivery::STATUS_AWAITING_REVIEW])
                    .'#delivery-'.$delivery->id,
            );
    }

    public function test_director_only_sees_notifications_for_their_own_expenses(): void
    {
        $director = User::factory()->create(['role' => 'owner']);
        $otherDirector = User::factory()->create(['role' => 'owner']);
        $ownExpense = Expense::factory()->create([
            'user_id' => $director->id,
            'expense_type' => Expense::TYPE_DIRECTOR_OPERATIONAL,
        ]);
        $otherExpense = Expense::factory()->create([
            'user_id' => $otherDirector->id,
            'expense_type' => Expense::TYPE_DIRECTOR_OPERATIONAL,
        ]);
        $director->notify(new SubmissionNotification(
            'expense',
            $ownExpense->id,
            Expense::STATUS_PENDING,
            'Pengajuan milik Direktur',
            'Notifikasi pengeluaran sendiri.',
        ));
        $foreignNotification = new SubmissionNotification(
            'expense',
            $otherExpense->id,
            Expense::STATUS_PENDING,
            'Pengajuan Direktur lain',
            'Notifikasi pengeluaran pengguna lain.',
        );
        $director->notify($foreignNotification);
        $foreignNotification = $director->notifications()->get()->first(
            fn ($notification): bool => $notification->data['subject_id'] === $otherExpense->id,
        );
        $this->assertNotNull($foreignNotification);

        $this->actingAs($director)
            ->get(route('notifications.index'))
            ->assertOk()
            ->assertSee('Pengajuan milik Direktur')
            ->assertDontSee('Pengajuan Direktur lain');

        $this->get(route('notifications.unread-count'))
            ->assertExactJson([
                'count' => 1,
                'pending_review_count' => 0,
            ]);

        $this->post(route('notifications.open', $foreignNotification->id))->assertNotFound();

        $this->post(route('notifications.read-all'))
            ->assertRedirect(route('notifications.index'));
        $this->assertSame(1, $director->unreadNotifications()->count());
    }

    public function test_guests_cannot_open_the_notification_center_or_count_endpoint(): void
    {
        $this->get(route('notifications.index'))->assertRedirect(route('login'));
        $this->get(route('notifications.unread-count'))->assertRedirect(route('login'));
    }

    public function test_failed_review_does_not_change_submission_or_create_a_notification(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);
        $finance = User::factory()->create(['role' => 'finance']);
        $expense = Expense::factory()->create([
            'user_id' => $operator->id,
            'status' => Expense::STATUS_PENDING,
        ]);

        $this->actingAs($finance)
            ->post(route('expenses.review', $expense), ['status' => Expense::STATUS_REJECTED])
            ->assertSessionHasErrors('review_note');

        $this->assertSame(Expense::STATUS_PENDING, $expense->fresh()->status);
        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_other_income_notifications_open_the_filtered_income_record(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);
        $income = OtherIncome::factory()->create([
            'submitted_by' => $operator->id,
            'status' => OtherIncome::STATUS_PENDING,
        ]);
        $operator->notify(new SubmissionNotification(
            'other_income',
            $income->id,
            OtherIncome::STATUS_PENDING,
            'Pemasukan lain perlu ditinjau',
            'Pemasukan menunggu tinjauan Keuangan.',
        ));
        $notification = $operator->notifications()->sole();

        $this->actingAs($operator)
            ->post(route('notifications.open', $notification->id))
            ->assertRedirect(route('other-incomes.index', ['status' => OtherIncome::STATUS_PENDING]).'#other-income-'.$income->id);

        $this->assertNotNull($notification->fresh()->read_at);
    }
}
