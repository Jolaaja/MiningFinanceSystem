<?php

namespace App\Http\Controllers;

use Illuminate\View\View;

class FinanceMasterController extends Controller
{
    public function index(): View
    {
        return view('finance-master.index');
    }
}
