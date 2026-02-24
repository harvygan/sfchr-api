<?php

namespace App\Http\Controllers\Pages\Transactions\MemberObligatoryDeduction;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class WithHoldingTaxController extends Controller
{
    public function index(){
        return view('pages.transaction.member_obligatory_deduction.with_holding_tax');
    }
}
