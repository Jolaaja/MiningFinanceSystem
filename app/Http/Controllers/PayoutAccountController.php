<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\AuditTrail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class PayoutAccountController extends Controller
{
    public function __construct(private AuditTrail $auditTrail) {}

    public function edit(Request $request): View
    {
        return view('payout-account.edit', [
            'user' => $request->user(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'bank_name' => ['required', 'string', 'max:100'],
            'bank_account_name' => ['required', 'string', 'max:255'],
            'bank_account_number' => ['required', 'string', 'regex:/^[0-9]{6,34}$/'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $wasConfigured = $user->hasPayoutBankAccount();

        DB::transaction(function () use ($user, $validated, $wasConfigured): void {
            $user->bank_name = trim($validated['bank_name']);
            $user->bank_account_name = trim($validated['bank_account_name']);
            $user->bank_account_number = $validated['bank_account_number'];
            $user->save();

            $this->auditTrail->record(
                $user,
                'payout_account.updated',
                $user,
                'Rekening pencairan Manager Lapangan diperbarui',
                [
                    'payout_account_configured' => ['old' => $wasConfigured, 'new' => true],
                ],
            );
        });

        return redirect()->route('payout-account.edit')
            ->with('success', 'Rekening pencairan berhasil disimpan dan dienkripsi.');
    }
}
