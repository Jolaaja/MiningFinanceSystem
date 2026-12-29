<?php

namespace App\Http\Controllers;

use App\Models\Delivery;
use App\Models\Expense;
use App\Models\FundRequest;
use App\Models\Lpj;
use App\Models\OtherIncome;
use App\Models\User;
use App\Models\WorkLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class NotificationController extends Controller
{
    public function index(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();
        $filters = $request->validate([
            'filter' => ['nullable', Rule::in(['all', 'unread', 'review', 'decision'])],
        ]);
        $filter = $filters['filter'] ?? 'all';
        $notifications = $this->visibleNotifications($user);
        $notificationQuery = $this->applyFilter($notifications, $filter);
        $visibleNotifications = $this->visibleNotifications($user);
        $reviewCount = $this->reviewNotifications(clone $visibleNotifications)->count();
        $decisionCount = $this->decisionNotifications(clone $visibleNotifications)->count();

        return view('notifications.index', [
            'notifications' => $notificationQuery->latest()->paginate(20)->withQueryString(),
            'unreadNotificationCount' => $this->visibleNotifications($user)->whereNull('read_at')->count(),
            'filter' => $filter,
            'notificationCounts' => [
                'all' => $visibleNotifications->count(),
                'unread' => (clone $visibleNotifications)->whereNull('read_at')->count(),
                'review' => $reviewCount,
                'decision' => $decisionCount,
            ],
        ]);
    }

    public function unreadCount(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $unreadNotifications = $this->visibleNotifications($user)->whereNull('read_at');
        $pendingReviewCount = 0;
        if ($user->role === 'owner') {
            $pendingReviewCount = $this->visibleNotifications($user)
                ->whereNull('read_at')
                ->whereJsonContains('data->subject', 'lpj')
                ->whereJsonContains('data->status', Lpj::STATUS_PENDING)
                ->count();
        } elseif ($user->canReviewFinance()) {
            $pendingReviewCount = $this->visibleNotifications($user)
                ->whereNull('read_at')
                ->where(function (Builder $query): void {
                    $query
                        ->where(function (Builder $pendingQuery): void {
                            $pendingQuery
                                ->whereJsonContains('data->status', 'pending')
                                ->where(function (Builder $subjectQuery): void {
                                    $subjectQuery
                                        ->whereJsonContains('data->subject', 'expense')
                                        ->orWhereJsonContains('data->subject', 'fund_request')
                                        ->orWhereJsonContains('data->subject', 'other_income')
                                        ->orWhereJsonContains('data->subject', 'work_log')
                                        ->orWhereJsonContains('data->subject', 'lpj');
                                });
                        })
                        ->orWhere(function (Builder $deliveryQuery): void {
                            $deliveryQuery
                                ->whereJsonContains('data->subject', 'delivery')
                                ->whereJsonContains('data->status', Delivery::STATUS_AWAITING_REVIEW);
                        })
                        ->orWhereJsonContains('data->status', FundRequest::STATUS_SETTLEMENT_SUBMITTED);
                })
                ->count();
        }

        return response()
            ->json([
                'count' => $unreadNotifications->count(),
                'pending_review_count' => $pendingReviewCount,
            ])
            ->header('Cache-Control', 'no-store');
    }

    public function open(Request $request, string $notification): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $userNotification = $this->visibleNotifications($user)->findOrFail($notification);
        $targetUrl = $this->targetUrl($userNotification->data);
        $userNotification->markAsRead();

        return redirect()->to($targetUrl);
    }

    public function markAllAsRead(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->visibleNotifications($user)->whereNull('read_at')->update(['read_at' => now()]);

        return redirect()->route('notifications.index')->with('success', 'Semua notifikasi ditandai sudah dibaca.');
    }

    private function applyFilter(MorphMany $notifications, string $filter): MorphMany
    {
        return match ($filter) {
            'unread' => $notifications->whereNull('read_at'),
            'review' => $this->reviewNotifications($notifications),
            'decision' => $this->decisionNotifications($notifications),
            default => $notifications,
        };
    }

    private function reviewNotifications(MorphMany $notifications): MorphMany
    {
        return $notifications->where(function (Builder $query): void {
            $query
                ->where(function (Builder $pendingQuery): void {
                    $pendingQuery
                        ->whereJsonContains('data->status', 'pending')
                        ->where(function (Builder $subjectQuery): void {
                            $subjectQuery
                                ->whereJsonContains('data->subject', 'expense')
                                ->orWhereJsonContains('data->subject', 'fund_request')
                                ->orWhereJsonContains('data->subject', 'other_income')
                                ->orWhereJsonContains('data->subject', 'work_log')
                                ->orWhereJsonContains('data->subject', 'lpj');
                        });
                })
                ->orWhere(function (Builder $deliveryQuery): void {
                    $deliveryQuery
                        ->whereJsonContains('data->subject', 'delivery')
                        ->whereJsonContains('data->status', Delivery::STATUS_AWAITING_REVIEW);
                })
                ->orWhereJsonContains('data->status', FundRequest::STATUS_SETTLEMENT_SUBMITTED);
        });
    }

    private function decisionNotifications(MorphMany $notifications): MorphMany
    {
        return $notifications->where(function (Builder $query): void {
            $query
                ->whereJsonContains('data->status', Expense::STATUS_APPROVED)
                ->orWhereJsonContains('data->status', Expense::STATUS_REJECTED)
                ->orWhereJsonContains('data->status', FundRequest::STATUS_APPROVED)
                ->orWhereJsonContains('data->status', FundRequest::STATUS_REJECTED)
                ->orWhereJsonContains('data->status', FundRequest::STATUS_DISBURSED)
                ->orWhereJsonContains('data->status', FundRequest::STATUS_SETTLED)
                ->orWhereJsonContains('data->status', WorkLog::STATUS_APPROVED)
                ->orWhereJsonContains('data->status', WorkLog::STATUS_REJECTED)
                ->orWhereJsonContains('data->status', Delivery::STATUS_APPROVED)
                ->orWhereJsonContains('data->status', Delivery::STATUS_REJECTED)
                ->orWhereJsonContains('data->status', OtherIncome::STATUS_APPROVED)
                ->orWhereJsonContains('data->status', OtherIncome::STATUS_REJECTED)
                ->orWhereJsonContains('data->status', Lpj::STATUS_APPROVED)
                ->orWhereJsonContains('data->status', Lpj::STATUS_REJECTED)
                ->orWhereJsonContains('data->status', Lpj::STATUS_CORRECTION_REQUIRED);
        });
    }

    private function visibleNotifications(User $user): MorphMany
    {
        $notifications = $user->notifications();

        if ($user->role === 'owner') {
            $notifications->where(function (Builder $query) use ($user): void {
                $query
                    ->where(function (Builder $expenseQuery) use ($user): void {
                        $expenseQuery
                            ->whereJsonContains('data->subject', 'expense')
                            ->whereIn('data->subject_id', $user->expenses()->select('id'));
                    })
                    ->orWhere(function (Builder $fundRequestQuery) use ($user): void {
                        $fundRequestQuery
                            ->whereJsonContains('data->subject', 'fund_request')
                            ->whereIn('data->subject_id', $user->fundRequests()->select('id'));
                    })
                    ->orWhereJsonContains('data->subject', 'lpj');
            });
        }

        return $notifications;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function targetUrl(array $data): string
    {
        $status = $data['status'] ?? null;
        $subjectId = $data['subject_id'] ?? null;
        $validStatuses = match ($data['subject'] ?? null) {
            'expense' => [
                Expense::STATUS_PENDING,
                Expense::STATUS_APPROVED,
                Expense::STATUS_REJECTED,
            ],
            'fund_request' => [
                FundRequest::STATUS_PENDING,
                FundRequest::STATUS_APPROVED,
                FundRequest::STATUS_REJECTED,
                FundRequest::STATUS_DISBURSED,
                FundRequest::STATUS_SETTLEMENT_SUBMITTED,
                FundRequest::STATUS_SETTLED,
            ],
            'work_log' => [
                WorkLog::STATUS_PENDING,
                WorkLog::STATUS_APPROVED,
                WorkLog::STATUS_REJECTED,
            ],
            'delivery' => [
                Delivery::STATUS_PENDING,
                Delivery::STATUS_AWAITING_REVIEW,
                Delivery::STATUS_APPROVED,
                Delivery::STATUS_REJECTED,
            ],
            'audit_activity' => ['recorded'],
            'other_income' => [
                OtherIncome::STATUS_PENDING,
                OtherIncome::STATUS_APPROVED,
                OtherIncome::STATUS_REJECTED,
            ],
            'lpj' => [
                Lpj::STATUS_DRAFT,
                Lpj::STATUS_PENDING,
                Lpj::STATUS_APPROVED,
                Lpj::STATUS_REJECTED,
                Lpj::STATUS_CORRECTION_REQUIRED,
            ],
            default => [],
        };
        abort_unless(is_string($status) && in_array($status, $validStatuses, true), 404);
        abort_unless(is_int($subjectId) && $subjectId > 0, 404);

        return match ($data['subject'] ?? null) {
            'expense' => route('expenses.index', ['status' => $status]).'#expense-'.$subjectId,
            'fund_request' => route('fund-requests.index', ['status' => $status]).'#fund-request-'.$subjectId,
            'work_log' => route('work-logs.index', ['status' => $status]).'#work-log-'.$subjectId,
            'delivery' => route('deliveries.index', ['status' => $status]).'#delivery-'.$subjectId,
            'audit_activity' => route('audit-logs.index', ['category' => 'finance']).'#audit-log-'.$subjectId,
            'other_income' => route('other-incomes.index', ['status' => $status]).'#other-income-'.$subjectId,
            'lpj' => route('lpjs.show', $subjectId),
            default => abort(404),
        };
    }
}
