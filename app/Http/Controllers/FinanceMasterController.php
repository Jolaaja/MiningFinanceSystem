<?php

namespace App\Http\Controllers;

use App\Models\DeliveryOrder;
use App\Models\Employee;
use App\Models\ExpenseCategory;
use App\Models\MonthlyBudget;
use App\Models\User;
use Illuminate\View\View;

class FinanceMasterController extends Controller
{
    public function index(): View
    {
        return view('finance-master.index', [
            'masterCounts' => [
                'delivery_orders' => DeliveryOrder::query()->count(),
                'employees' => Employee::query()->count(),
                'expense_categories' => ExpenseCategory::query()->count(),
                'budgets' => MonthlyBudget::query()->count(),
                'users' => User::query()->count(),
            ],
        ]);
    }
}
