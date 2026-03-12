<?php

namespace App\Http\Controllers\Employee_Pages;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class EmployeeTravelOrderController extends Controller
{
    public function index()
    {
        return view('pages.employee_page.filling.travel_order.index');
    }

    public function list(Request $request)
    {
        $from = $request->input('from');
        $to   = $request->input('to');

        $query = DB::table('employee_travel_orders')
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
                'travel_from',
                'travel_to',
                'am_in',
                'am_out',
                'pm_in',
                'pm_out',
                'checked_by_id',
                'checked_by',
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
        $row = DB::table('employee_travel_orders')
            ->where('id', $id)
            ->where('employee_id', Auth::id())
            ->first([
                'id',
                'employee_id',
                'employee_name',
                'filling_date',
                'purpose',
                'travel_from',
                'travel_to',
                'am_in',
                'am_out',
                'pm_in',
                'pm_out',
                'checked_by_id',
                'checked_by',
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
            'id'             => ['nullable', 'integer'],
            'filling_date'   => ['required', 'date'],
            'purpose'        => ['required', 'string', 'max:1000'],
            'travel_from'    => ['required', 'date'],
            'travel_to'      => ['required', 'date', 'after_or_equal:travel_from'],
            'am_in'          => ['required'],
            'am_out'         => ['required'],
            'pm_in'          => ['required'],
            'pm_out'         => ['required'],
            'checked_by_id'  => ['nullable', 'integer'],
            'checked_by'     => ['nullable', 'string', 'max:255'],
            'approved_by_id' => ['nullable', 'integer'],
            'approved_by'    => ['nullable', 'string', 'max:255'],
        ]);

        $employeeId   = Auth::id();
        $employeeName = Auth::user()->name ?? 'Employee';

        $payload = [
            'employee_id'    => $employeeId,
            'employee_name'  => $employeeName,
            'filling_date'   => $validated['filling_date'],
            'purpose'        => $validated['purpose'],
            'travel_from'    => $validated['travel_from'],
            'travel_to'      => $validated['travel_to'],
            'am_in'          => $validated['am_in'],
            'am_out'         => $validated['am_out'],
            'pm_in'          => $validated['pm_in'],
            'pm_out'         => $validated['pm_out'],
            'checked_by_id'  => $validated['checked_by_id'] ?? null,
            'checked_by'     => $validated['checked_by'] ?? null,
            'approved_by_id' => $validated['approved_by_id'] ?? null,
            'approved_by'    => $validated['approved_by'] ?? null,
            'status'         => 'For approval of immediate superior',
            'updated_at'     => now(),
        ];

        if (!empty($validated['id'])) {
            $existing = DB::table('employee_travel_orders')
                ->where('id', $validated['id'])
                ->where('employee_id', $employeeId)
                ->first();

            if (!$existing) {
                return response()->json([
                    'status'  => false,
                    'message' => 'Record not found.',
                ], 404);
            }

            DB::table('employee_travel_orders')
                ->where('id', $validated['id'])
                ->update($payload);

            return response()->json([
                'status'  => true,
                'message' => 'Travel order updated successfully.',
            ]);
        }

        $payload['created_at'] = now();

        DB::table('employee_travel_orders')->insert($payload);

        return response()->json([
            'status'  => true,
            'message' => 'Travel order saved successfully.',
        ]);
    }

    public function delete($id)
    {
        $deleted = DB::table('employee_travel_orders')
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
            'message' => 'Travel order deleted successfully.',
        ]);
    }
}