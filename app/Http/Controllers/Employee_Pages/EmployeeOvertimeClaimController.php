<?php

namespace App\Http\Controllers\Employee_Pages;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class EmployeeOvertimeClaimController extends Controller
{
    public function index()
    {
        return view('pages.employee_page.filling.overtime_claim.index');
    }

    public function list(Request $request)
    {
        $from = $request->input('from');
        $to   = $request->input('to');

        $query = DB::table('employee_overtime_claims')
            ->where('employee_id', Auth::id());

        if ($from) {
            $query->whereDate('filing_date', '>=', $from);
        }

        if ($to) {
            $query->whereDate('filing_date', '<=', $to);
        }

        $rows = $query
            ->orderByDesc('id')
            ->get([
                'id',
                'employee_id',
                'employee_name',
                'filing_date',
                'inclusive_from',
                'inclusive_to',
                'target',
                'accomplishment',
                'status',
                'created_at',
                'updated_at',
            ]);

        return response()->json([
            'status' => true,
            'data'   => $rows,
        ]);
    }

    public function show($id)
    {
        $row = DB::table('employee_overtime_claims')
            ->where('id', $id)
            ->where('employee_id', Auth::id())
            ->first([
                'id',
                'employee_id',
                'employee_name',
                'filing_date',
                'inclusive_from',
                'inclusive_to',
                'target',
                'accomplishment',
                'status',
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
        $validated = $request->validate([
            'id'             => ['nullable', 'integer'],
            'filing_date'    => ['required', 'date'],
            'inclusive_from' => ['required', 'date'],
            'inclusive_to'   => ['required', 'date', 'after_or_equal:inclusive_from'],
            'target'         => ['required', 'string', 'max:2000'],
            'accomplishment' => ['nullable', 'string', 'max:4000'],
        ]);

        $employeeId   = Auth::id();
        $employeeName = Auth::user()->name ?? 'Employee';

        $payload = [
            'employee_id'    => $employeeId,
            'employee_name'  => $employeeName,
            'filing_date'    => $validated['filing_date'],
            'inclusive_from' => $validated['inclusive_from'],
            'inclusive_to'   => $validated['inclusive_to'],
            'target'         => $validated['target'],
            'accomplishment' => $validated['accomplishment'] ?? null,
            'status'         => 'Pending',
            'updated_at'     => now(),
        ];

        if (!empty($validated['id'])) {
            $existing = DB::table('employee_overtime_claims')
                ->where('id', $validated['id'])
                ->where('employee_id', $employeeId)
                ->first();

            if (!$existing) {
                return response()->json([
                    'status'  => false,
                    'message' => 'Record not found.',
                ], 404);
            }

            DB::table('employee_overtime_claims')
                ->where('id', $validated['id'])
                ->update($payload);

            return response()->json([
                'status'  => true,
                'message' => 'Overtime claim updated successfully.',
            ]);
        }

        $payload['created_at'] = now();

        DB::table('employee_overtime_claims')->insert($payload);

        return response()->json([
            'status'  => true,
            'message' => 'Overtime claim saved successfully.',
        ]);
    }

    public function delete($id)
    {
        $deleted = DB::table('employee_overtime_claims')
            ->where('id', $id)
            ->where('employee_id', Auth::id())
            ->delete();

        if (!$deleted) {
            return response()->json([
                'status'  => false,
                'message' => 'Record not found or already deleted.',
            ], 404);
        }

        return response()->json([
            'status'  => true,
            'message' => 'Overtime claim deleted successfully.',
        ]);
    }
}