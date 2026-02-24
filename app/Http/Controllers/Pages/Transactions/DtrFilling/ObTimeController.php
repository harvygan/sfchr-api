<?php

namespace App\Http\Controllers\Pages\Transactions\DtrFilling;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;

class ObTimeController extends Controller
{
    public function index()
    {
        return view('pages.transaction.dtr_filling.ob_time');
    }

    public function load(Request $r)
    {
        try {
            $from = $r->from;
            $to   = $r->to;

            $q = DB::table('ob_time')
                ->select(
                    'id',
                    'employee_name as name',
                    'filling_date',
                    'am_in',
                    'am_out',
                    'pm_in',
                    'pm_out'
                );

            if ($from && $to) {
                $q->whereBetween('filling_date', [$from, $to]);
            }

            $list = $q->orderBy('filling_date', 'desc')->get();

            return response()->json([
                'status' => true,
                'data' => ['list' => $list]
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'status' => false,
                'message' => 'Failed to load OB Time records',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function store(Request $r)
    {
        $validator = Validator::make($r->all(), [
            'name'         => 'required|string|max:255',
            'purpose'      => 'nullable|string|max:500',
            'filling_date' => 'required|date',
            'am_in'        => 'nullable',
            'am_out'       => 'nullable',
            'pm_in'        => 'nullable',
            'pm_out'       => 'nullable',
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
                'employee_name' => $r->name,
                'purpose'       => $r->purpose,
                'filling_date'  => $r->filling_date,
                'am_in'         => $r->am_in,
                'am_out'        => $r->am_out,
                'pm_in'         => $r->pm_in,
                'pm_out'        => $r->pm_out,
                'updated_at'    => now(),
            ];

            if ($id) {
                DB::table('ob_time')->where('id', $id)->update($data);
            } else {
                $data['created_at'] = now();
                DB::table('ob_time')->insert($data);
            }

            DB::commit();

            return response()->json(['status' => true, 'message' => 'OB Time saved']);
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

            DB::table('ob_time')->whereIn('id', $ids)->delete();

            return response()->json(['status' => true, 'message' => 'Deleted']);
        } catch (\Throwable $e) {
            return response()->json([
                'status' => false,
                'message' => 'Delete failed',
                'error' => $e->getMessage()
            ], 500);
        }
    }
}