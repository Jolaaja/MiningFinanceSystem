<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password', 'role', 'is_active'])]
#[Hidden(['password', 'remember_token', 'bank_name', 'bank_account_name', 'bank_account_number'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'bank_account_number' => 'encrypted',
        ];
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class);
    }

    public function fundRequests(): HasMany
    {
        return $this->hasMany(FundRequest::class);
    }

    public function canReviewFinance(): bool
    {
        return $this->role === 'finance';
    }

    public function hasPayoutBankAccount(): bool
    {
        return filled($this->bank_name)
            && filled($this->bank_account_name)
            && filled($this->bank_account_number);
    }

    public function canViewBusinessReports(): bool
    {
        return in_array($this->role, ['finance', 'owner'], true);
    }

    public function canViewAllExpenses(): bool
    {
        return $this->canViewBusinessReports();
    }

    public function canApproveExpenses(): bool
    {
        return in_array($this->role, ['finance', 'owner'], true);
    }

    public function canViewAllOperations(): bool
    {
        return $this->role === 'finance';
    }

    public function canViewOperationalRecords(): bool
    {
        return $this->role === 'finance';
    }

    public function canSubmitWorkLogs(): bool
    {
        return false;
    }

    public function canViewDeliveryOrders(): bool
    {
        return $this->role === 'finance';
    }

    public function canManageFieldAssets(): bool
    {
        return $this->role === 'finance';
    }
}
