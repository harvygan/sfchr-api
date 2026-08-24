<?php

declare(strict_types=1);

namespace App\Http\Controllers\Employee_Pages;

use App\Http\Controllers\Controller;
use App\Models\EmployeeModel;
use App\Models\Ovtimereq;
use App\Services\System\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class EmployeeOvertimeClaimController extends Controller
{
    private const MODULE_KEY = 'overtime_claim';

    public function __construct(private readonly ActivityLogger $activityLogger)
    {
    }

    public function index(): View
    {
        abort_unless(auth()->user()?->can('view employee overtime claim'), 403);

        $this->writeActivityLog(
            activity: 'Viewed overtime claim page for submitting and tracking personal overtime claims.'
        );

        return view('pages.employee_page.filling.overtime_claim.index');
    }

    public function list(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('view employee overtime claim'), 403);

        $validated = $request->validate([
            'from' => ['nullable', 'date'],
            'to'   => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        $employee = $this->currentEmployee();

        $rows = $this->ownedClaimsQuery($employee)
            ->with([
                'employee',
                'employeeByDtr',
                'requestedBy',
                'notedBy',
                'hrHeadEmployee',
                'approvedBy',
            ])
            ->where('appreq', '1')
            ->where('hrrec', '1')
            ->where('delclaim', '0')
            ->when(! empty($validated['from']), function ($query) use ($validated) {
                $query->where('datefiling', '>=', $validated['from']);
            })
            ->when(! empty($validated['to']), function ($query) use ($validated) {
                $query->where('datefiling', '<=', $validated['to']);
            })
            ->orderBy('datefiling')
            ->orderBy('dincfdate')
            ->orderBy('id')
            ->get()
            ->map(function (Ovtimereq $row) {
                return [
                    'id'                => (int) $row->id,
                    'filing_date'       => $row->datefiling,
                    'inclusive_date'    => $this->formatInclusiveDate($row->dincfdate, $row->dinctdate),
                    'inclusive_hours'   => $row->inchr ?? '0.000',
                    'target'            => $row->targetacc,
                    'accomplishment'    => $row->accomplish,
                    'status'            => $this->resolveStatus($row),
                    'is_claim_editable' => $this->isClaimEditable($row),
                    'can_delete'        => $this->canDelete($row),
                ];
            })
            ->values();

        return response()->json([
            'status' => true,
            'data'   => $rows,
        ]);
    }

    public function showClaimModal(int $id): JsonResponse
    {
        abort_unless(auth()->user()?->can('view employee overtime claim'), 403);

        $employee = $this->currentEmployee();

        $row = $this->ownedClaimsQuery($employee)
            ->with([
                'employee',
                'employeeByDtr',
                'requestedBy',
                'notedBy',
                'hrHeadEmployee',
                'approvedBy',
            ])
            ->where('id', $id)
            ->where('appreq', '1')
            ->where('hrrec', '1')
            ->where('delclaim', '0')
            ->first();

        if (! $row) {
            return response()->json([
                'status'  => false,
                'message' => 'Record not found.',
            ], 404);
        }

        return response()->json([
            'status' => true,
            'data'   => [
                'id'                 => (int) $row->id,
                'filing_date'        => $row->reqfiling ?: now()->format('Y-m-d'),
                'employee_name'      => $row->employeeByDtr?->full_name ?: $row->employee?->full_name,
                'accomplishment'     => $row->accomplish,
                'inclusive_date'     => $this->formatInclusiveDate($row->dincfdate, $row->dinctdate),
                'inclusive_hours'    => $row->inchr ?? '0.000',
                'filed_by'           => $row->requestedBy?->full_name,
                'immediate_superior' => $row->notedBy?->full_name,
                'hrad'               => $row->hrHeadEmployee?->full_name,
                'approved_by'        => $row->approvedBy?->full_name,
                'is_department_approver_workflow' => $row->department_approver_source !== null,
                'status'             => $this->resolveStatus($row),
                'is_claim_editable'  => $this->isClaimEditable($row),
            ],
        ]);
    }

    public function claimOvertime(Request $request, int $id): JsonResponse
    {
        abort_unless(auth()->user()?->can('claim employee overtime claim'), 403);

        $validated = $request->validate([
            'filing_date'    => ['required', 'date'],
            'accomplishment' => ['required', 'string', 'max:4000'],
        ]);

        $employee = $this->currentEmployee();

        $row = $this->ownedClaimsQuery($employee)
            ->with([
                'employee:id,ecode,fname,mname,lname,dtrid',
                'employeeByDtr:id,ecode,fname,mname,lname,dtrid',
            ])
            ->where('id', $id)
            ->where('appreq', '1')
            ->where('hrrec', '1')
            ->where('delclaim', '0')
            ->first();

        if (! $row) {
            return response()->json([
                'status'  => false,
                'message' => 'Record not found.',
            ], 404);
        }

        if (! $this->isClaimEditable($row)) {
            return response()->json([
                'status'  => false,
                'message' => 'This overtime claim can no longer be edited.',
            ], 422);
        }

        $beforeFilingDate = $row->reqfiling ?: '';
        $beforeAccomplishment = $row->accomplish ?? '';
        $beforeStatus = $this->resolveStatus($row);

        $row->reqfiling   = $validated['filing_date'];
        $row->accomplish  = trim($validated['accomplishment']);
        $row->reqclaim    = '2';
        $row->appreqclaim = '2';
        $row->save();

        $freshRow = $row->fresh();

        $this->writeActivityLog(
            actionKey: 'update',
            activity: $this->buildClaimSubmissionActivity(
                row: $row,
                currentEmployee: $employee,
                beforeFilingDate: $beforeFilingDate,
                beforeAccomplishment: $beforeAccomplishment,
                beforeStatus: $beforeStatus,
                afterStatus: $freshRow ? $this->resolveStatus($freshRow) : $this->resolveStatus($row)
            ),
            employeeId: $this->resolveClaimEmployeeId($row, $employee)
        );

        return response()->json([
            'status'  => true,
            'message' => 'Overtime claim submitted successfully.',
            'data'    => [
                'id'                => (int) $row->id,
                'status'            => $this->resolveStatus($freshRow ?? $row),
                'is_claim_editable' => $this->isClaimEditable($freshRow ?? $row),
            ],
        ]);
    }

    public function destroy(int $id): JsonResponse
    {
        abort_unless(auth()->user()?->can('delete employee overtime claim'), 403);

        $employee = $this->currentEmployee();

        $row = $this->ownedClaimsQuery($employee)
            ->with([
                'employee:id,ecode,fname,mname,lname,dtrid',
                'employeeByDtr:id,ecode,fname,mname,lname,dtrid',
            ])
            ->where('id', $id)
            ->where('appreq', '1')
            ->where('hrrec', '1')
            ->where('delclaim', '0')
            ->first();

        if (! $row) {
            return response()->json([
                'status'  => false,
                'message' => 'Record not found.',
            ], 404);
        }

        if (! $this->canDelete($row)) {
            return response()->json([
                'status'  => false,
                'message' => 'This record can no longer be deleted.',
            ], 422);
        }

        $row->update([
            'delclaim' => '1',
        ]);

        $this->writeActivityLog(
            actionKey: 'delete',
            activity: $this->buildDeleteClaimActivity($row, $employee),
            employeeId: $this->resolveClaimEmployeeId($row, $employee)
        );

        return response()->json([
            'status'  => true,
            'message' => 'Overtime claim deleted successfully.',
        ]);
    }

    protected function currentEmployee(): EmployeeModel
    {
        $user = Auth::user();

        abort_unless($user, 401);

        if ($user->relationLoaded('employee') && $user->employee) {
            return $user->employee;
        }

        if (! empty($user->employee_id)) {
            $employee = EmployeeModel::query()->find($user->employee_id);

            if ($employee) {
                return $employee;
            }
        }

        $possibleAccountNames = array_filter([
            $user->username ?? null,
            $user->uname ?? null,
            $user->fullname ?? null,
        ]);

        $employee = EmployeeModel::query()
            ->where(function ($query) use ($possibleAccountNames) {
                foreach ($possibleAccountNames as $value) {
                    $query->orWhere('accname', $value);
                }
            })
            ->first();

        abort_unless($employee, 403, 'Authenticated user is not linked to an employee record.');

        return $employee;
    }

    protected function ownedClaimsQuery(EmployeeModel $employee)
    {
        return Ovtimereq::query()
            ->where(function ($query) use ($employee) {
                $query->where('emid', $employee->id);

                if (! empty($employee->dtrid)) {
                    $query->orWhere('emdtrid', $employee->dtrid);
                }
            });
    }

    protected function isClaimEditable(Ovtimereq $row): bool
    {
        return (string) ($row->delclaim ?? '0') !== '1'
            && (string) ($row->appreq ?? '0') === '1'
            && (string) ($row->hrrec ?? '0') === '1'
            && (string) ($row->hrrecclaim ?? '0') === '0';
    }

    protected function canDelete(Ovtimereq $row): bool
    {
        return (string) ($row->delclaim ?? '0') !== '1'
            && (string) ($row->hrrecclaim ?? '0') === '0';
    }

    protected function resolveStatus(Ovtimereq $row): string
    {
        if ((string) ($row->delclaim ?? '0') === '1') {
            return 'Deleted';
        }

        if ((string) ($row->hrrecclaim ?? '0') === '1') {
            return 'Approved';
        }

        if ((string) ($row->reqclaim ?? '0') === '2') {
            return 'For Approval';
        }

        return 'For Claim';
    }

    protected function formatInclusiveDate(?string $from, ?string $to): string
    {
        if (blank($from) && blank($to)) {
            return '';
        }

        if ($from === $to || blank($to)) {
            return (string) $from;
        }

        return $from . ' - ' . $to;
    }

    private function buildClaimSubmissionActivity(
        Ovtimereq $row,
        EmployeeModel $currentEmployee,
        string $beforeFilingDate,
        string $beforeAccomplishment,
        string $beforeStatus,
        string $afterStatus
    ): string {
        $employee = $row->employee ?? $row->employeeByDtr ?? $currentEmployee;

        return 'Submitted overtime claim: claim_id=' . $row->id
            . ', employee=' . $this->formatEmployeeReference($employee, $currentEmployee)
            . ', filing_date=' . $this->formatValueTransition($beforeFilingDate, (string) $row->reqfiling)
            . ', inclusive_date=' . $this->logValue($this->formatInclusiveDate($row->dincfdate, $row->dinctdate))
            . ', inclusive_hours=' . $this->logValue($row->inchr)
            . ', target=' . $this->logValue($row->targetacc)
            . ', accomplishment=' . $this->formatValueTransition($beforeAccomplishment, (string) $row->accomplish)
            . ', status=' . $beforeStatus . ' -> ' . $afterStatus . '.';
    }

    private function buildDeleteClaimActivity(Ovtimereq $row, EmployeeModel $currentEmployee): string
    {
        $employee = $row->employee ?? $row->employeeByDtr ?? $currentEmployee;

        return 'Deleted overtime claim: claim_id=' . $row->id
            . ', employee=' . $this->formatEmployeeReference($employee, $currentEmployee)
            . ', filing_date=' . $this->logValue($row->reqfiling ?: $row->datefiling)
            . ', inclusive_date=' . $this->logValue($this->formatInclusiveDate($row->dincfdate, $row->dinctdate))
            . ', inclusive_hours=' . $this->logValue($row->inchr)
            . ', target=' . $this->logValue($row->targetacc)
            . ', accomplishment=' . $this->logValue($row->accomplish)
            . ', previous_status=' . $this->resolveStatus($row) . '.';
    }

    private function formatEmployeeReference(?EmployeeModel $employee, EmployeeModel $fallbackEmployee): string
    {
        $resolvedEmployee = $employee ?? $fallbackEmployee;

        return 'id=' . $resolvedEmployee->id
            . ', code=' . $this->logValue($resolvedEmployee->ecode ?: $resolvedEmployee->dtrid)
            . ', name=' . $this->logValue($this->employeeFullName($resolvedEmployee));
    }

    private function employeeFullName(EmployeeModel $employee): string
    {
        return trim(
            ($employee->fname ?? '') . ' ' .
            ($employee->mname ?? '') . ' ' .
            ($employee->lname ?? '')
        );
    }

    private function resolveClaimEmployeeId(Ovtimereq $row, EmployeeModel $currentEmployee): int
    {
        $employeeId = (int) ($row->emid ?? 0);

        return $employeeId > 0 ? $employeeId : (int) $currentEmployee->id;
    }

    private function formatValueTransition(?string $before, ?string $after): string
    {
        return $this->logValue($before, 'N/A') . ' -> ' . $this->logValue($after, 'N/A');
    }

    private function logValue($value, string $fallback = 'N/A'): string
    {
        $text = preg_replace('/\s+/', ' ', trim((string) ($value ?? '')));

        return $text !== null && $text !== '' ? $text : $fallback;
    }

    private function writeActivityLog(
        string $activity,
        string $actionKey = 'view',
        ?int $employeeId = null
    ): void
    {
        try {
            $this->activityLogger->write(
                moduleKey: self::MODULE_KEY,
                actionKey: $actionKey,
                activity: $activity,
                employeeId: $employeeId
            );
        } catch (\Throwable) {
            // Keep overtime claim flow non-blocking if logging fails.
        }
    }
}
