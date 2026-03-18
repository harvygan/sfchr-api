<?php

namespace App\Http\Controllers\Pages\Transactions\DtrFilling;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class DtrAdjustmentController extends Controller
{
    public function index()
    {
        return view('pages.transaction.dtr_filling.dtr_adjustment');
    }

    public function list(Request $request)
    {
        try {
            $from = $request->input('from');
            $to   = $request->input('to');

            $query = DB::table('dtr_adjustments')
                ->where('employee_id', Auth::id())
                ->select(
                    'id',
                    'employee_id',
                    'employee_name as name',
                    'purpose',
                    'adjustment_date as date',
                    'date_from',
                    'date_to',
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
                'data'   => $list,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'status'  => false,
                'message' => 'Failed to load DTR adjustments',
                'error'   => $e->getMessage()
            ], 500);
        }
    }

    public function show($id)
    {
        $row = DB::table('dtr_adjustments')
            ->where('id', $id)
            ->where('employee_id', Auth::id())
            ->first([
                'id',
                'employee_id',
                'employee_name as name',
                'purpose',
                'adjustment_date',
                'date_from',
                'date_to',
                'am_in',
                'am_out',
                'pm_in',
                'pm_out',
            ]);

        if (!$row) {
            return response()->json([
                'status'  => false,
                'message' => 'Record not found.',
            ], 404);
        }

        return response()->json([
            'status' => true,
            'data'   => $row,
        ]);
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'employee_id' => 'nullable|integer',
            'name'        => 'required|string|max:255',
            'purpose'     => 'nullable|string|max:500',
            'date_from'   => 'required|date',
            'date_to'     => 'required|date|after_or_equal:date_from',
            'am_in'       => 'nullable',
            'am_out'      => 'nullable',
            'pm_in'       => 'nullable',
            'pm_out'      => 'nullable',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status'  => false,
                'message' => 'Validation failed',
                'errors'  => $validator->errors()
            ], 422);
        }

        DB::beginTransaction();

        try {
            $id = $request->id;

            $data = [
                'employee_id'     => $request->employee_id ?: Auth::id(),
                'employee_name'   => $request->name,
                'purpose'         => $request->purpose,
                'adjustment_date' => $request->date_from,
                'date_from'       => $request->date_from,
                'date_to'         => $request->date_to,
                'am_in'           => $request->am_in,
                'am_out'          => $request->am_out,
                'pm_in'           => $request->pm_in,
                'pm_out'          => $request->pm_out,
                'updated_at'      => now(),
            ];

            if ($id) {
                DB::table('dtr_adjustments')
                    ->where('id', $id)
                    ->where('employee_id', Auth::id())
                    ->update($data);
            } else {
                $data['created_at'] = now();
                DB::table('dtr_adjustments')->insert($data);
            }

            DB::commit();

            return response()->json([
                'status'  => true,
                'message' => 'DTR adjustment saved successfully'
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();

            return response()->json([
                'status'  => false,
                'message' => 'Save failed',
                'error'   => $e->getMessage()
            ], 500);
        }
    }

    public function delete(Request $request)
    {
        try {
            $ids = $request->ids ?? [];

            if (empty($ids)) {
                return response()->json([
                    'status'  => false,
                    'message' => 'No records selected'
                ], 400);
            }

            DB::table('dtr_adjustments')
                ->where('employee_id', Auth::id())
                ->whereIn('id', $ids)
                ->delete();

            return response()->json([
                'status'  => true,
                'message' => 'Selected records deleted'
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'status'  => false,
                'message' => 'Delete failed',
                'error'   => $e->getMessage()
            ], 500);
        }
    }
}