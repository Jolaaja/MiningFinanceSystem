<?php

namespace App\Http\Controllers;

use App\Models\Expense;
use App\Models\FundRequest;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;

class OperatorHistoryController extends Controller
{
    public function show(Request $request, User $user): View
    {
        abort_unless($user->role === 'operator', 404);

        $expenses = Expense::query()
            ->with(['category', 'equipment', 'reviewer', 'payer', 'photoEvidences.lastUploader'])
            ->where('user_id', $user->id)
            ->latest('expense_date')
            ->latest('id')
            ->paginate(10, ['*'], 'expenses_page')
            ->withQueryString();

        $fundRequests = FundRequest::query()
            ->with([
                'category',
                'equipment',
                'reviewer',
                'disburser',
                'settlementVerifier',
                'photoEvidences.lastUploader',
            ])
            ->where('user_id', $user->id)
            ->latest('created_at')
            ->latest('id')
            ->paginate(10, ['*'], 'fund_requests_page')
            ->withQueryString();

        return view('operator-history.show', [
            'operator' => $user,
            'expenses' => $expenses,
            'fundRequests' => $fundRequests,
            'showPayoutAccount' => $request->user()->role === 'finance' && $user->hasPayoutBankAccount(),
        ]);
    }
}
