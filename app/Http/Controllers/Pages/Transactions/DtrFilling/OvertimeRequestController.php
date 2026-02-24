<?php

namespace App\Http\Controllers\Pages\Transactions\DtrFilling;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;



class OvertimeRequestController extends Controller
{
    public function index()
    {
        return view('pages.transaction.dtr_filling.overtime_request');
    }

    // TAB 1: "Approved Overtime Requested" (request list)
    public function load(Request $r)
    {
        try {
            $from = $r->from;
            $to   = $r->to;

            $q = DB::table('overtime_requests')
                ->select(
                    'id',
                    'employee_name as name',
                    'filing_date',
                    'inclusive_date',
                    'purpose',
                    'target'
                )
                ->where('status', 'REQUESTED'); // change if your status differs

            if ($from && $to) $q->whereBetween('filing_date', [$from, $to]);

            $list = $q->orderBy('filing_date', 'desc')->get();

            return response()->json([
                'status' => true,
                'data'   => ['list' => $list]
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'status' => false,
                'message' => 'Failed to load overtime requests',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    // TAB 2: "List of Approved"
    public function approved(Request $r)
    {
        try {
            $from = $r->from;
            $to   = $r->to;

            $q = DB::table('overtime_requests')
                ->select(
                    'id',
                    'employee_name as name',
                    'filing_date',
                    'inclusive_date',
                    'purpose',
                    'target'
                )
                ->where('status', 'APPROVED');

            if ($from && $to) $q->whereBetween('filing_date', [$from, $to]);

            $list = $q->orderBy('filing_date', 'desc')->get();

            return response()->json([
                'status' => true,
                'data'   => ['list' => $list]
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'status' => false,
                'message' => 'Failed to load approved overtime requests',
                'error' => $e->getMessage()
            ], 500);
        }
    }
}