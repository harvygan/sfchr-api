<?php

namespace App\Http\Controllers\Pages\Transactions\DtrFilling;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class TravelOrderController extends Controller
{
    public function index()
    {
        return view('pages.transaction.dtr_filling.travel_order');
    }

    public function load(Request $r)
    {
        try {
            $from = $r->from;
            $to   = $r->to;

            $q = DB::table('travel_orders')
                ->select(
                    'id',
                    'employee_name as name',
                    'filing_date',
                    'date_from',
                    'date_to',
                    'purpose',
                    'am_in','am_out','pm_in','pm_out'
                );

            if ($from && $to) {
                $q->whereBetween('filing_date', [$from, $to]);
            }

            $list = $q->orderBy('filing_date', 'desc')->get();

            return response()->json([
                'status' => true,
                'data' => ['list' => $list]
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'status' => false,
                'message' => 'Failed to load travel orders',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function store(Request $r)
    {
        $v = Validator::make($r->all(), [
            'id'         => 'nullable',
            'filing_date'=> 'required|date',
            'name'       => 'required|string|max:255',
            'purpose'    => 'nullable|string|max:500',
            'date_from'  => 'required|date',
            'date_to'    => 'required|date|after_or_equal:date_from',
            'am_in'      => 'nullable',
            'am_out'     => 'nullable',
            'pm_in'      => 'nullable',
            'pm_out'     => 'nullable',
        ]);

        if ($v->fails()) {
            return response()->json([
                'status' => false,
                'message' => 'Validation failed',
                'errors' => $v->errors()
            ], 422);
        }

        DB::beginTransaction();
        try {
            $data = [
                'filing_date'   => $r->filing_date,
                'employee_name' => $r->name,
                'purpose'       => $r->purpose,
                'date_from'     => $r->date_from,
                'date_to'       => $r->date_to,
                'am_in'         => $r->am_in,
                'am_out'        => $r->am_out,
                'pm_in'         => $r->pm_in,
                'pm_out'        => $r->pm_out,
                'updated_at'    => now(),
            ];

            if ($r->id) {
                DB::table('travel_orders')->where('id', $r->id)->update($data);
            } else {
                $data['created_at'] = now();
                DB::table('travel_orders')->insert($data);
            }

            DB::commit();

            return response()->json(['status' => true, 'message' => 'Travel order saved']);
        } catch (\Throwable $e) {
            DB::rollBack();
            return response()->json([
                'status' => false,
                'message' => 'Save failed',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function deleteBatch(Request $r)
    {
        try {
            $ids = $r->ids ?? [];
            if (empty($ids)) {
                return response()->json(['status' => false, 'message' => 'No records selected'], 400);
            }

            DB::table('travel_orders')->whereIn('id', $ids)->delete();

            return response()->json(['status' => true, 'message' => 'Selected records deleted']);
        } catch (\Throwable $e) {
            return response()->json([
                'status' => false,
                'message' => 'Delete failed',
                'error' => $e->getMessage()
            ], 500);
        }
    }
}