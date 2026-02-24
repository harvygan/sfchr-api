<?php

namespace App\Http\Controllers\Pages\Transactions\DtrFilling;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class LeaveController extends Controller
{
    public function index()
    {
        return view('pages.transaction.dtr_filling.leave');
    }

    public function loadPending(Request $r)
    {
        return response()->json(['status'=>true,'data'=>['list'=>[]]]);
    }

    public function loadApproved(Request $r)
    {
        return response()->json(['status'=>true,'data'=>['list'=>[]]]);
    }

    public function loadDisapproved(Request $r)
    {
        return response()->json(['status'=>true,'data'=>['list'=>[]]]);
    }

    public function approve(Request $r)
    {
        return response()->json(['status'=>true,'message'=>'Approved']);
    }

    public function disapprove(Request $r)
    {
        return response()->json(['status'=>true,'message'=>'Disapproved']);
    }
}