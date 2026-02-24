<?php

namespace App\Http\Controllers\Pages\Transactions\DtrFilling;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class OvertimeClaimController extends Controller
{
    /**
     * ✅ Page View
     */
    public function index()
    {
        return view('pages.transaction.dtr_filling.overtime_claim');
    }

    /**
     * ✅ Pending Claims
     */
    public function load(Request $r)
    {
        try {

            $from = $r->from;
            $to   = $r->to;

            $query = DB::table('overtime_claims')
                ->select(
                    'id',
                    'employee_name as name',
                    'filing_date',
                    'inclusive_date',
                    'inclusive_hrs',
                    'accomplishment'
                )
                ->where('status', 'PENDING');

            if ($from && $to) {
                $query->whereBetween('filing_date', [$from, $to]);
            }

            $list = $query->orderBy('filing_date', 'desc')->get();

            return response()->json([
                'status' => true,
                'data'   => ['list' => $list]
            ]);

        } catch (\Throwable $e) {

            return response()->json([
                'status'  => false,
                'message' => 'Failed to load pending claims',
                'error'   => $e->getMessage()
            ], 500);
        }
    }

    /**
     * ✅ Approved Claims
     */
    public function approved(Request $r)
    {
        try {

            $from = $r->from;
            $to   = $r->to;

            $query = DB::table('overtime_claims')
                ->select(
                    'id',
                    'employee_name as name',
                    'filing_date',
                    'inclusive_date',
                    'accomplishment'
                )
                ->where('status', 'APPROVED');

            if ($from && $to) {
                $query->whereBetween('filing_date', [$from, $to]);
            }

            $list = $query->orderBy('filing_date', 'desc')->get();

            return response()->json([
                'status' => true,
                'data'   => ['list' => $list]
            ]);

        } catch (\Throwable $e) {

            return response()->json([
                'status'  => false,
                'message' => 'Failed to load approved claims',
                'error'   => $e->getMessage()
            ], 500);
        }
    }

    /**
     * ✅ Disapproved Claims
     */
    public function disapproved(Request $r)
    {
        try {

            $from = $r->from;
            $to   = $r->to;

            $query = DB::table('overtime_claims')
                ->select(
                    'id',
                    'employee_name as name',
                    'filing_date',
                    'inclusive_date',
                    'purpose',
                    'target'
                )
                ->where('status', 'DISAPPROVED');

            if ($from && $to) {
                $query->whereBetween('filing_date', [$from, $to]);
            }

            $list = $query->orderBy('filing_date', 'desc')->get();

            return response()->json([
                'status' => true,
                'data'   => ['list' => $list]
            ]);

        } catch (\Throwable $e) {

            return response()->json([
                'status'  => false,
                'message' => 'Failed to load disapproved claims',
                'error'   => $e->getMessage()
            ], 500);
        }
    }
}