<?php

declare(strict_types=1);

namespace App\Http\Controllers\Employee_Pages;

use App\Http\Controllers\Controller;
use App\Models\EmployeeModel;
use App\Models\Ovtimereq;
use App\Models\System\LogHistory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class EmployeeOvertimeClaimController extends Controller
{
    public function index()
    {
        abort_unless(auth()->user()?->can('view employee overtime claim'), 403);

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
            ->where('appreq', 1)
            ->where('hrrec', 1)
            ->when(! empty($validated['from']), function ($query) use ($validated) {
                $query->whereDate('datefiling', '>=', $validated['from']);
            })
            ->when(! empty($validated['to']), function ($query) use ($validated) {
                $query->whereDate('datefiling', '<=', $validated['to']);
            })
            ->orderBy('datefiling')
            ->orderBy('dincfdate')
            ->orderBy('id')
            ->get()
            ->map(function (Ovtimereq $row) {
                return [
                    'id'             => $row->id,
                    'filing_date'    => $row->datefiling,
                    'inclusive_date' => $this->formatInclusiveDate($row->dincfdate, $row->dinctdate),
                    'target'         => $row->targetacc,
                    'accomplishment' => $row->accomplish,
                    'status'         => $this->resolveStatus($row),
                    'is_claimable'   => $this->isClaimable($row),
                    'can_delete'     => ! $row->isDeleted(),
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
            ->where('appreq', 1)
            ->where('hrrec', 1)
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
                'id'                 => $row->id,
                'filing_date'        => $row->reqfiling ?: now()->format('Y-m-d'),
                'employee_name'      => $row->employeeByDtr?->full_name ?: $row->employee?->full_name,
                'accomplishment'     => $row->accomplish,
                'inclusive_date'     => $this->formatInclusiveDate($row->dincfdate, $row->dinctdate),
                'inclusive_hours'    => $row->inchr ?? '0.000',
                'filed_by'           => $row->requestedBy?->full_name,
                'immediate_superior' => $row->notedBy?->full_name,
                'hrad'               => $row->hrHeadEmployee?->full_name,
                'approved_by'        => $row->approvedBy?->full_name,
                'status'             => $this->resolveStatus($row),
                'is_claimable'       => $this->isClaimable($row),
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
            ->where('id', $id)
            ->where('appreq', 1)
            ->where('hrrec', 1)
            ->first();

        if (! $row) {
            return response()->json([
                'status'  => false,
                'message' => 'Record not found.',
            ], 404);
        }

        if (! $this->isClaimable($row)) {
            return response()->json([
                'status'  => false,
                'message' => 'This overtime record is no longer claimable.',
            ], 422);
        }

        $row->reqfiling = $validated['filing_date'];
        $row->accomplish = trim($validated['accomplishment']);
        $row->reqclaim = 2;
        $row->appreqclaim = 2;
        $row->save();

        $row->refresh();

        return response()->json([
            'status'  => true,
            'message' => 'Overtime claim submitted successfully.',
            'data'    => [
                'id'             => $row->id,
                'status'         => $this->resolveStatus($row),
                'is_claimable'   => $this->isClaimable($row),
                'accomplishment' => $row->accomplish,
                'reqclaim'       => $row->reqclaim,
                'appreqclaim'    => $row->appreqclaim,
            ],
        ]);
    }

    public function destroy(int $id): JsonResponse
    {
        abort_unless(auth()->user()?->can('delete employee overtime claim'), 403);

        $employee = $this->currentEmployee();

        $row = $this->ownedClaimsQuery($employee)
            ->where('id', $id)
            ->where('appreq', 1)
            ->where('hrrec', 1)
            ->first();

        if (! $row || $row->isDeleted()) {
            return response()->json([
                'status'  => false,
                'message' => 'Record not found or already deleted.',
            ], 404);
        }

        $row->update([
            'delclaim' => 1,
        ]);

        LogHistory::query()->create([
            'uid'        => (int) auth()->id(),
            'activity'   => 'Deleted overtime claim record ID ' . $row->id,
            'logdate'    => now(),
            'actionType' => 'DELETE',
        ]);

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

    protected function isClaimed(Ovtimereq $row): bool
    {
        return (int) ($row->reqclaim ?? 0) === 2
            || (int) ($row->appreqclaim ?? 0) === 2;
    }

    protected function isClaimable(Ovtimereq $row): bool
    {
        return (int) ($row->delclaim ?? 0) !== 1
            && (int) ($row->hrrec ?? 0) === 1
            && (int) ($row->appreq ?? 0) === 1
            && ! $this->isClaimed($row);
    }

    protected function resolveStatus(Ovtimereq $row): string
    {
        if ((int) ($row->delclaim ?? 0) === 1) {
            return 'Deleted';
        }

        if ($this->isClaimed($row)) {
            return 'Claimed';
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
}