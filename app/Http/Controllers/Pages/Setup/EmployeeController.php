<?php

namespace App\Http\Controllers\Pages\Setup;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Rule;

use App\Models\EmployeeRemarkModel;
use App\Models\EmployeeModel;
use App\Models\PositionModel;

class EmployeeController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function index()
    {
        abort_unless(auth()->user()?->can('view employee'), 403);
        return view('pages.setup.employee.index');
    }

    public function loadEmployeeRemark(): JsonResponse
    {
        abort_unless(auth()->user()?->can('view employee'), 403);

        $empremark = EmployeeRemarkModel::orderBy('title')->get();

        return response()->json([
            'status' => true,
            'code'   => 200,
            'data'   => [
                'EmployeeRemark' => $empremark
            ]
        ]);
    }

    public function loadEmployee(): JsonResponse
    {
        abort_unless(auth()->user()?->can('view employee'), 403);

        // ✅ keep it consistent with JS: branchDetail, department, position
        // ✅ include only needed columns for performance (optional but recommended)
        $employee = EmployeeModel::with([
                'department:id,name',
                'branchDetail:id,name',
                'position:id,title',
            ])
            ->select([
                'id','ecode','dtrid','lname','fname','mname',
                'branch','dept','empos',
                'superid','emrem','emremark',
                'bankacc',
                'taxexemp','sssno','tin','philno','pagibigmid','pagibigtrack',
                'entrydate','dateperma','dateeffect',
            ])
            ->orderBy('lname')
            ->orderBy('fname')
            ->get();

        return response()->json([
            'status' => true,
            'code'   => 200,
            'data'   => [
                'Employee' => $employee
            ]
        ]);
    }

    public function profile($id): JsonResponse
    {
        abort_unless(auth()->user()?->can('view profile'), 403);

        $employee = EmployeeModel::with([
                'department:id,name',
                'branchDetail:id,name',
                'position:id,title',
            ])
            ->find($id);

        if (!$employee) {
            return response()->json([
                'status'  => false,
                'code'    => 404,
                'message' => 'Employee not found.'
            ], 404);
        }

        return response()->json([
            'status' => true,
            'code'   => 200,
            'data'   => [
                'employee' => $employee
            ]
        ]);
    }

    public function edit($id): JsonResponse
    {
        abort_unless(auth()->user()?->can('update employee'), 403);

        $employee = EmployeeModel::with([
                'department:id,name',
                'branchDetail:id,name',
                'position:id,title',
            ])
            ->find($id);

        if (!$employee) {
            return response()->json([
                'status'  => false,
                'code'    => 404,
                'message' => 'Employee not found.'
            ], 404);
        }

        return response()->json([
            'status' => true,
            'code'   => 200,
            'data'   => [
                'employee' => $employee
            ]
        ]);
    }

    public function destroy($id): JsonResponse
    {
        abort_unless(auth()->user()?->can('delete employee'), 403);

        $employee = EmployeeModel::find($id);

        if (!$employee) {
            return response()->json([
                'status'  => false,
                'code'    => 404,
                'message' => 'Employee not found.'
            ], 404);
        }

        $employee->delete();

        return response()->json([
            'status'  => true,
            'code'    => 200,
            'message' => 'Employee deleted successfully.'
        ]);
    }

    /**
     * CREATE or UPDATE
     * - If request has id -> update
     * - else -> create
     *
     * ✅ IMPORTANT: This version matches your updated Blade names:
     * - name="ecode" (employee code)
     * - name="superid" (FK)
     * - name="emremark" (FK to emremark table)
     * - entrydate/dateperma/dateeffect
     * - taxexemp/sssno/tin/philno/pagibigmid/pagibigtrack
     */
    public function store(Request $request): JsonResponse
    {
        try {
            $id = $request->input('id');

            // ✅ Permission depends on action
            if ($id) {
                abort_unless(auth()->user()?->can('update employee'), 403);
            } else {
                abort_unless(auth()->user()?->can('create employee'), 403);
            }

            $request->validate([
                'lname' => ['required', 'string', 'max:100'],
                'fname' => ['required', 'string', 'max:100'],
                'mname' => ['nullable', 'string', 'max:100'],

                // ✅ Blade now uses name="ecode"
                'ecode' => ['required', 'string', 'max:50', Rule::unique('employee', 'ecode')->ignore($id)],

                'dtrid'   => ['nullable', 'string', 'max:50'],
                'bankacc' => ['nullable', 'string', 'max:100'],

                'branch'     => ['nullable', 'integer'],
                'department' => ['nullable', 'integer'],
                'empos'      => ['nullable', 'integer'],

                // ✅ FK: employee.superid
                'superid' => ['nullable', 'integer', 'min:0'],

                // ✅ FK to emremark table (your table name is emremark)
                'emremark' => ['nullable', 'integer', Rule::exists('emremark', 'id')],

                // ✅ Dates aligned to DB columns
                'entrydate'  => ['nullable', 'date'],
                'dateperma'  => ['nullable', 'date'],
                'dateeffect' => ['nullable', 'date'],

                // ✅ Gov fields aligned to DB columns
                'taxexemp'      => ['nullable', 'string', 'max:10'],
                'sssno'         => ['nullable', 'string', 'max:50'],
                'tin'           => ['nullable', 'string', 'max:50'],
                'philno'        => ['nullable', 'string', 'max:50'],
                'pagibigmid'    => ['nullable', 'string', 'max:50'],
                'pagibigtrack'  => ['nullable', 'string', 'max:50'],
            ]);

            $payload = [
                'lname'   => $request->lname,
                'fname'   => $request->fname,
                'mname'   => $request->mname,

                'ecode'   => $request->ecode,
                'dtrid'   => $request->dtrid,
                'bankacc' => $request->bankacc,

                'branch' => $request->branch,
                'dept'   => $request->department,
                'empos'  => $request->empos,

                // FK only
                'superid' => (int) ($request->input('superid') ?: 0),

                // checkbox -> int
                'emrem' => $request->has('active') ? 1 : 0,

                // FK to emremark table
                'emremark' => $request->input('emremark') ?: null,

                // dates
                'entrydate'  => $request->entrydate,
                'dateperma'  => $request->dateperma,
                'dateeffect' => $request->dateeffect,

                // gov fields
                'taxexemp'     => $request->taxexemp,
                'sssno'        => $request->sssno,
                'tin'          => $request->tin,
                'philno'       => $request->philno,
                'pagibigmid'   => $request->pagibigmid,
                'pagibigtrack' => $request->pagibigtrack,
            ];

            // ✅ Create or Update
            $employee = EmployeeModel::updateOrCreate(['id' => $id], $payload);

            return response()->json([
                'status'  => true,
                'message' => $id ? 'Employee updated successfully.' : 'Employee saved successfully.',
                'data'    => ['employee' => $employee],
            ]);

        } catch (ValidationException $e) {
            return response()->json([
                'status'  => false,
                'message' => 'Validation failed.',
                'errors'  => $e->errors(),
            ], 422);

        } catch (\Throwable $e) {
            return response()->json([
                'status'  => false,
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    public function toggleActive(Request $request, $id): JsonResponse
    {
        abort_unless(auth()->user()?->can('toggle employee active'), 403);

        $employee = EmployeeModel::find($id);

        if (!$employee) {
            return response()->json([
                'status'  => false,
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
        abort_unless(auth()->user()?->can('view employee'), 403);

        $positions = PositionModel::orderBy('title')->get();

        return response()->json([
            'status' => true,
            'code'   => 200,
            'data'   => [
                'position' => $positions
            ]
        ]);
    }
}