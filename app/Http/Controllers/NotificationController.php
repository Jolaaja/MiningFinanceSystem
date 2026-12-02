<?php

namespace App\Http\Controllers;

use App\Models\Delivery;
use App\Models\Expense;
use App\Models\FundRequest;
use App\Models\WorkLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class NotificationController extends Controller
{
    public function index(Request $request): View
    {
        return view('notifications.index', [
            'notifications' => $request->user()->notifications()->latest()->paginate(20),
            'unreadNotificationCount' => $request->user()->unreadNotifications()->count(),
        ]);
    }

    public function unreadCount(Request $request): JsonResponse
    {
        return response()
            ->json(['count' => $request->user()->unreadNotifications()->count()])
            ->header('Cache-Control', 'no-store');
    }

    public function open(Request $request, string $notification): RedirectResponse
    {
        $userNotification = $request->user()->notifications()->findOrFail($notification);
        $targetUrl = $this->targetUrl($userNotification->data);
        $userNotification->markAsRead();

        return redirect()->to($targetUrl);
    }

    public function markAllAsRead(Request $request): RedirectResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return redirect()->route('notifications.index')->with('success', 'Semua notifikasi ditandai sudah dibaca.');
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
                Delivery::STATUS_APPROVED,
                Delivery::STATUS_REJECTED,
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
            default => abort(404),
        };
    }
}
