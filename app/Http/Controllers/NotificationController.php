<?php

namespace App\Http\Controllers;

use App\Models\Expense;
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
        abort_unless(
            is_string($status) && in_array($status, [
                Expense::STATUS_PENDING,
                Expense::STATUS_APPROVED,
                Expense::STATUS_REJECTED,
            ], true),
            404,
        );
        abort_unless(is_int($subjectId) && $subjectId > 0, 404);

        return match ($data['subject'] ?? null) {
            'expense' => route('expenses.index', ['status' => $status]).'#expense-'.$subjectId,
            'work_log' => route('work-logs.index', ['status' => $status]).'#work-log-'.$subjectId,
            'delivery' => route('deliveries.index', ['status' => $status]).'#delivery-'.$subjectId,
            default => abort(404),
        };
    }
}
