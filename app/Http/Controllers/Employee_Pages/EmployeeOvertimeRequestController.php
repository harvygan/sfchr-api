<?php

namespace App\Http\Controllers\Employee_Pages;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class EmployeeOvertimeRequestController extends Controller
{
    public function index()
    {
        return view('pages.employee_page.filling.overtime_request.index');
    }

    public function list(Request $request)
    {
        $from = $request->input('from');
        $to   = $request->input('to');

        $query = DB::table('employee_overtime_requests')
            ->where('employee_id', Auth::id());

        if ($from) {
            $query->whereDate('filling_date', '>=', $from);
        }

        if ($to) {
            $query->whereDate('filling_date', '<=', $to);
        }

        $rows = $query
            ->orderByDesc('id')
            ->get([
                'id',
                'employee_id',
                'employee_name',
                'filling_date',
                'purpose',
                'inclusive_from',
                'inclusive_to',
                'am_in',
                'am_out',
                'pm_in',
                'pm_out',
                'target_accomplishment',
                'filed_by_id',
                'filed_by',
                'immediate_superior_id',
                'immediate_superior',
                'hrad_id',
                'hrad',
                'approved_by_id',
                'approved_by',
                'status',
            ]);

        return response()->json([
            'status' => true,
            'data'   => $rows,
        ]);
    }

    public function show($id)
    {
        $row = DB::table('employee_overtime_requests')
            ->where('id', $id)
            ->where('employee_id', Auth::id())
            ->first([
                'id',
                'employee_id',
                'employee_name',
                'filling_date',
                'purpose',
                'inclusive_from',
                'inclusive_to',
                'am_in',
                'am_out',
                'pm_in',
                'pm_out',
                'target_accomplishment',
                'filed_by_id',
                'filed_by',
                'immediate_superior_id',
                'immediate_superior',
                'hrad_id',
                'hrad',
                'approved_by_id',
                'approved_by',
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
            'id'                     => ['nullable', 'integer'],
            'filing_date'            => ['required', 'date'],
            'purpose'                => ['required', 'string', 'max:1000'],
            'inclusive_from'         => ['required', 'date'],
            'inclusive_to'           => ['required', 'date', 'after_or_equal:inclusive_from'],
            'am_in'                  => ['nullable'],
            'am_out'                 => ['nullable'],
            'pm_in'                  => ['nullable'],
            'pm_out'                 => ['nullable'],
            'target_accomplishment'  => ['nullable', 'string', 'max:2000'],
            'filed_by_id'            => ['nullable', 'integer'],
            'filed_by'               => ['nullable', 'string', 'max:255'],
            'immediate_superior_id'  => ['nullable', 'integer'],
            'immediate_superior'     => ['nullable', 'string', 'max:255'],
            'hrad_id'                => ['nullable', 'integer'],
            'hrad'                   => ['nullable', 'string', 'max:255'],
            'approved_by_id'         => ['nullable', 'integer'],
            'approved_by'            => ['nullable', 'string', 'max:255'],
        ]);

        $employeeId   = Auth::id();
        $employeeName = Auth::user()->name ?? 'Employee';

        $payload = [
            'employee_id'            => $employeeId,
            'employee_name'          => $employeeName,
            'filing_date'            => $validated['filing_date'],
            'purpose'                => $validated['purpose'],
            'inclusive_from'         => $validated['inclusive_from'],
            'inclusive_to'           => $validated['inclusive_to'],
            'am_in'                  => $validated['am_in'] ?? null,
            'am_out'                 => $validated['am_out'] ?? null,
            'pm_in'                  => $validated['pm_in'] ?? null,
            'pm_out'                 => $validated['pm_out'] ?? null,
            'target_accomplishment'  => $validated['target_accomplishment'] ?? null,
            'filed_by_id'            => $validated['filed_by_id'] ?? null,
            'filed_by'               => $validated['filed_by'] ?? null,
            'immediate_superior_id'  => $validated['immediate_superior_id'] ?? null,
            'immediate_superior'     => $validated['immediate_superior'] ?? null,
            'hrad_id'                => $validated['hrad_id'] ?? null,
            'hrad'                   => $validated['hrad'] ?? null,
            'approved_by_id'         => $validated['approved_by_id'] ?? null,
            'approved_by'            => $validated['approved_by'] ?? null,
            'status'                 => 'Please wait for the approval of your immediate superior!',
            'updated_at'             => now(),
        ];

        if (!empty($validated['id'])) {
            $existing = DB::table('employee_overtime_requests')
                ->where('id', $validated['id'])
                ->where('employee_id', $employeeId)
                ->first();

            if (!$existing) {
                return response()->json([
                    'status'  => false,
                    'message' => 'Record not found.',
                ], 404);
            }

            DB::table('employee_overtime_requests')
                ->where('id', $validated['id'])
                ->update($payload);

            return response()->json([
                'status'  => true,
                'message' => 'Overtime request updated successfully.',
            ]);
        }

        $payload['created_at'] = now();

        DB::table('employee_overtime_requests')->insert($payload);

        return response()->json([
            'status'  => true,
            'message' => 'Overtime request saved successfully.',
        ]);
    }

    public function delete($id)
    {
        $deleted = DB::table('employee_overtime_requests')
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
            'message' => 'Overtime request deleted successfully.',
        ]);
    }
}