<?php

namespace App\Http\Controllers\Pages\Transactions\DtrFilling;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;

class DtrAdjustmentController extends Controller
{
    /**
     * ✅ Page View
     */
    public function index()
    {
        return view('pages.transaction.dtr_filling.dtr_adjustment');
    }

    /**
     * ✅ Load Data (for DataTables)
     */
    public function load(Request $r)
    {
        try {

            $from = $r->from;
            $to   = $r->to;

            $query = DB::table('dtr_adjustments')
                ->select(
                    'id',
                    'employee_name as name',
                    'adjustment_date as date',
                    'am_in',
                    'am_out',
                    'pm_in',
                    'pm_out'
                );

            if ($from && $to) {
                $query->whereBetween('adjustment_date', [$from, $to]);
            }

            $list = $query->orderBy('adjustment_date', 'desc')->get();

            return response()->json([
                'status' => true,
                'data' => [
                    'list' => $list
                ]
            ]);

        } catch (\Throwable $e) {

            return response()->json([
                'status' => false,
                'message' => 'Failed to load DTR adjustments',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * ✅ Store (Create / Update)
     */
    public function store(Request $r)
    {
        $validator = Validator::make($r->all(), [
            'name'       => 'required|string|max:255',
            'purpose'    => 'nullable|string|max:500',
            'date_from'  => 'required|date',
            'date_to'    => 'required|date|after_or_equal:date_from',
            'am_in'      => 'nullable',
            'am_out'     => 'nullable',
            'pm_in'      => 'nullable',
            'pm_out'     => 'nullable',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        DB::beginTransaction();

        try {

            $id = $r->id;

            $data = [
                'employee_name'   => $r->name,
                'purpose'         => $r->purpose,
                'adjustment_date' => $r->date_from, // you may expand logic if range
                'am_in'           => $r->am_in,
                'am_out'          => $r->am_out,
                'pm_in'           => $r->pm_in,
                'pm_out'          => $r->pm_out,
                'updated_at'      => now(),
            ];

            if ($id) {
                // ✅ Update
                DB::table('dtr_adjustments')
                    ->where('id', $id)
                    ->update($data);
            } else {
                // ✅ Insert
                $data['created_at'] = now();

                DB::table('dtr_adjustments')->insert($data);
            }

            DB::commit();

            return response()->json([
                'status' => true,
                'message' => 'DTR adjustment saved successfully'
            ]);

        } catch (\Throwable $e) {

            DB::rollBack();

            return response()->json([
                'status' => false,
                'message' => 'Save failed',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * ✅ Delete Batch
     */
    public function deleteBatch(Request $r)
    {
        try {

            $ids = $r->ids ?? [];

            if (empty($ids)) {
                return response()->json([
                    'status' => false,
                    'message' => 'No records selected'
                ], 400);
            }

            DB::table('dtr_adjustments')
                ->whereIn('id', $ids)
                ->delete();

            return response()->json([
                'status' => true,
                'message' => 'Selected records deleted'
            ]);

        } catch (\Throwable $e) {

            return response()->json([
                'status' => false,
                'message' => 'Delete failed',
                'error' => $e->getMessage()
            ], 500);
        }
    }
}