<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pages\Setup;

use App\Http\Controllers\Controller;
use App\Models\ChildrenModel;
use App\Models\AccountGroup;
use App\Models\ComBranch;
use App\Models\DepartmentModel;
use App\Models\Employee201Document;
use App\Models\EmployeeInformationModel;
use App\Models\EmployeeModel;
use App\Models\EmployeeRemarkModel;
use App\Models\EmployeeStatusModel;
use App\Models\EmprevDesignationModel;
use App\Models\PositionModel;
use App\Models\Sex;
use App\Models\TaxTableNameModel;
use App\Models\UserManagement\UserModel;
use App\Services\Employee\EmployeeAccountLifecycleService;
use App\Services\Employee\EmployeeAccountResolution;
use App\Services\System\ActivityLogger;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;

class EmployeeController extends Controller
{
    private const MODULE_KEY = 'employee';

    public function __construct(
        private readonly ActivityLogger $activityLogger,
        private readonly EmployeeAccountLifecycleService $employeeAccounts
    ) {
        $this->middleware('auth');
    }

    public function index()
    {
        abort_unless(auth()->user()?->can('view employee'), 403);

        $this->logActivity(
            actionKey: 'view',
            activity: 'Viewed employee setup page for employee profile and account management.'
        );

        return view('pages.setup.employee.index', [
            'accountGroups' => AccountGroup::query()->orderByDesc('is_active')->orderBy('code')->get(['id', 'code', 'name', 'is_active']),
        ]);
    }

    public function loadEmployeeRemark(): JsonResponse
    {
        abort_unless(auth()->user()?->can('view employee'), 403);

        $empremark = EmployeeRemarkModel::orderBy('title')->get();

        return response()->json([
            'status' => true,
            'code' => 200,
            'data' => [
                'EmployeeRemark' => $empremark,
            ],
        ]);
    }

    public function loadTaxExemption(): JsonResponse
    {
        abort_unless(auth()->user()?->can('view employee'), 403);

        $taxExemptions = TaxTableNameModel::orderBy('taxtitle')->get();

        return response()->json([
            'status' => true,
            'code' => 200,
            'data' => [
                'taxExemptions' => $taxExemptions,
            ],
        ]);
    }

    public function loademstatus(): JsonResponse
    {
        abort_unless(auth()->user()?->can('view employee'), 403);

        $emstatus = EmployeeStatusModel::orderBy('name')->get();

        return response()->json([
            'status' => true,
            'code' => 200,
            'data' => [
                'emstatus' => $emstatus,
            ],
        ]);
    }

    public function loadSex(): JsonResponse
    {
        abort_unless(auth()->user()?->can('view employee'), 403);

        $sex = Sex::orderBy('name')->get();

        return response()->json([
            'status' => true,
            'code' => 200,
            'data' => [
                'sex' => $sex,
            ],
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

    private function syncEmployeeToUser(
        EmployeeModel $employee,
        ?EmployeeAccountResolution $resolution = null,
        array $accountOverrides = []
    ): EmployeeAccountResolution
    {
        $fullname = $this->buildEmployeeFullname($employee);
        $resolution ??= $this->employeeAccounts->resolveForProvisioning($employee);
        $user = $resolution->account;

        $user->fullname = $fullname;
        $user->dept = $employee->dept;
        $positionId = (int) ($employee->empos ?? 0);
        $positionTitle = $positionId > 0 ? PositionModel::query()->whereKey($positionId)->value('title') : null;
        $user->position = $positionTitle ?: ($positionId > 0 ? (string) $positionId : null);
        if (Schema::hasColumn('muser', 'position_id')) {
            $user->position_id = $positionId > 0 ? $positionId : null;
        }

        if ($resolution->wasCreated()) {
            $user->role_type = 5;
            $user->levid = 5;
            $user->username = $employee->accname ?: null;
            $user->uname = $employee->accname ?: null;

            if (! empty($employee->accpass)) {
                $user->spassword = $employee->accpass;
            }
        }

        foreach ($accountOverrides as $attribute => $value) {
            if (! in_array($attribute, ['username', 'uname', 'spassword'], true)) {
                continue;
            }

            $user->{$attribute} = $value;
        }

        $user->save();

        return $resolution;
    }

    public function loadEmployee(): JsonResponse
    {
        abort_unless(auth()->user()?->can('view employee'), 403);

        $employee = EmployeeModel::with([
            'department:id,name',
            'branchDetail:id,name',
            'position:id,title',
            'taxExemption:id,taxtitle',
            'latestResignation:emresigned.id,emresigned.emid,emresigned.datefile,emresigned.reason,emresigned.dateeffect,emresigned.remarks,emresigned.clearance,emresigned.status,emresigned.approved_by,emresigned.approved_at,emresigned.action_remarks',
            'latestResignation.remark:id,title',
            'latestResignation.approvedBy:id,fullname,username,uname',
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
                'account_group',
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
                'employee_type',
                'work_category',
                'dateregsign',
                'reasonforresign',
                'lastdaywork',
                'inactive_date',
                'inactive_reason',
            ])
            ->orderBy('lname')
            ->orderBy('fname')
            ->get();

        return response()->json([
            'status' => true,
            'code' => 200,
            'data' => [
                'Employee' => $employee,
            ],
        ]);
    }

    public function accountData($id): JsonResponse
    {
        abort_unless(auth()->user()?->can('update employee'), 403);

        $employee = EmployeeModel::select('id', 'lname', 'fname', 'mname', 'accname')
            ->find($id);

        if (! $employee) {
            return response()->json([
                'status' => false,
                'message' => 'Employee not found.',
            ], 404);
        }

        $user = UserModel::where('employee_id', $id)
            ->where('account_context', UserModel::CONTEXT_EMPLOYEE)
            ->first();

        return response()->json([
            'status' => true,
            'data' => [
                'employee' => $employee,
                'account' => [
                    'username' => $user?->username ?? $employee->accname,
                ],
            ],
        ]);
    }

    public function saveAccount(Request $request): JsonResponse
    {
        try {
            abort_unless(auth()->user()?->can('update employee'), 403);

            DB::beginTransaction();

            $employee = EmployeeModel::with([
                'department:id,name',
                'branchDetail:id,name',
                'position:id,title',
                'taxExemption:id,taxtitle',
                'remark:id,title',
                'supervisor:id,ecode,lname,fname,mname',
            ])->lockForUpdate()->findOrFail($request->id);

            $resolution = $this->employeeAccounts->resolveForProvisioning($employee);
            $existingUser = $resolution->account;
            $oldUsername = $existingUser->username ?? $employee->accname;

            $validated = $request->validate([
                'id' => ['required', 'integer', 'exists:employee,id'],
                'accname' => [
                    'required',
                    'string',
                    'max:100',
                    Rule::unique('employee', 'accname')->ignore($request->id, 'id'),
                    Rule::unique('muser', 'username')->ignore($existingUser->id, 'id'),
                ],
                'accpass' => [
                    $employee->accpass ? 'nullable' : 'required',
                    'string',
                    'max:100',
                ],
            ]);

            $employee->accname = $validated['accname'];

            $hashedPassword = null;

            if (! empty($validated['accpass'])) {
                $hashedPassword = Hash::make($validated['accpass']);
                $employee->accpass = $hashedPassword;
            }

            $employee->save();

            $accountOverrides = [
                'username' => $validated['accname'],
                'uname' => $validated['accname'],
            ];
            if ($hashedPassword !== null) {
                $accountOverrides['spassword'] = $hashedPassword;
            }

            $resolution = $this->syncEmployeeToUser($employee, $resolution, $accountOverrides);
            $user = $resolution->account;

            DB::commit();

            $this->logActivity(
                actionKey: 'update',
                activity: sprintf(
                    'Updated employee account: %s; username=%s -> %s; password=%s; linked_user_id=%s.',
                    $this->describeEmployeeIdentity($employee),
                    $this->formatAuditValue($oldUsername),
                    $this->formatAuditValue($user->username),
                    $hashedPassword !== null ? 'updated' : 'unchanged',
                    $this->formatAuditValue($user->id)
                ),
                employeeId: (int) $employee->id
            );

            return response()->json([
                'status' => true,
                'message' => 'Employee account saved successfully.',
            ]);
        } catch (ValidationException $e) {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }

            return response()->json([
                'status' => false,
                'message' => 'Validation failed.',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Throwable $e) {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }

            report($e);

            return response()->json([
                'status' => false,
                'message' => 'Employee account provisioning could not be completed. Please try again or contact an administrator.',
            ], 500);
        }
    }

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
            'employee201Documents',
            'latestResignation:emresigned.id,emresigned.emid,emresigned.datefile,emresigned.reason,emresigned.dateeffect,emresigned.remarks,emresigned.clearance,emresigned.status,emresigned.approved_by,emresigned.approved_at,emresigned.action_remarks',
            'latestResignation.remark:id,title',
            'latestResignation.approvedBy:id,fullname,username,uname',
        ])
            ->find($id);

        if (! $employee) {
            return response()->json([
                'status' => false,
                'code' => 404,
                'message' => 'Employee not found.',
            ], 404);
        }

        return response()->json([
            'status' => true,
            'code' => 200,
            'data' => [
                'employee' => $employee,
                'documents' => $employee->employee201Documents,
            ],
        ]);
    }

    public function destroy($id): JsonResponse
    {
        abort_unless(auth()->user()?->can('delete employee'), 403);

        DB::beginTransaction();

        try {
            $employee = EmployeeModel::with([
                'department:id,name',
                'branchDetail:id,name',
                'position:id,title',
                'taxExemption:id,taxtitle',
                'remark:id,title',
                'supervisor:id,ecode,lname,fname,mname',
                'eminfo',
                'employee201Documents',
            ])->find($id);

            if (! $employee) {
                DB::rollBack();

                return response()->json([
                    'status' => false,
                    'code' => 404,
                    'message' => 'Employee not found.',
                ], 404);
            }

            $employeeSummary = $this->describeEmployee($employee);
            try {
                $this->employeeAccounts->assertEmployeeDeletionAllowed($employee);
            } catch (\RuntimeException $exception) {
                DB::rollBack();

                return response()->json([
                    'status' => false,
                    'code' => 409,
                    'message' => $exception->getMessage(),
                ], 409);
            }

            $hadLinkedUser = UserModel::where('employee_id', $employee->id)
                ->where('account_context', UserModel::CONTEXT_EMPLOYEE)
                ->exists();
            $photoPath = $employee->eminfo?->image;
            $documentPaths = $employee->employee201Documents->pluck('file_path')->filter()->values()->all();

            $this->employeeAccounts->deleteEmployeeAccount($employee);
            Employee201Document::where('employee_id', $employee->id)->delete();

            $employee->delete();

            if ($photoPath) {
                if (Storage::disk('public')->exists($photoPath)) {
                    Storage::disk('public')->delete($photoPath);
                }
            }

            foreach ($documentPaths as $documentPath) {
                if (Storage::disk('public')->exists($documentPath)) {
                    Storage::disk('public')->delete($documentPath);
                }
            }

            DB::commit();

            $this->logActivity(
                actionKey: 'delete',
                activity: sprintf(
                    'Deleted employee: %s; deleted linked user account=%s.',
                    $employeeSummary,
                    $hadLinkedUser ? 'yes' : 'no'
                ),
                employeeId: (int) $employee->id
            );

            return response()->json([
                'status' => true,
                'code' => 200,
                'message' => 'Employee deleted successfully.',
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
                'account_group' => ['nullable', 'string', 'max:20', Rule::exists('account_groups', 'code')],
                'taxexemp' => ['nullable'],
                'entrydate' => ['nullable'],
                'dateperma' => ['nullable'],
                'dateeffect' => ['nullable'],
                'employee_type' => ['nullable', 'string', 'in:regular,non_regularized,outsourced,key_personnel'],
                'work_category' => ['nullable', 'string', 'in:office,non_office'],
                'sssno' => ['nullable', 'string', 'max:50'],
                'tin' => ['nullable', 'string', 'max:50'],
                'philno' => ['nullable', 'string', 'max:50'],
                'pagibigmid' => ['nullable', 'string', 'max:50'],
                'pagibigtrack' => ['nullable', 'string', 'max:50'],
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
                'employee_photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
                'employee_201_documents' => ['nullable', 'array'],
                'employee_201_documents.*' => ['file', 'mimes:pdf,jpg,jpeg,png,webp,doc,docx', 'max:20480'],
                'existing_201_document_ids' => ['nullable', 'array'],
                'existing_201_document_ids.*' => ['integer'],
                'children_name' => ['nullable', 'array'],
                'children_name.*' => ['nullable', 'string', 'max:150'],
                'children_bdate' => ['nullable', 'array'],
                'children_bdate.*' => ['nullable'],
                'prev_designation_name' => ['nullable', 'array'],
                'prev_designation_name.*' => ['nullable', 'string', 'max:150'],
                'prev_designation_from' => ['nullable', 'array'],
                'prev_designation_from.*' => ['nullable'],
                'prev_designation_to' => ['nullable', 'array'],
                'prev_designation_to.*' => ['nullable'],
            ]);

            $submittedAccountGroup = trim((string) ($validated['account_group'] ?? ''));
            $accountGroup = $submittedAccountGroup !== ''
                ? AccountGroup::query()->whereRaw('UPPER(code) = ?', [strtoupper($submittedAccountGroup)])->first()
                : null;

            if ($submittedAccountGroup !== '' && ! $accountGroup) {
                throw ValidationException::withMessages([
                    'account_group' => ['The selected Account is invalid.'],
                ]);
            }

            if ($submittedAccountGroup !== '' && $accountGroup && ! $accountGroup->is_active) {
                $existingAccountGroup = $id
                    ? EmployeeModel::query()->whereKey((int) $id)->value('account_group')
                    : null;

                if (strtoupper((string) $existingAccountGroup) !== strtoupper($accountGroup->code)) {
                    throw ValidationException::withMessages([
                        'account_group' => ['The selected Account is inactive and cannot be assigned to a new employee or changed to this Account.'],
                    ]);
                }
            }

            $employeePayload = [
                'lname' => $validated['lname'],
                'fname' => $validated['fname'],
                'mname' => $validated['mname'] ?? null,
                'ecode' => $validated['ecode'],
                'dtrid' => $validated['dtrid'] ?? null,
                'bankacc' => $validated['bankacc'] ?? null,
                'bday' => $validated['birthdate'] ?? null,
                'branch' => $validated['branch'] ?: null,
                'dept' => $validated['department'] ?: null,
                'empos' => $validated['empos'] ?: null,
                'designation' => $validated['empos'] ?: 0,
                'superid' => $validated['superid'] ?: 0,
                'emrem' => $request->has('active') ? 1 : 0,
                'emremark' => $validated['emremark'] ?: null,
                'account_group' => $accountGroup
                    ? $accountGroup->code
                    : null,
                'entrydate' => $validated['entrydate'] ?: null,
                'dateperma' => $validated['dateperma'] ?: null,
                'dateeffect' => $validated['dateeffect'] ?: null,
                'employee_type' => $validated['employee_type'] ?? 'regular',
                'work_category' => $validated['work_category'] ?? 'office',
                'taxexemp' => $validated['taxexemp'] ?: null,
                'sssno' => $validated['sssno'] ?? null,
                'tin' => $validated['tin'] ?? null,
                'philno' => $validated['philno'] ?? null,
                'pagibigmid' => $validated['pagibigmid'] ?? null,
                'pagibigtrack' => $validated['pagibigtrack'] ?? null,
            ];

            $oldEmployee = null;

            if ($id) {
                $employee = EmployeeModel::query()->lockForUpdate()->findOrFail($id);
                $oldEmployee = $employee->getOriginal();
                $employee->fill($employeePayload);
                $employee->save();
            } else {
                $employee = EmployeeModel::create($employeePayload);
            }

            $employeeId = $employee->id;

            $this->syncEmployeeToUser($employee);

            $existingEmployeeInfo = EmployeeInformationModel::find($employeeId);

            $eminfoPayload = [
                'id' => $employeeId,
                'zipcode' => $validated['zipcode'] ?? null,
                'street' => $validated['street'] ?? null,
                'barangay' => $validated['barangay'] ?? null,
                'municipality' => $validated['municipality'] ?? null,
                'province' => $validated['province'] ?? null,
                'age' => $validated['age'] ?? null,
                'sex' => $validated['sex'] ?? null,
                'cstatus' => $validated['cstatus'] ?? null,
                'bdate' => $validated['birthdate'] ?? null,
                'citizenship' => $validated['citizenship'] ?? null,
                'contactno' => $validated['contactno'] ?? null,
                'emailadd' => $validated['emailadd'] ?? null,
                'spousename' => $validated['spousename'] ?? null,
                'contactpemer' => $validated['contactpemer'] ?? null,
                'contactnoemer' => $validated['contactnoemer'] ?? null,
            ];

            if ($request->hasFile('employee_photo')) {
                $eminfoPayload['image'] = $this->storeEmployeePhoto(
                    file: $request->file('employee_photo'),
                    employeeCode: $employee->ecode,
                    existingPath: $existingEmployeeInfo?->image
                );
            }

            EmployeeInformationModel::updateOrCreate(
                ['id' => $employeeId],
                $eminfoPayload
            );

            ChildrenModel::where('emid', $employeeId)->delete();

            $childrenNames = $request->input('children_name', []);
            $childrenBdates = $request->input('children_bdate', []);

            foreach ($childrenNames as $index => $childName) {
                if (! filled($childName)) {
                    continue;
                }

                ChildrenModel::create([
                    'emid' => $employeeId,
                    'name' => $childName,
                    'bdate' => $childrenBdates[$index] ?? null,
                ]);
            }

            EmprevDesignationModel::where('emid', $employeeId)->delete();

            $prevNames = $request->input('prev_designation_name', []);
            $prevFroms = $request->input('prev_designation_from', []);
            $prevTos = $request->input('prev_designation_to', []);

            foreach ($prevNames as $index => $prevName) {
                if (! filled($prevName)) {
                    continue;
                }

                EmprevDesignationModel::create([
                    'emid' => $employeeId,
                    'name' => $prevName,
                    'dfr' => $prevFroms[$index] ?? null,
                    'dto' => $prevTos[$index] ?? null,
                ]);
            }

            $existingDocuments = Employee201Document::where('employee_id', $employeeId)->get();

            if ($request->exists('existing_201_document_ids')) {
                $keepDocumentIds = collect($request->input('existing_201_document_ids', []))
                    ->filter(fn ($value) => filled($value))
                    ->map(fn ($value) => (int) $value)
                    ->values();

                foreach ($existingDocuments as $document) {
                    if ($keepDocumentIds->contains((int) $document->id)) {
                        continue;
                    }

                    if ($document->file_path && Storage::disk('public')->exists($document->file_path)) {
                        Storage::disk('public')->delete($document->file_path);
                    }

                    $document->delete();
                }
            }

            if ($request->hasFile('employee_201_documents')) {
                foreach ($request->file('employee_201_documents') as $uploadedFile) {
                    $storedPath = $uploadedFile->store(
                        'employee-201-files/' . Str::slug((string) $employee->ecode ?: 'employee-' . $employeeId),
                        'public'
                    );

                    Employee201Document::create([
                        'employee_id' => $employeeId,
                        'original_name' => $uploadedFile->getClientOriginalName(),
                        'file_path' => $storedPath,
                        'mime_type' => $uploadedFile->getMimeType(),
                        'file_size' => $uploadedFile->getSize(),
                        'uploaded_by' => auth()->id(),
                        'uploaded_at' => now(),
                    ]);
                }
            }

            DB::commit();

            $employee->load([
                'department:id,name',
                'branchDetail:id,name',
                'position:id,title',
                'taxExemption:id,taxtitle',
                'remark:id,title',
                'supervisor:id,ecode,lname,fname,mname',
                'eminfo',
                'children',
                'previousDesignations',
                'employee201Documents',
                'latestResignation:emresigned.id,emresigned.emid,emresigned.datefile,emresigned.reason,emresigned.dateeffect,emresigned.remarks,emresigned.clearance,emresigned.status,emresigned.approved_by,emresigned.approved_at,emresigned.action_remarks',
                'latestResignation.remark:id,title',
                'latestResignation.approvedBy:id,fullname,username,uname',
            ]);

            $childrenCount = $this->countFilledItems($childrenNames);
            $previousDesignationCount = $this->countFilledItems($prevNames);
            $documentCount = Employee201Document::where('employee_id', $employeeId)->count();

            $this->logActivity(
                actionKey: $id ? 'update' : 'create',
                activity: $id
                    ? sprintf(
                        'Updated employee profile: %s; changes: %s; children_saved=%d; previous_designations_saved=%d; documents_saved=%d.',
                        $this->describeEmployee($employee),
                        $this->buildEmployeeChangeSummary($oldEmployee ?? [], $employee),
                        $childrenCount,
                        $previousDesignationCount,
                        $documentCount
                    )
                    : sprintf(
                        'Created employee profile: %s; children_saved=%d; previous_designations_saved=%d; documents_saved=%d.',
                        $this->describeEmployee($employee),
                        $childrenCount,
                        $previousDesignationCount,
                        $documentCount
                    ),
                employeeId: (int) $employeeId
            );

            return response()->json([
                'status' => true,
                'message' => $id ? 'Employee updated successfully.' : 'Employee saved successfully.',
                'data' => [
                    'employee' => $employee,
                ],
            ]);
        } catch (ValidationException $e) {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }

            return response()->json([
                'status' => false,
                'message' => 'Validation failed.',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Throwable $e) {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }

            report($e);

            return response()->json([
                'status' => false,
                'message' => 'Employee information could not be saved. Please try again or contact an administrator.',
            ], 500);
        }
    }

    public function toggleActive(Request $request, $id): JsonResponse
    {
        abort_unless(auth()->user()?->can('toggle employee active'), 403);

        $employee = EmployeeModel::with([
            'department:id,name',
            'branchDetail:id,name',
            'position:id,title',
            'taxExemption:id,taxtitle',
            'remark:id,title',
            'supervisor:id,ecode,lname,fname,mname',
        ])->find($id);

        if (! $employee) {
            return response()->json([
                'status' => false,
                'message' => 'Employee not found.',
            ], 404);
        }

        $oldActive = $employee->emrem;

        $employee->emrem = (int) $request->input('active', 0) ? 1 : 0;
        $employee->save();
        $employee->refresh()->load([
            'department:id,name',
            'branchDetail:id,name',
            'position:id,title',
            'taxExemption:id,taxtitle',
            'remark:id,title',
            'supervisor:id,ecode,lname,fname,mname',
        ]);

        $this->logActivity(
            actionKey: 'update',
            activity: sprintf(
                'Updated employee active status: %s; active: %s -> %s.',
                $this->describeEmployeeIdentity($employee),
                $this->formatActiveStatus($oldActive),
                $this->formatActiveStatus($employee->emrem)
            ),
            employeeId: (int) $employee->id
        );

        return response()->json([
            'status' => true,
            'message' => 'Status updated.',
            'data' => [
                'active' => $employee->emrem,
            ],
        ]);
    }

    public function loadPosition(): JsonResponse
    {
        abort_unless(auth()->user()?->can('view employee'), 403);

        $positions = PositionModel::orderBy('title')->get();

        return response()->json([
            'status' => true,
            'code' => 200,
            'data' => [
                'position' => $positions,
            ],
        ]);
    }

    public function preview201File(int $id)
    {
        abort_unless(auth()->user()?->can('view employee'), 403);

        $employee = $this->loadEmployee201Profile($id);

        return view('pages.setup.employee.print_201', [
            'employee' => $employee,
            'companyName' => config('app.company_name') ?: config('app.name', 'HR Management'),
            'companyLogo' => asset('images/favicon.png'),
            'photoSource' => $employee->eminfo?->photo_url,
            'isPdf' => false,
        ]);
    }

    public function download201FilePdf(int $id)
    {
        abort_unless(auth()->user()?->can('view employee'), 403);

        $employee = $this->loadEmployee201Profile($id);

        $pdf = Pdf::loadView('pages.setup.employee.print_201', [
            'employee' => $employee,
            'companyName' => config('app.company_name') ?: config('app.name', 'HR Management'),
            'companyLogo' => public_path('images/favicon.png'),
            'photoSource' => $this->resolveEmployeePhotoPath($employee->eminfo?->image),
            'isPdf' => true,
        ])->setPaper('a4', 'portrait');

        $filename = '201-file-' . ($employee->ecode ?: $employee->id) . '.pdf';

        return $pdf->download($filename);
    }

    public function save201Attachments(Request $request, int $id): JsonResponse
    {
        abort_unless(auth()->user()?->can('update employee'), 403);

        $employee = EmployeeModel::find($id);

        if (! $employee) {
            return response()->json([
                'status' => false,
                'message' => 'Employee not found.',
            ], 404);
        }

        try {
            $validated = $request->validate([
                'employee_201_documents' => ['nullable', 'array'],
                'employee_201_documents.*' => ['file', 'mimes:pdf,jpg,jpeg,png,webp,doc,docx', 'max:20480'],
            ]);

            if (! $request->hasFile('employee_201_documents')) {
                return response()->json([
                    'status' => false,
                    'message' => 'Please choose at least one attachment to save.',
                ], 422);
            }

            foreach ($request->file('employee_201_documents', []) as $uploadedFile) {
                $storedPath = $uploadedFile->store(
                    'employee-201-files/' . Str::slug((string) $employee->ecode ?: 'employee-' . $employee->id),
                    'public'
                );

                Employee201Document::create([
                    'employee_id' => $employee->id,
                    'original_name' => $uploadedFile->getClientOriginalName(),
                    'file_path' => $storedPath,
                    'mime_type' => $uploadedFile->getMimeType(),
                    'file_size' => $uploadedFile->getSize(),
                    'uploaded_by' => auth()->id(),
                    'uploaded_at' => now(),
                ]);
            }

            $employee->load('employee201Documents');

            return response()->json([
                'status' => true,
                'message' => 'Attachments saved successfully.',
                'data' => [
                    'documents' => $employee->employee201Documents,
                ],
            ]);
        } catch (ValidationException $e) {
            return response()->json([
                'status' => false,
                'message' => 'Validation failed.',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Throwable $e) {
            return response()->json([
                'status' => false,
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    public function list201Attachments(int $id): JsonResponse
    {
        abort_unless(auth()->user()?->can('view employee'), 403);

        $employee = EmployeeModel::find($id);

        if (! $employee) {
            return response()->json([
                'status' => false,
                'message' => 'Employee not found.',
            ], 404);
        }

        $employee->load('employee201Documents');

        return response()->json([
            'status' => true,
            'data' => [
                'documents' => $employee->employee201Documents,
            ],
        ]);
    }

    public function open201Attachment(int $id, int $documentId)
    {
        abort_unless(auth()->user()?->can('view employee'), 403);

        $document = Employee201Document::where('employee_id', $id)
            ->where('id', $documentId)
            ->first();

        if (! $document) {
            abort(404, 'Attachment not found.');
        }

        if (! $document->file_path || ! Storage::disk('public')->exists($document->file_path)) {
            abort(404, 'Attachment file is missing.');
        }

        return Storage::disk('public')->response(
            $document->file_path,
            $document->original_name,
            [
                'Content-Type' => $document->mime_type ?: 'application/octet-stream',
                'Content-Disposition' => ResponseHeaderBag::DISPOSITION_INLINE . '; filename="' . addslashes((string) $document->original_name) . '"',
            ]
        );
    }

    private function loadEmployee201Profile(int $id): EmployeeModel
    {
        return EmployeeModel::with([
            'department:id,name',
            'branchDetail:id,name',
            'position:id,title',
            'supervisor:id,lname,fname,mname',
            'taxExemption:id,taxtitle',
            'eminfo.sexDetail:id,name',
            'eminfo.civilStatus:id,name',
            'children',
            'employee201Documents',
        ])->findOrFail($id);
    }

    private function resolveEmployeePhotoPath(?string $relativePath): ?string
    {
        if (! $relativePath) {
            return null;
        }

        try {
            $absolutePath = Storage::disk('public')->path($relativePath);

            return is_file($absolutePath) ? $absolutePath : null;
        } catch (\Throwable) {
            return null;
        }
    }

    private function logActivity(string $actionKey, string $activity, ?int $employeeId = null): void
    {
        try {
            $this->activityLogger->write(
                moduleKey: self::MODULE_KEY,
                actionKey: $actionKey,
                activity: $activity,
                employeeId: $employeeId
            );
        } catch (\Throwable) {
            // Keep logging non-blocking so employee setup actions still work.
        }
    }

    private function describeEmployee(EmployeeModel $employee): string
    {
        $employee->loadMissing([
            'department:id,name',
            'branchDetail:id,name',
            'position:id,title',
            'taxExemption:id,taxtitle',
            'remark:id,title',
            'supervisor:id,ecode,lname,fname,mname',
        ]);

        return sprintf(
            'id=%d, ecode=%s, name=%s, branch=%s, department=%s, position=%s, supervisor=%s, tax_exemption=%s, employee_remark=%s, active=%s',
            (int) $employee->id,
            $this->formatAuditValue($employee->ecode),
            $this->formatAuditValue($this->buildEmployeeDisplayName($employee)),
            $this->formatBranchReference($this->normalizeNullableInt($employee->branch), $employee->branchDetail),
            $this->formatDepartmentReference($this->normalizeNullableInt($employee->dept), $employee->department),
            $this->formatPositionReference($this->normalizeNullableInt($employee->empos), $employee->position),
            $this->formatSupervisorReference($this->normalizeNullableInt($employee->superid), $employee->supervisor),
            $this->formatTaxExemptionReference($this->normalizeNullableInt($employee->taxexemp), $employee->taxExemption),
            $this->formatRemarkReference($this->normalizeNullableInt($employee->emremark), $employee->remark),
            $this->formatActiveStatus($employee->emrem)
        );
    }

    private function describeEmployeeIdentity(EmployeeModel $employee): string
    {
        return sprintf(
            'id=%d, ecode=%s, name=%s',
            (int) $employee->id,
            $this->formatAuditValue($employee->ecode),
            $this->formatAuditValue($this->buildEmployeeDisplayName($employee))
        );
    }

    private function buildEmployeeChangeSummary(array $old, EmployeeModel $employee): string
    {
        $changes = [];
        $scalarFields = [
            'ecode',
            'dtrid',
            'lname',
            'fname',
            'mname',
            'bankacc',
            'bday',
            'entrydate',
            'dateperma',
            'dateeffect',
            'employee_type',
            'work_category',
            'account_group',
            'sssno',
            'tin',
            'philno',
            'pagibigmid',
            'pagibigtrack',
        ];

        foreach ($scalarFields as $field) {
            $oldValue = $old[$field] ?? null;
            $newValue = $employee->{$field};

            if ((string) $oldValue !== (string) $newValue) {
                if ($field === 'employee_type') {
                    $oldValue = $this->formatEmployeeType($oldValue);
                    $newValue = $this->formatEmployeeType($newValue);
                }

                if ($field === 'work_category') {
                    $oldValue = $this->formatWorkCategory($oldValue);
                    $newValue = $this->formatWorkCategory($newValue);
                }

                $changes[] = sprintf(
                    '%s: %s -> %s',
                    $field,
                    $this->formatAuditValue($oldValue),
                    $this->formatAuditValue($newValue)
                );
            }
        }

        $oldBranchId = $this->normalizeNullableInt($old['branch'] ?? null);
        $newBranchId = $this->normalizeNullableInt($employee->branch);
        if ($oldBranchId !== $newBranchId) {
            $changes[] = sprintf(
                'branch: %s -> %s',
                $this->formatBranchReference($oldBranchId),
                $this->formatBranchReference($newBranchId, $employee->branchDetail)
            );
        }

        $oldDepartmentId = $this->normalizeNullableInt($old['dept'] ?? null);
        $newDepartmentId = $this->normalizeNullableInt($employee->dept);
        if ($oldDepartmentId !== $newDepartmentId) {
            $changes[] = sprintf(
                'department: %s -> %s',
                $this->formatDepartmentReference($oldDepartmentId),
                $this->formatDepartmentReference($newDepartmentId, $employee->department)
            );
        }

        $oldPositionId = $this->normalizeNullableInt($old['empos'] ?? null);
        $newPositionId = $this->normalizeNullableInt($employee->empos);
        if ($oldPositionId !== $newPositionId) {
            $changes[] = sprintf(
                'position: %s -> %s',
                $this->formatPositionReference($oldPositionId),
                $this->formatPositionReference($newPositionId, $employee->position)
            );
        }

        $oldSupervisorId = $this->normalizeNullableInt($old['superid'] ?? null);
        $newSupervisorId = $this->normalizeNullableInt($employee->superid);
        if ($oldSupervisorId !== $newSupervisorId) {
            $changes[] = sprintf(
                'supervisor: %s -> %s',
                $this->formatSupervisorReference($oldSupervisorId),
                $this->formatSupervisorReference($newSupervisorId, $employee->supervisor)
            );
        }

        $oldRemarkId = $this->normalizeNullableInt($old['emremark'] ?? null);
        $newRemarkId = $this->normalizeNullableInt($employee->emremark);
        if ($oldRemarkId !== $newRemarkId) {
            $changes[] = sprintf(
                'employee_remark: %s -> %s',
                $this->formatRemarkReference($oldRemarkId),
                $this->formatRemarkReference($newRemarkId, $employee->remark)
            );
        }

        $oldTaxExemptionId = $this->normalizeNullableInt($old['taxexemp'] ?? null);
        $newTaxExemptionId = $this->normalizeNullableInt($employee->taxexemp);
        if ($oldTaxExemptionId !== $newTaxExemptionId) {
            $changes[] = sprintf(
                'tax_exemption: %s -> %s',
                $this->formatTaxExemptionReference($oldTaxExemptionId),
                $this->formatTaxExemptionReference($newTaxExemptionId, $employee->taxExemption)
            );
        }

        $oldActive = $old['emrem'] ?? null;
        if ((string) $oldActive !== (string) $employee->emrem) {
            $changes[] = sprintf(
                'active: %s -> %s',
                $this->formatActiveStatus($oldActive),
                $this->formatActiveStatus($employee->emrem)
            );
        }

        return empty($changes)
            ? 'no field values changed'
            : implode('; ', $changes);
    }

    private function formatEmployeeType(mixed $value): string
    {
        return match ((string) ($value ?: 'regular')) {
            'non_regularized' => 'Non-Regularized',
            'outsourced' => 'Outsourced',
            'key_personnel' => 'Key Personnel',
            default => 'Regular',
        };
    }

    private function formatWorkCategory(mixed $value): string
    {
        return ((string) ($value ?: 'office')) === 'non_office'
            ? 'Non-Office'
            : 'Office';
    }

    private function buildEmployeeDisplayName(EmployeeModel $employee): string
    {
        $first = trim((string) $employee->fname);
        $middle = trim((string) $employee->mname);
        $last = trim((string) $employee->lname);

        $givenNames = trim($first . ' ' . $middle);

        if ($last !== '' && $givenNames !== '') {
            return $last . ', ' . $givenNames;
        }

        return trim($last . ' ' . $givenNames);
    }

    private function formatBranchReference(?int $branchId, ?ComBranch $branch = null): string
    {
        if ($branchId === null || $branchId === 0) {
            return 'null';
        }

        $branch ??= ComBranch::query()->find($branchId);

        return sprintf(
            'id=%d, name=%s',
            $branchId,
            $this->formatAuditValue($branch?->name ?? 'Unknown')
        );
    }

    private function formatDepartmentReference(?int $departmentId, ?DepartmentModel $department = null): string
    {
        if ($departmentId === null || $departmentId === 0) {
            return 'null';
        }

        $department ??= DepartmentModel::query()->find($departmentId);

        return sprintf(
            'id=%d, name=%s',
            $departmentId,
            $this->formatAuditValue($department?->name ?? 'Unknown')
        );
    }

    private function formatPositionReference(?int $positionId, mixed $position = null): string
    {
        if ($positionId === null || $positionId === 0) {
            return 'null';
        }

        $position ??= PositionModel::query()->find($positionId);
        $title = is_object($position) ? ($position->title ?? 'Unknown') : 'Unknown';

        return sprintf(
            'id=%d, title=%s',
            $positionId,
            $this->formatAuditValue($title)
        );
    }

    private function formatSupervisorReference(?int $supervisorId, ?EmployeeModel $supervisor = null): string
    {
        if ($supervisorId === null || $supervisorId === 0) {
            return 'null';
        }

        $supervisor ??= EmployeeModel::query()
            ->select('id', 'ecode', 'lname', 'fname', 'mname')
            ->find($supervisorId);

        return sprintf(
            'id=%d, ecode=%s, name=%s',
            $supervisorId,
            $this->formatAuditValue($supervisor?->ecode ?? 'Unknown'),
            $this->formatAuditValue($supervisor ? $this->buildEmployeeDisplayName($supervisor) : 'Unknown')
        );
    }

    private function formatTaxExemptionReference(?int $taxExemptionId, ?TaxTableNameModel $taxExemption = null): string
    {
        if ($taxExemptionId === null || $taxExemptionId === 0) {
            return 'null';
        }

        $taxExemption ??= TaxTableNameModel::query()->find($taxExemptionId);

        return sprintf(
            'id=%d, title=%s',
            $taxExemptionId,
            $this->formatAuditValue($taxExemption?->taxtitle ?? 'Unknown')
        );
    }

    private function formatRemarkReference(?int $remarkId, ?EmployeeRemarkModel $remark = null): string
    {
        if ($remarkId === null || $remarkId === 0) {
            return 'null';
        }

        $remark ??= EmployeeRemarkModel::query()->find($remarkId);

        return sprintf(
            'id=%d, title=%s',
            $remarkId,
            $this->formatAuditValue($remark?->title ?? 'Unknown')
        );
    }

    private function countFilledItems(array $items): int
    {
        return count(array_filter($items, static fn ($item) => filled($item)));
    }

    private function storeEmployeePhoto(
        \Illuminate\Http\UploadedFile $file,
        string $employeeCode,
        ?string $existingPath = null
    ): string {
        if ($existingPath && Storage::disk('public')->exists($existingPath)) {
            Storage::disk('public')->delete($existingPath);
        }

        $filename = sprintf(
            '%s-%s.%s',
            Str::slug($employeeCode ?: 'employee-photo'),
            now()->format('YmdHis'),
            $file->getClientOriginalExtension()
        );

        return $file->storeAs('employee-photos', $filename, 'public');
    }

    private function normalizeNullableInt(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (! is_numeric($value)) {
            return null;
        }

        return (int) $value;
    }

    private function formatActiveStatus(mixed $value): string
    {
        return (string) $value === '1' ? 'Active' : 'Inactive';
    }

    private function formatAuditValue(mixed $value): string
    {
        if ($value === null || $value === '') {
            return 'null';
        }

        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        return (string) $value;
    }
}
