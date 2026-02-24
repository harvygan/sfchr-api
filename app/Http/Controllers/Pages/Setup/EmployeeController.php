<?php

namespace App\Http\Controllers\Pages\Setup;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

use App\Models\EmployeeRemarkModel;
use App\Models\EmployeeModel;
use App\Models\PositionModel;

class EmployeeController extends Controller
{
    public function index(){
        return view('pages.setup.employee.index');
    }

    public function loadEmployeeRemark(): JsonResponse
    {
        $empremark = EmployeeRemarkModel::all();

        return response()->json([
            'status' => true,
            'code' => 200,
            'data' => [
                'EmployeeRemark' => $empremark
            ]
        ]);
    }

    public function loadEmployee(): JsonResponse
    {
        // include position so row.position?.title works
        $employee = EmployeeModel::with(['department', 'branchDetail', 'position'])->get();

        return response()->json([
            'status' => true,
            'code' => 200,
            'data' => [
                'Employee' => $employee
            ]
        ]);
    }

    public function profile($id): JsonResponse
    {
        $employee = EmployeeModel::with(['department', 'branchDetail', 'position'])->find($id);

        if (!$employee) {
            return response()->json([
                'status' => false,
                'code' => 404,
                'message' => 'Employee not found.'
            ], 404);
        }

        return response()->json([
            'status' => true,
            'code' => 200,
            'data' => [
                'employee' => $employee
            ]
        ]);
    }

    public function edit($id): JsonResponse
    {
        $employee = EmployeeModel::with(['department', 'branchDetail', 'position'])->find($id);

        if (!$employee) {
            return response()->json([
                'status' => false,
                'code' => 404,
                'message' => 'Employee not found.'
            ], 404);
        }

        return response()->json([
            'status' => true,
            'code' => 200,
            'data' => [
                'employee' => $employee
            ]
        ]);
    }

    public function destroy($id): JsonResponse
    {
        $employee = EmployeeModel::find($id);

        if (!$employee) {
            return response()->json([
                'status' => false,
                'code' => 404,
                'message' => 'Employee not found.'
            ], 404);
        }

        $employee->delete();

        return response()->json([
            'status' => true,
            'code' => 200,
            'message' => 'Employee deleted successfully.'
        ]);
    }

    /**
     * CREATE or UPDATE
     * If request has id -> update else create
     */
    public function store(Request $request): JsonResponse
    {
        try {
            $id = $request->input('id');

            $request->validate([
                'lname'  => 'required|string',
                'fname'  => 'required|string',
                'empid'  => 'required|string|unique:employee,ecode,' . ($id ?: 'NULL') . ',id',
                'empos'  => 'nullable|integer', // position/designation FK
            ]);

            $payload = [
                'lname'   => $request->lname,
                'fname'   => $request->fname,
                'mname'   => $request->mname,

                // employee code stored in ecode
                'ecode'   => $request->empid,

                'dtrid'   => $request->dtrid,
                'bankacc' => $request->bankacc,

                'branch'  => $request->branch,
                'dept'    => $request->department,

                // designation/position FK
                'empos'   => $request->empos,

                // superior id from hidden input
                'superid' => $request->superior_id ?? 0,

                // ACTIVE flag (use emrem)
                'emrem'   => $request->has('active') ? 1 : 0,

                // optional remark text
                'emremark' => $request->remark,
            ];

            if ($id) {
                $employee = EmployeeModel::find($id);
                if (!$employee) {
                    return response()->json([
                        'status' => false,
                        'message' => 'Employee not found.'
                    ], 404);
                }
                $employee->update($payload);
            } else {
                $employee = EmployeeModel::create($payload);
            }

            return response()->json([
                'status'  => true,
                'message' => $id ? 'Employee updated successfully.' : 'Employee saved successfully.',
                'data'    => ['employee' => $employee]
            ]);

        } catch (ValidationException $e) {
            return response()->json([
                'status'  => false,
                'message' => 'Validation failed.',
                'errors'  => $e->errors()
            ], 422);
        }
    }

    /**
     * Toggle Active (clickable checkbox in table)
     * POST: active = 1/0
     */
    public function toggleActive(Request $request, $id): JsonResponse
    {
        $employee = EmployeeModel::find($id);

        if (!$employee) {
            return response()->json([
                'status' => false,
                'message' => 'Employee not found.'
            ], 404);
        }

        $active = (int) $request->input('active', 0);

        $employee->emrem = $active ? 1 : 0;
        $employee->save();

        return response()->json([
            'status'  => true,
            'message' => 'Status updated.',
            'data'    => ['active' => $employee->emrem]
        ]);
    }

    /**
     * Load Position list for Designation dropdown
     */
    public function loadPosition(): JsonResponse
    {
        $positions = PositionModel::all();

        return response()->json([
            'status' => true,
            'code' => 200,
            'data' => [
                'position' => $positions
            ]
        ]);
    }
}
