<?php

namespace App\Http\Controllers\Pages\Transactions;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class HolidayController extends Controller
{
    public function index()
    {
        return view('pages.transaction.holiday');
    }

    public function load(Request $r)
    {
        try {
            $year = (int)($r->year ?? date('Y'));

            // ✅ Change table name/columns if yours is different
            // Expected table: holiday
            // columns: id, description, type, branch, holiday_date
            $rows = DB::table('holiday')
                ->select('id', 'type', 'description', 'branch', 'holiday_date')
                ->whereYear('holiday_date', $year)
                ->orderBy('holiday_date', 'asc')
                ->get();

            return response()->json([
                'status' => true,
                'data' => ['list' => $rows]
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'status' => false,
                'message' => 'Failed to load holidays',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function store(Request $r)
    {
        $validator = Validator::make($r->all(), [
            'description'  => 'required|string|max:255',
            'type'         => 'required|string|max:50',
            'branch'       => 'nullable|string|max:50',
            'holiday_date' => 'required|date',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            DB::table('holiday')->insert([
                'description'  => $r->description,
                'type'         => $r->type,
                'branch'       => $r->branch ?? 'All',
                'holiday_date' => $r->holiday_date,
            ]);

            return response()->json([
                'status' => true,
                'message' => 'Holiday saved successfully',
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'status' => false,
                'message' => 'Save failed',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function update(Request $r)
    {
        $validator = Validator::make($r->all(), [
            'id'           => 'required|integer',
            'description'  => 'required|string|max:255',
            'type'         => 'required|string|max:50',
            'branch'       => 'nullable|string|max:50',
            'holiday_date' => 'required|date',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            DB::table('holiday')
                ->where('id', $r->id)
                ->update([
                    'description'  => $r->description,
                    'type'         => $r->type,
                    'branch'       => $r->branch ?? 'All',
                    'holiday_date' => $r->holiday_date,
                ]);

            return response()->json([
                'status' => true,
                'message' => 'Holiday updated successfully',
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'status' => false,
                'message' => 'Update failed',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function delete(Request $r)
    {
        try {
            $id = (int)($r->id ?? 0);
            if (!$id) {
                return response()->json(['status' => false, 'message' => 'Missing ID'], 400);
            }

            DB::table('holiday')->where('id', $id)->delete();

            return response()->json([
                'status' => true,
                'message' => 'Holiday deleted',
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'status' => false,
                'message' => 'Delete failed',
                'error' => $e->getMessage(),
            ], 500);
        }
    }
}