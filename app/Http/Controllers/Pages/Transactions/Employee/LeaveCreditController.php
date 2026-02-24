<?php

namespace App\Http\Controllers\Pages\Transactions\Employee;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class LeaveCreditController extends Controller
{
    public function index(){
        return view('pages.transaction.employee.leave_credit');
    }
}
