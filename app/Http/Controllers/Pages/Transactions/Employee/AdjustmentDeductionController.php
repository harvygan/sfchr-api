<?php

namespace App\Http\Controllers\Pages\Transactions\Employee;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class AdjustmentDeductionController extends Controller
{
    public function index(){
        return view('pages.transaction.employee.adjustment_deduction');
    }
}
