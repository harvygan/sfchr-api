<?php

namespace App\Http\Controllers\Pages\Setup;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\DB;
use App\Models\TaxTableNameModel;
use App\Models\EmployeeRemarkModel;
use App\Models\EmployeeModel;
use App\Models\PositionModel;
use App\Models\EmployeeStatusModel;
use App\Models\EmployeeInformationModel;
use App\Models\ChildrenModel;
use App\Models\EmprevDesignationModel;
use App\Models\Sex;
use App\Models\System\LogHistory;
use App\Models\UserManagement\UserModel;
use Illuminate\Support\Facades\Hash;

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


        LogHistory::create([
        'uid'      => auth()->id(),
        'activity' => "Get Data Employee",
        'logdate'  => now(),
            'actionType' => "View"
        ]);

        return response()->json([
            'status' => true,
            'code'   => 200,
            'data'   => [
                'EmployeeRemark' => $empremark
            ]
        ]);
    }

    public function loadTaxExemption(): JsonResponse
    {
        abort_unless(auth()->user()?->can('view employee'), 403);

        $taxExemptions = TaxTableNameModel::orderBy('taxtitle')->get();

        LogHistory::create([
        'uid'      => auth()->id(),
        'activity' => "Get Data Tax Exemption",
        'logdate'  => now(),
            'actionType' => "View"
        ]);

        return response()->json([
            'status' => true,
            'code'   => 200,
            'data'   => [
                'taxExemptions' => $taxExemptions
            ]
        ]);
    }

    public function loademstatus(): JsonResponse
    {
        abort_unless(auth()->user()?->can('view employee'), 403);

        $emstatus = EmployeeStatusModel::orderBy('name')->get();

        return response()->json([
            'status' => true,
            'code'   => 200,
            'data'   => [
                'emstatus' => $emstatus
            ]
        ]);
    }

    public function loadSex(): JsonResponse
    {
        abort_unless(auth()->user()?->can('view employee'), 403);

        $sex = Sex::orderBy('name')->get();

        return response()->json([
            'status' => true,
            'code'   => 200,
            'data'   => [
                'sex' => $sex
            ]
        ]);
    }

    private function buildEmployeeFullname(EmployeeModel $employee): string
    {
        $parts = [
            trim((string) $employee->lname),
            trim((string) $employee->fname),
            trim((string) $employee->mname),
        ];

        $parts = array_filter($parts, fn ($value) => $value !== '');

        return implode(' ', $parts);
    }

    private function syncEmployeeToUser(EmployeeModel $employee): UserModel
    {
        $fullname = $this->buildEmployeeFullname($employee);

        $user = UserModel::firstOrNew([
            'employee_id' => $employee->id,
        ]);

        $user->fullname    = $fullname;
        $user->dept        = $employee->dept;
        $user->position    = $employee->empos;
        $user->role_type   = 5;

        // only set defaults when creating new linked account
        if (!$user->exists) {
            $user->levid    = 5; // only if this matches your legacy meaning
            $user->username = $employee->accname ?: null;
            $user->uname    = $employee->accname ?: null;

            // do not auto-copy password unless it already exists and is already hashed
            if (!empty($employee->accpass)) {
                $user->spassword = $employee->accpass;
            }
        }

        $user->save();

        // assign default role if not yet assigned
        if (!$user->hasRole('employee')) {
            $user->assignRole('employee');
        }

        return $user;
    }

    public function loadEmployee(): JsonResponse
    {
        abort_unless(auth()->user()?->can('view employee'), 403);

        $employee = EmployeeModel::with([
                'department:id,name',
                'branchDetail:id,name',
                'position:id,title',
                'taxExemption:id,taxtitle',
            ])
            ->select([
                'id',
                'ecode',
                'dtrid',
                'lname',
                'fname',
                'mname',
                'bday',
                'branch',
                'dept',
                'empos',
                'designation',
                'superid',
                'emrem',
                'emremark',
                'bankacc',
                'taxexemp',
                'sssno',
                'tin',
                'philno',
                'pagibigmid',
                'pagibigtrack',
                'entrydate',
                'dateperma',
                'dateeffect',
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

    public function accountData($id): JsonResponse
    {
        abort_unless(auth()->user()?->can('update employee'), 403);

        $employee = EmployeeModel::select('id', 'lname', 'fname', 'mname', 'accname')
            ->find($id);

        if (!$employee) {
            return response()->json([
                'status' => false,
                'message' => 'Employee not found.'
            ], 404);
        }

        $user = UserModel::where('employee_id', $id)->first();

        return response()->json([
            'status' => true,
            'data' => [
                'employee' => $employee,
                'account' => [
                    'username' => $user?->username ?? $employee->accname,
                ]
            ]
        ]);
    }

    public function saveAccount(Request $request): JsonResponse
    {
        try {
            abort_unless(auth()->user()?->can('update employee'), 403);

            $employee = EmployeeModel::findOrFail($request->id);

            $validated = $request->validate([
                'id' => ['required', 'integer', 'exists:employee,id'],
                'accname' => [
                    'required',
                    'string',
                    'max:100',
                    Rule::unique('employee', 'accname')->ignore($request->id, 'id'),
                    Rule::unique('muser', 'username')->ignore(
                        UserModel::where('employee_id', $request->id)->value('id'),
                        'id'
                    ),
                ],
                'accpass' => [
                    $employee->accpass ? 'nullable' : 'required',
                    'string',
                    'max:100',
                ],
            ]);

            DB::beginTransaction();

            // update employee table for legacy compatibility
            $employee->accname = $validated['accname'];

            $hashedPassword = null;

            if (!empty($validated['accpass'])) {
                $hashedPassword = Hash::make($validated['accpass']);
                $employee->accpass = $hashedPassword;
            }

            $employee->save();

            // update or create muser account
            $user = UserModel::firstOrNew([
                'employee_id' => $employee->id,
            ]);

            $user->fullname  = $this->buildEmployeeFullname($employee);
            $user->dept      = $employee->dept;
            $user->position  = $employee->empos;
            $user->role_type = 5;
            $user->username  = $validated['accname'];
            $user->uname     = $validated['accname'];

            if ($hashedPassword !== null) {
                $user->spassword = $hashedPassword;
            }

            if (!$user->exists) {
                $user->levid = 5; // only if needed in your legacy structure
            }

            $user->save();

            if (!$user->hasRole('employee')) {
                $user->assignRole('employee');
            }

            DB::commit();

            return response()->json([
                'status' => true,
                'message' => 'Employee account saved successfully.'
            ]);

        } catch (ValidationException $e) {
            DB::rollBack();

            return response()->json([
                'status' => false,
                'message' => 'Validation failed.',
                'errors' => $e->errors(),
            ], 422);

        } catch (\Throwable $e) {
            DB::rollBack();

            return response()->json([
                'status' => false,
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    // public function profile($id): JsonResponse
    // {
    //     abort_unless(auth()->user()?->can('view profile'), 403);

    //     $employee = EmployeeModel::with([
    //             'department:id,name',
    //             'branchDetail:id,name',
    //             'position:id,title',
    //             'taxExemption:id,taxtitle',
    //         ])
    //         ->find($id);

    //     if (!$employee) {
    //         return response()->json([
    //             'status'  => false,
    //             'code'    => 404,
    //             'message' => 'Employee not found.'
    //         ], 404);
    //     }

    //     return response()->json([
    //         'status' => true,
    //         'code'   => 200,
    //         'data'   => [
    //             'employee' => $employee
    //         ]
    //     ]);
    // }

    public function edit($id): JsonResponse
    {
        abort_unless(auth()->user()?->can('update employee'), 403);

        $employee = EmployeeModel::with([
                'department:id,name',
                'branchDetail:id,name',
                'position:id,title',
                'taxExemption:id,taxtitle',
                'eminfo',
                'children',
                'previousDesignations',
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

        DB::beginTransaction();

        try {
            $employee = EmployeeModel::find($id);

            if (!$employee) {
                return response()->json([
                    'status'  => false,
                    'code'    => 404,
                    'message' => 'Employee not found.'
                ], 404);
            }

            UserModel::where('employee_id', $employee->id)->delete();

            $employee->delete();

            DB::commit();

            return response()->json([
                'status'  => true,
                'code'    => 200,
                'message' => 'Employee deleted successfully.'
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();

            return response()->json([
                'status' => false,
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    public function store(Request $request): JsonResponse
    {
    DB::beginTransaction();

    try {
        $id = $request->input('id');

        if ($id) {
            abort_unless(auth()->user()?->can('update employee'), 403);
        } else {
            abort_unless(auth()->user()?->can('create employee'), 403);
        }

        $validated = $request->validate([
            // employee
            'lname' => ['required', 'string', 'max:100'],
            'fname' => ['required', 'string', 'max:100'],
            'mname' => ['nullable', 'string', 'max:100'],
            'ecode' => ['required', 'string', 'max:50', Rule::unique('employee', 'ecode')->ignore($id, 'id')],
            'dtrid' => ['nullable'],
            'bankacc' => ['nullable', 'string', 'max:100'],
            'birthdate' => ['nullable'],
            'branch' => ['nullable'],
            'department' => ['nullable'],
            'empos' => ['nullable'],
            'superid' => ['nullable'],
            'emremark' => ['nullable'],
            'taxexemp' => ['nullable'],
            'entrydate' => ['nullable'],
            'dateperma' => ['nullable'],
            'dateeffect' => ['nullable'],
            'sssno' => ['nullable', 'string', 'max:50'],
            'tin' => ['nullable', 'string', 'max:50'],
            'philno' => ['nullable', 'string', 'max:50'],
            'pagibigmid' => ['nullable', 'string', 'max:50'],
            'pagibigtrack' => ['nullable', 'string', 'max:50'],

            // eminfo
            'street' => ['nullable', 'string', 'max:255'],
            'barangay' => ['nullable', 'string', 'max:255'],
            'municipality' => ['nullable', 'string', 'max:255'],
            'province' => ['nullable', 'string', 'max:255'],
            'zipcode' => ['nullable', 'string', 'max:50'],
            'citizenship' => ['nullable', 'string', 'max:100'],
            'age' => ['nullable'],
            'sex' => ['nullable'],
            'cstatus' => ['nullable'],
            'contactno' => ['nullable', 'string', 'max:100'],
            'emailadd' => ['nullable', 'string', 'max:150'],
            'spousename' => ['nullable', 'string', 'max:150'],
            'contactpemer' => ['nullable', 'string', 'max:150'],
            'contactnoemer' => ['nullable', 'string', 'max:100'],

            // children
            'children_name' => ['nullable', 'array'],
            'children_name.*' => ['nullable', 'string', 'max:150'],
            'children_bdate' => ['nullable', 'array'],
            'children_bdate.*' => ['nullable'],

            // previous designation
            'prev_designation_name' => ['nullable', 'array'],
            'prev_designation_name.*' => ['nullable', 'string', 'max:150'],
            'prev_designation_from' => ['nullable', 'array'],
            'prev_designation_from.*' => ['nullable'],
            'prev_designation_to' => ['nullable', 'array'],
            'prev_designation_to.*' => ['nullable'],
        ]);

        // 1) SAVE EMPLOYEE
        $employeePayload = [
            'lname'        => $validated['lname'],
            'fname'        => $validated['fname'],
            'mname'        => $validated['mname'] ?? null,
            'ecode'        => $validated['ecode'],
            'dtrid'        => $validated['dtrid'] ?? null,
            'bankacc'      => $validated['bankacc'] ?? null,
            'bday'         => $validated['birthdate'] ?? null,

            'branch'       => $validated['branch'] ?: null,
            'dept'         => $validated['department'] ?: null,
            'empos'        => $validated['empos'] ?: null,
            'designation'  => $validated['empos'] ?: 0,

            'superid'      => $validated['superid'] ?: 0,
            'emrem'        => $request->has('active') ? 1 : 0,
            'emremark'     => $validated['emremark'] ?: null,

            'entrydate'    => $validated['entrydate'] ?: null,
            'dateperma'    => $validated['dateperma'] ?: null,
            'dateeffect'   => $validated['dateeffect'] ?: null,

            'taxexemp'     => $validated['taxexemp'] ?: null,
            'sssno'        => $validated['sssno'] ?? null,
            'tin'          => $validated['tin'] ?? null,
            'philno'       => $validated['philno'] ?? null,
            'pagibigmid'   => $validated['pagibigmid'] ?? null,
            'pagibigtrack' => $validated['pagibigtrack'] ?? null,
        ];

        if ($id) {
            $employee = EmployeeModel::findOrFail($id);
            $employee->fill($employeePayload);
            $employee->save();
        } else {
            $employee = EmployeeModel::create($employeePayload);
        }

        $employeeId = $employee->id;

        // sync linked auth/account record in muser
        $this->syncEmployeeToUser($employee);

        // 2) SAVE EMINFO
        $eminfoPayload = [
            'id'            => $employeeId,
            'zipcode'       => $validated['zipcode'] ?? null,
            'street'        => $validated['street'] ?? null,
            'barangay'      => $validated['barangay'] ?? null,
            'municipality'  => $validated['municipality'] ?? null,
            'province'      => $validated['province'] ?? null,
            'age'           => $validated['age'] ?? null,
            'sex'           => $validated['sex'] ?? null,
            'cstatus'       => $validated['cstatus'] ?? null,
            'bdate'         => $validated['birthdate'] ?? null,
            'citizenship'   => $validated['citizenship'] ?? null,
            'contactno'     => $validated['contactno'] ?? null,
            'emailadd'      => $validated['emailadd'] ?? null,
            'spousename'    => $validated['spousename'] ?? null,
            'contactpemer'  => $validated['contactpemer'] ?? null,
            'contactnoemer' => $validated['contactnoemer'] ?? null,
        ];

        EmployeeInformationModel::updateOrCreate(
            ['id' => $employeeId],
            $eminfoPayload
        );

        // 3) SAVE CHILDREN
        ChildrenModel::where('emid', $employeeId)->delete();

        $childrenNames = $request->input('children_name', []);
        $childrenBdates = $request->input('children_bdate', []);

        foreach ($childrenNames as $index => $childName) {
            if (!filled($childName)) {
                continue;
            }

            ChildrenModel::create([
                'emid'  => $employeeId,
                'name'  => $childName,
                'bdate' => $childrenBdates[$index] ?? null,
            ]);
        }

        // 4) SAVE PREVIOUS DESIGNATION
        EmprevDesignationModel::where('emid', $employeeId)->delete();

        $prevNames = $request->input('prev_designation_name', []);
        $prevFroms = $request->input('prev_designation_from', []);
        $prevTos   = $request->input('prev_designation_to', []);

        foreach ($prevNames as $index => $prevName) {
            if (!filled($prevName)) {
                continue;
            }

            EmprevDesignationModel::create([
                'emid' => $employeeId,
                'name' => $prevName,
                'dfr'  => $prevFroms[$index] ?? null,
                'dto'  => $prevTos[$index] ?? null,
            ]);
        }

        DB::commit();

        $employee->load([
            'department:id,name',
            'branchDetail:id,name',
            'position:id,title',
            'taxExemption:id,taxtitle',
            'eminfo',
        ]);

        return response()->json([
            'status'  => true,
            'message' => $id ? 'Employee updated successfully.' : 'Employee saved successfully.',
            'data'    => [
                'employee' => $employee
            ],
        ]);

    } catch (ValidationException $e) {
        DB::rollBack();

        return response()->json([
            'status'  => false,
            'message' => 'Validation failed.',
            'errors'  => $e->errors(),
        ], 422);

    } catch (\Throwable $e) {
        DB::rollBack();

        return response()->json([
            'status'  => false,
            'message' => $e->getMessage(),
            'line'    => $e->getLine(),
            'file'    => $e->getFile(),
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

        $employee->emrem = (int) $request->input('active', 0) ? 1 : 0;
        $employee->save();
        $employee->refresh();

        return response()->json([
            'status'  => true,
            'message' => 'Status updated.',
            'data'    => [
                'active' => $employee->emrem
            ]
        ]);
    }

    public function loadPosition(): JsonResponse
    {
        abort_unless(auth()->user()?->can('view employee'), 403);

        $positions = PositionModel::orderBy('title')->get();

            LogHistory::create([
            'uid'      => auth()->id(),
            'activity' => "Get Data Position",
            'logdate'  => now(),
            'actionType' => "View"
        ]);

        return response()->json([
            'status' => true,
            'code'   => 200,
            'data'   => [
                'position' => $positions
            ]
        ]);
    }
}
