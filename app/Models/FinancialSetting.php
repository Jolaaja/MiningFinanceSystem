<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['opening_balance', 'effective_date'])]
class FinancialSetting extends Model
{
    protected function casts(): array
    {
        return [
            'opening_balance' => 'integer',
            'effective_date' => 'date',
        ];
    }
}
